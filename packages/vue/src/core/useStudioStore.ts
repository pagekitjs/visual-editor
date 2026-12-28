import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type {
    SaveState,
    StudioBridge,
    StudioPage,
    StudioPatchOp,
    ValidationIssue,
} from '../types';
import { applyOpsOptimistically, filterRebaseableOps } from './patchOps';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

export interface UseStudioStoreOptions {
    bridge: StudioBridge;
    pageId: () => string;
    initialName: string;
    initialStatus: string;
    initialContent: StudioPage;
    initialVersion: number;
    enableExternalSync?: boolean;
    pollIntervalMs?: number;
    onOpsApplied?: (payload: {
        versionNumber: number;
        content: StudioPage;
        ops: StudioPatchOp[];
    }) => void;
    onExternalReconcile?: (payload: {
        versionNumber: number;
        content: StudioPage;
        reason: 'remote' | 'conflict_rebased';
    }) => void;
    onConflict?: (currentVersion: number | null) => void;
    onValidationError?: (issues: ValidationIssue[]) => void;
}

export function useStudioStore(options: UseStudioStoreOptions) {
    const pollIntervalMs = options.pollIntervalMs ?? 12000;

    const name = ref(options.initialName);
    const status = ref(options.initialStatus);
    const content = ref<StudioPage>(cloneJson(options.initialContent));
    const syncedContent = ref<StudioPage>(
        cloneJson(options.initialContent),
    );
    const versionNumber = ref<number>(options.initialVersion);
    const saveState = ref<SaveState>('saved');
    const validationIssues = ref<ValidationIssue[]>([]);
    const validationWarnings = ref<ValidationIssue[]>([]);
    const conflictCurrentVersion = ref<number | null>(null);
    const pendingOps = ref<StudioPatchOp[]>([]);

    let pollTimer: ReturnType<typeof setInterval> | null = null;
    let inFlight = false;

    const hasUnsavedChanges = computed(
        () =>
            pendingOps.value.length > 0 ||
            saveState.value === 'saving' ||
            saveState.value === 'dirty',
    );

    async function sendOpsBatch(
        ops: StudioPatchOp[],
        isRetryAfterConflict = false,
        isReplaceAllFallback = false,
    ): Promise<boolean> {
        if (ops.length === 0) {
            saveState.value = 'saved';

            return true;
        }

        inFlight = true;
        saveState.value = 'saving';
        validationIssues.value = [];
        validationWarnings.value = [];
        conflictCurrentVersion.value = null;

        try {
            const safeBaseVersion =
                Number.isInteger(versionNumber.value) &&
                versionNumber.value >= 1
                    ? versionNumber.value
                    : 1;

            const res = await options.bridge.applyOps(
                options.pageId(),
                safeBaseVersion,
                ops,
            );

            if (res.status === 409) {
                if (
                    !isRetryAfterConflict &&
                    options.bridge.fetchPageState
                ) {
                    const latest = await options.bridge.fetchPageState(
                        options.pageId(),
                    );

                    if (
                        latest &&
                        Number.isInteger(latest.version_number) &&
                        latest.version_number >= 1
                    ) {
                        versionNumber.value = latest.version_number;
                        syncedContent.value = cloneJson(latest.content);
                        const rebased = filterRebaseableOps(
                            latest.content,
                            ops,
                        );
                        inFlight = false;

                        if (rebased.length > 0) {
                            const retried = await sendOpsBatch(
                                rebased,
                                true,
                                isReplaceAllFallback,
                            );

                            if (retried) {
                                options.onExternalReconcile?.({
                                    versionNumber: versionNumber.value,
                                    content: content.value,
                                    reason: 'conflict_rebased',
                                });

                                return true;
                            }
                        } else {
                            content.value = cloneJson(latest.content);
                            saveState.value = 'saved';
                            options.onExternalReconcile?.({
                                versionNumber: latest.version_number,
                                content: latest.content,
                                reason: 'conflict_rebased',
                            });

                            return true;
                        }
                    }
                }

                saveState.value = 'conflict';
                conflictCurrentVersion.value = res.current_version ?? null;
                options.onConflict?.(conflictCurrentVersion.value);

                return false;
            }

            if (res.status === 422) {
                const issues = res.issues ?? [
                    {
                        path: '/',
                        rule: 'validation',
                        message: 'Validation failed.',
                    },
                ];

                // If incremental patch ops drifted from the server snapshot, self-heal once
                // by sending a full `replace_all` sync of the current in-memory document.
                const isPatchDrift =
                    !isReplaceAllFallback &&
                    issues.some((i) => i.rule === 'patch_error');

                if (isPatchDrift) {
                    inFlight = false;

                    return await sendOpsBatch(
                        [{ op: 'replace_all', page: cloneJson(content.value) }],
                        isRetryAfterConflict,
                        true,
                    );
                }

                saveState.value = 'error';
                validationIssues.value = issues;
                options.onValidationError?.(issues);

                return false;
            }

            if (!res.ok || !res.content) {
                saveState.value = 'error';

                return false;
            }

            const nextVersion = res.version_number ?? versionNumber.value + 1;
            versionNumber.value = nextVersion;
            syncedContent.value = cloneJson(res.content);
            validationWarnings.value = res.warnings ?? [];

            if (pendingOps.value.length === 0) {
                content.value = cloneJson(res.content);
                saveState.value = 'saved';
            } else {
                content.value = applyOpsOptimistically(
                    res.content,
                    pendingOps.value,
                );
                saveState.value = 'dirty';
            }

            options.onOpsApplied?.({
                versionNumber: nextVersion,
                content: res.content,
                ops,
            });

            return true;
        } catch {
            saveState.value = 'error';

            return false;
        } finally {
            inFlight = false;
        }
    }

    async function flushPending(): Promise<boolean> {
        if (pendingOps.value.length === 0 || inFlight) {
            return true;
        }

        const batch = [...pendingOps.value];
        pendingOps.value = [];

        const ok = await sendOpsBatch(batch, false);

        if (!ok) {
            pendingOps.value = [...batch, ...pendingOps.value];
        }

        return ok;
    }

    function dispatchOps(
        ops: StudioPatchOp[],
        immediate = false,
    ): Promise<boolean> | void {
        if (ops.length === 0) {
            return;
        }

        content.value = applyOpsOptimistically(content.value, ops);
        pendingOps.value.push(...ops);

        if (immediate) {
            return flushPending();
        }

        saveState.value = 'dirty';
    }

    async function publish(): Promise<boolean> {
        if (!options.bridge.publishPage) {
            return false;
        }

        const flushed = await flushPending();

        if (!flushed) {
            return false;
        }

        const res = await options.bridge.publishPage(options.pageId());

        if (res.ok) {
            status.value = res.status ?? 'published';

            return true;
        }

        return false;
    }

    async function checkExternalUpdates(): Promise<void> {
        if (
            inFlight ||
            pendingOps.value.length > 0 ||
            !options.bridge.fetchPageState ||
            (typeof document !== 'undefined' &&
                document.visibilityState === 'hidden')
        ) {
            return;
        }

        try {
            const latest = await options.bridge.fetchPageState(
                options.pageId(),
            );

            if (
                !latest ||
                !Number.isInteger(latest.version_number) ||
                latest.version_number <= versionNumber.value
            ) {
                return;
            }

            versionNumber.value = latest.version_number;
            name.value = latest.name;
            status.value = latest.status;
            content.value = cloneJson(latest.content);
            syncedContent.value = cloneJson(latest.content);
            saveState.value = 'saved';
            options.onExternalReconcile?.({
                versionNumber: latest.version_number,
                content: latest.content,
                reason: 'remote',
            });
        } catch {
            // Silent retry on next poll tick
        }
    }

    onMounted(() => {
        if (
            options.enableExternalSync !== false &&
            options.bridge.fetchPageState
        ) {
            pollTimer = setInterval(() => {
                void checkExternalUpdates();
            }, pollIntervalMs);
        }
    });

    onBeforeUnmount(() => {
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    });

    return {
        name,
        status,
        content,
        syncedContent,
        versionNumber,
        saveState,
        validationIssues,
        validationWarnings,
        conflictCurrentVersion,
        hasUnsavedChanges,
        dispatchOps,
        flushPending,
        publish,
        checkExternalUpdates,
    };
}
