import {
    createPagekitEditor,
    type ComposeEditorPlugin,
    type PagekitEditor,
} from '@pagekitjs/editor';
import commonPropertiesPlugin from '@pagekitjs/plugin-common-properties';
import type { BlockSchema, Page, UpdatesEvent } from '@pagekitjs/types';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    type App,
    type Ref,
} from 'vue';
import {
    documentToPage,
    extractChromeSectionFromPage,
    manifestToBlockSchemas,
    manifestToSectionIndex,
    pageDiffToOps,
    themeToBlockSchemas,
} from '../adapter';
import { useBunnyFonts } from '../composables/useBunnyFonts';
import { PAGEKIT_STUDIO_EDITOR } from '../composables/useStudioEditor';
import { createBlockFilter } from '../core/blockConstraints';
import { defaultBlockLabel } from '../core/blockLabel';
import { createChromeSync } from '../core/chromeSync';
import { DEFAULT_CHROME_REGION_IDS } from '../core/constants';
import { useStudioStore } from '../core/useStudioStore';
import { useThemeSettings } from '../core/useThemeSettings';
import {
    UNSAVED_CHANGES_MODAL_ID,
    type UnsavedChangesPrompt,
} from '../plugins/chrome/context';
import { createChromePlugin } from '../plugins/chrome';
import {
    createLiquidPreviewPlugin,
    pushPreviewStyleEffect,
} from '../plugins/liquid-preview';
import { createPropertiesPlugin } from '../plugins/properties';
import { createThemeSettingsPlugin } from '../plugins/theme-settings';
import { createUrlStatePlugin } from '../plugins/url-state';
import type {
    BlockManifest,
    ChromeSectionsMap,
    StudioBridge,
    StudioConfig,
    DocumentMeta,
    StudioFeatures,
    HeaderAction,
    ThemeMeta,
    StudioUiOptions,
    DocumentListItem,
    FontOption,
    PickerRegistry,
    SectionSchema,
    ThemePreset,
    ValidationIssue,
} from '../types';

export interface UseStudioSessionOptions {
    mountEl: Ref<HTMLElement | null>;
    bridge: StudioBridge;
    document: DocumentMeta;
    theme: ThemeMeta | null;
    manifest?: BlockManifest | null;
    chromeSections: ChromeSectionsMap;
    themePresets: ThemePreset[];
    documents: DocumentListItem[];
    pickers: PickerRegistry;
    fonts?: FontOption[];
    plugins: ComposeEditorPlugin[];
    headerActions: HeaderAction[];
    config: StudioConfig;
    features: StudioFeatures;
    ui: StudioUiOptions;
    onReady?: (editor: PagekitEditor) => void;
    onSave?: (payload: { versionNumber: number }) => void;
    onPublish?: (ok: boolean) => void;
    onConflict?: (currentVersion: number | null) => void;
    onValidationError?: (issues: ValidationIssue[]) => void;
    onPreviewError?: (error: unknown) => void;
    onBack?: () => void;
    onViewPage?: (url: string) => void;
    onNavigateDocument?: (url: string, doc?: DocumentListItem) => void;
}

function generateSessionKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `pk_${Math.random().toString(36).slice(2)}_${Date.now().toString(36)}`;
}

/**
 * Owns the full Theme Studio session lifecycle: Pagekit editor creation,
 * manifest-driven block schemas, optimistic document persistence, remote
 * reconciliation, chrome sync, live theme tokens, and clean unmount teardown.
 *
 * Host components should remount via `:key="document.id + ':' + (theme?.version_id ?? '')"`
 * when switching documents or theme versions.
 */
