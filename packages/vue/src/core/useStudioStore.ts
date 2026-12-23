import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type {
    StudioBridge,
    StudioDocument,
    StudioPatchOp,
    SaveState,
    ValidationIssue,
} from '../types';
import { applyOpsOptimistically, filterRebaseableOps } from './patchOps';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

export interface UseStudioStoreOptions {
    bridge: StudioBridge;
    documentId: () => string;
    initialName: string;
    initialStatus: string;
    initialContent: StudioDocument;
    initialVersion: number;
    enableExternalSync?: boolean;
    pollIntervalMs?: number;
    onOpsApplied?: (payload: {
        versionNumber: number;
        content: StudioDocument;
        ops: StudioPatchOp[];
    }) => void;
    onExternalReconcile?: (payload: {
        versionNumber: number;
        content: StudioDocument;
        reason: 'remote' | 'conflict_rebased';
    }) => void;
    onConflict?: (currentVersion: number | null) => void;
    onValidationError?: (issues: ValidationIssue[]) => void;
}

export function useStudioStore(options: UseStudioStoreOptions) {
    const pollIntervalMs = options.pollIntervalMs ?? 12000;

    const name = ref(options.initialName);
    const status = ref(options.initialStatus);
    const content = ref<StudioDocument>(cloneJson(options.initialContent));
    const syncedContent = ref<StudioDocument>(
        cloneJson(options.initialContent),
    );
    const versionNumber = ref<number>(options.initialVersion);
    const saveState = ref<SaveState>('saved');
    const validationIssues = ref<ValidationIssue[]>([]);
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
    ): Promise<boolean> {
        if (ops.length === 0) {
            saveState.value = 'saved';

            return true;
        }

        inFlight = true;
        saveState.value = 'saving';
        validationIssues.value = [];
        conflictCurrentVersion.value = null;

        try {
            const res = await options.bridge.applyOps(
                options.documentId(),
                versionNumber.value,
                ops,
            );

            if (res.status === 409) {
                if (
                    !isRetryAfterConflict &&
                    options.bridge.fetchDocumentState
                ) {
                    const latest = await options.bridge.fetchDocumentState(
                        options.documentId(),
                    );

                    if (latest) {
                        versionNumber.value = latest.version_number;
                        syncedContent.value = cloneJson(latest.content);
                        const rebased = filterRebaseableOps(
                            latest.content,
                            ops,
                        );
                        inFlight = false;

                        if (rebased.length > 0) {
                            const retried = await sendOpsBatch(rebased, true);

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
                saveState.value = 'error';
                const issues = res.issues ?? [
                    {
                        path: '/',
                        rule: 'validation',
                        message: 'Validation failed.',
                    },
                ];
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
        if (!options.bridge.publishDocument) {
            return false;
        }

        const flushed = await flushPending();

        if (!flushed) {
            return false;
        }

        const res = await options.bridge.publishDocument(options.documentId());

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
            !options.bridge.fetchDocumentState ||
            (typeof document !== 'undefined' &&
                document.visibilityState === 'hidden')
        ) {
            return;
        }

        try {
            const latest = await options.bridge.fetchDocumentState(
                options.documentId(),
            );

            if (!latest || latest.version_number <= versionNumber.value) {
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
            options.bridge.fetchDocumentState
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
        conflictCurrentVersion,
        hasUnsavedChanges,
        dispatchOps,
        flushPending,
        publish,
        checkExternalUpdates,
    };
}