export function useStudioSession(options: UseStudioSessionOptions) {
    let editor: PagekitEditor | null = null;
    let editorVueApp: App | null = null;
    let lastSyncedPage: Page | null = null;
    let lastReconciledPage: Page | null = null;
    let bypassBeforeUnload = false;
    let renderSectionsNow: ((sectionIds: string[]) => void) | null = null;
    const isPreviewRendering = ref(false);
    const unsavedPrompt = ref<UnsavedChangesPrompt | null>(null);
    const disposers: Array<() => void> = [];

    const registerCleanup = (fn: () => void): void => {
        disposers.push(fn);
    };

    const configuredChromeIds =
        options.config.chromeRegionIds &&
        options.config.chromeRegionIds.length > 0
            ? options.config.chromeRegionIds
            : DEFAULT_CHROME_REGION_IDS;

    const activeChromeRegionIds = computed(() =>
        Object.keys(options.chromeSections).filter(
            (key) => options.chromeSections[key] != null,
        ),
    );

    const effectiveChromeIds = computed<readonly string[]>(() =>
        activeChromeRegionIds.value.length > 0
            ? activeChromeRegionIds.value
            : configuredChromeIds,
    );

    const sectionSchemas = computed<Record<string, SectionSchema>>(() => {
        if (options.manifest) {
            return manifestToSectionIndex(options.manifest);
        }

        return options.theme?.sections ?? {};
    });

    const store = useStudioStore({
        bridge: options.bridge,
        documentId: () => options.document.id,
        initialName: options.document.name,
        initialStatus: options.document.status,
        initialContent: options.document.content,
        initialVersion: options.document.version_number,
        enableExternalSync: options.features.externalSync ?? true,
        onOpsApplied: ({ versionNumber }) => {
            options.onSave?.({ versionNumber });
        },
        onConflict: (currentVersion) => {
            options.onConflict?.(currentVersion);
        },
        onValidationError: (issues) => {
            options.onValidationError?.(issues);

            if (issues.length > 0) {
                editor?.ui.toast({
                    title: 'Save blocked by validation',
                    description: issues[0]?.message ?? 'Check block settings.',
                    type: 'error',
                });
            }
        },
        onExternalReconcile: ({ content: nextContent }) => {
            if (!editor || hasUnsavedChanges.value) {
                return;
            }

            const currentPage = editor.engine.getPage();
            const currentChrome: ChromeSectionsMap = {};

            for (const regionId of activeChromeRegionIds.value) {
                currentChrome[regionId] = extractChromeSectionFromPage(
                    currentPage,
                    regionId,
                );
            }

            const remotePage = documentToPage(
                nextContent,
                sectionSchemas.value,
                currentChrome,
            );
            lastReconciledPage = remotePage;
            lastSyncedPage = remotePage;
            editor.engine.setPage(remotePage);
        },
    });

    const themeSettings = useThemeSettings({
        bridge: options.bridge,
        settingsSchema: options.theme?.settings_schema,
        presets: options.themePresets,
        initialValues: options.theme?.settings_values ?? {},
        generateCssVars: options.config.generateCssVars,
    });

    const chromeSync = createChromeSync({
        regionIds: effectiveChromeIds.value,
        onPersist: (payload) => options.bridge.updateThemeSettings?.(payload),
    });

    const hasUnsavedChanges = computed(
        () =>
            store.hasUnsavedChanges.value ||
            themeSettings.isDirty.value ||
            chromeSync.isDirty.value,
    );

    async function saveAll(): Promise<boolean> {
        const flushed = await store.flushPending();

        if (!flushed) {
            editor?.ui.toast({
                title: 'Could not save document changes',
                type: 'error',
            });
            options.onPublish?.(false);

            return false;
        }

        const themeSaved = await themeSettings.save();

        if (!themeSaved) {
            editor?.ui.toast({
                title: 'Could not save theme settings',
                type: 'error',
            });
            options.onPublish?.(false);

            return false;
        }

        const chromeSaved = await chromeSync.flush();

        if (!chromeSaved) {
            editor?.ui.toast({
                title: 'Could not save header/footer changes',
                type: 'error',
            });
            options.onPublish?.(false);

            return false;
        }

        const ok = await store.publish();
        editor?.ui.toast({
            title: ok ? 'Saved successfully' : 'Could not save',
            type: ok ? 'success' : 'error',
        });

        if (ok && renderSectionsNow) {
            const ids = [
                ...store.content.value.order,
                ...effectiveChromeIds.value,
            ];

            if (ids.length > 0) {
                renderSectionsNow(ids);
            }
        }

        options.onPublish?.(ok);

        return ok;
    }

    function guardAction(
        dirty: boolean,
        prompt: Omit<UnsavedChangesPrompt, 'onDiscard' | 'onSaveAndContinue'>,
        action: () => void | Promise<void>,
        allowSaveAndContinue = true,
    ): void {
        if (!dirty || !editor) {
            void action();

            return;
        }

        unsavedPrompt.value = {
            ...prompt,
            showSaveAction: allowSaveAndContinue,
            onDiscard: () => {
                void action();
            },
            onSaveAndContinue: allowSaveAndContinue ? saveAll : undefined,
        };
        editor.ui.openModal(UNSAVED_CHANGES_MODAL_ID);
    }

    const themeTokensStyleId =
        options.config.themeTokensStyleId ?? 'studio-theme-tokens';

    function pushLiveThemeTokens(): void {
        if (!editor) {
            return;
        }

        pushPreviewStyleEffect(
            editor,
            themeTokensStyleId,
            themeSettings.cssVars.value,
        );
    }

    async function mountEditor(): Promise<void> {
        if (!options.mountEl.value) {
            return;
        }

        if (options.features.bunnyFonts) {
            const { fetchFonts } = useBunnyFonts();
            void fetchFonts();
        }

        let resolvedManifest = options.manifest ?? null;

        if (!resolvedManifest && options.bridge.getManifest) {
            resolvedManifest = await options.bridge
                .getManifest(options.document.id)
                .catch(() => null);
        }

        const includeChrome = activeChromeRegionIds.value.length > 0;
        const resolvedSectionIndex = resolvedManifest
            ? manifestToSectionIndex(resolvedManifest)
            : sectionSchemas.value;

        const rawBlockSchemas: BlockSchema[] = resolvedManifest
            ? manifestToBlockSchemas(resolvedManifest, { includeChrome })
            : themeToBlockSchemas(resolvedSectionIndex, {
                  channel: options.document.channel,
                  includeChrome,
              });

        // Deep-clone to strip any Vue reactive Proxies before passing into Pagekit Engine
        // (avoids DataCloneError when insertBlockFromPreset/getPage calls structuredClone).
        const blockSchemas: BlockSchema[] = JSON.parse(
            JSON.stringify(rawBlockSchemas),
        ) as BlockSchema[];

        const initialPage = documentToPage(
            store.content.value,
            resolvedSectionIndex,
            options.chromeSections,
        );
        lastSyncedPage = initialPage;

        const sessionKey = generateSessionKey();

        const provideEditorPlugin: ComposeEditorPlugin = ({
            vueApp,
            editor: ed,
        }) => {
            editorVueApp = vueApp;
            vueApp.provide(PAGEKIT_STUDIO_EDITOR, ed);
            ed.ui.setAlignPropertiesPanel(
                options.ui.propertiesPanelAlign ?? 'right',
            );
            ed.ui.setBlocksDisplayMode(
                options.ui.blocksDisplayMode ?? 'popover',
            );
        };

        const builtInPlugins: ComposeEditorPlugin[] = [
            commonPropertiesPlugin,
            provideEditorPlugin,
            createLiquidPreviewPlugin({
                bridge: options.bridge,
                documentId: options.document.id,
                getBaseDocument: () => store.content.value,
                getBaseVersion: () => store.versionNumber.value,
                getThemeSettings: () => themeSettings.values.value,
                sessionKey,
                hashPrefix: options.config.hashPrefix ?? 'studio',
                chromeRegionIds: effectiveChromeIds.value,
                registerCleanup,
                onRenderError: options.onPreviewError,
                onRenderStateChange: (rendering) => {
                    isPreviewRendering.value = rendering;
                },
                onRegisterRenderNow: (fn) => {
                    renderSectionsNow = fn;
                },
            }),
            createPropertiesPlugin({
                bridge: options.bridge,
                getPickers: () => options.pickers,
                getPalette: () => {
                    const p = themeSettings.values.value.color_palette;

                    return p && typeof p === 'object' && !Array.isArray(p)
                        ? (p as Record<string, string>)
                        : {};
                },
                fonts: options.fonts,
            }),
            createThemeSettingsPlugin({
                getGroups: () => themeSettings.groups.value,
                getValues: () => themeSettings.values.value,
                presets: options.themePresets,
                fonts: options.fonts,
                onApplyPreset: (presetId) => {
                    guardAction(
                        themeSettings.isDirty.value,
                        {
                            title: 'Overwrite theme settings?',
                            message:
                                'Applying a theme preset will overwrite your unsaved theme setting edits. Continue?',
                            confirmLabel: 'Apply preset',
                        },
                        () => {
                            themeSettings.applyPreset(presetId);
                            pushLiveThemeTokens();
                        },
                        false,
                    );
                },
                onUpdateSetting: (key, value) => {
                    themeSettings.updateSetting(key, value);
                    pushLiveThemeTokens();

                    if (
                        key.startsWith('logo') ||
                        key === 'favicon' ||
                        key.startsWith('social_')
                    ) {
                        renderSectionsNow?.([...effectiveChromeIds.value]);
                    }
                },
            }),
            createChromePlugin({
                bridge: options.bridge,
                documentId: options.document.id,
                documentName: options.document.name,
                documentKind: options.document.kind,
                documents: options.documents,
                documentsTitle: options.ui.documentsTitle ?? 'Pages',
                headerActions: options.headerActions,
                viewPageUrl: options.document.public_url ?? null,
                onViewPage: options.onViewPage,
                unsavedPrompt,
                onBack: options.onBack
                    ? () => {
                          guardAction(
                              hasUnsavedChanges.value,
                              {
                                  title: 'Unsaved changes',
                                  message:
                                      'You have unsaved edits. Leaving this page will discard them.',
                                  confirmLabel: 'Discard & Leave',
                              },
                              () => {
                                  bypassBeforeUnload = true;
                                  options.onBack?.();
                              },
                          );
                      }
                    : undefined,
                onNavigateDocument: options.onNavigateDocument
                    ? (url, doc) => {
                          guardAction(
                              hasUnsavedChanges.value,
                              {
                                  title: 'Unsaved changes',
                                  message:
                                      'You have unsaved edits on this page. Switching pages will discard them.',
                                  confirmLabel: 'Discard & Switch',
                              },
                              () => {
                                  bypassBeforeUnload = true;
                                  options.onNavigateDocument?.(url, doc);
                              },
                          );
                      }
                    : undefined,
            }),
        ];

        if (options.features.urlState !== false) {
            builtInPlugins.push(createUrlStatePlugin({ registerCleanup }));
        }

        editor = createPagekitEditor({
            blockSchemas,
            initialPage,
            theme: options.ui.theme === 'dark' ? 'dark' : 'light',
            showDirectEditToolbar: false,
            enableAccessibilityPanel: false,
            devices: options.config.devices,
            onSave: async () => {
                await saveAll();
            },
            blockLabelFunction: defaultBlockLabel,
            blockFilterFunction: createBlockFilter({
                getPage: () => editor?.engine.getPage() ?? null,
                getBlockSchemas: () => blockSchemas,
                getSectionSchemas: () => resolvedSectionIndex,
                getTemplateName: () => options.document.content.layout,
                staticSectionTypes: effectiveChromeIds.value,
            }),
            previewUpdateDelay: options.config.previewUpdateDelay ?? 150,
            plugins: [...builtInPlugins, ...options.plugins],
        });

        const stopDirtyWatch = watch(
            hasUnsavedChanges,
            (dirty) => {
                editor?.ui.setDirty(dirty);
            },
            { immediate: true },
        );
        registerCleanup(stopDirtyWatch);

        if (typeof window !== 'undefined') {
            const handleBeforeUnload = (event: BeforeUnloadEvent): void => {
                if (hasUnsavedChanges.value && !bypassBeforeUnload) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', handleBeforeUnload);
            registerCleanup(() => {
                window.removeEventListener('beforeunload', handleBeforeUnload);
            });
        }

        const stopUpdates = editor.events.on(
            'updates',
            (updates: UpdatesEvent) => {
                if (!editor || !lastSyncedPage) {
                    return;
                }

                const nextPage = editor.engine.getPage();

                if (lastReconciledPage && nextPage === lastReconciledPage) {
                    lastReconciledPage = null;

                    return;
                }

                lastReconciledPage = null;
                chromeSync.syncIfChanged(lastSyncedPage, nextPage);

                const ops = pageDiffToOps(
                    updates,
                    lastSyncedPage,
                    nextPage,
                    store.content.value,
                );
                lastSyncedPage = nextPage;

                if (ops.length > 0) {
                    void store.dispatchOps(ops);
                }
            },
        );
        registerCleanup(stopUpdates);

        if (options.mountEl.value) {
            editor.preview.onReady(() => {
                isPreviewRendering.value = false;
            });
            editor.mount(options.mountEl.value);
            options.onReady?.(editor);
        }
    }

    onMounted(() => {
        void mountEditor();
    });

    onBeforeUnmount(() => {
        chromeSync.cancel();

        while (disposers.length > 0) {
            const dispose = disposers.pop();
            try {
                dispose?.();
            } catch {
                // Best-effort teardown
            }
        }

        if (editorVueApp) {
            try {
                editorVueApp.unmount();
            } catch {
                // Best-effort teardown
            }
            editorVueApp = null;
        }

        editor = null;
        lastSyncedPage = null;
        lastReconciledPage = null;
    });

    return {
        getEditor: () => editor,
        store,
        themeSettings,
        isPreviewRendering,
        flushPending: store.flushPending,
    };
}
