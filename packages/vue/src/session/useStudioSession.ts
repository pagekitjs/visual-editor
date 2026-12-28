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
    extractRegionsFromPage,
    manifestToBlockSchemas,
    manifestToSectionIndex,
    pageDiffToOps,
    studioPageToEditorPage,
    themeToBlockSchemas,
} from '../adapter';
import { useBunnyFonts } from '../composables/useBunnyFonts';
import { PAGEKIT_STUDIO_EDITOR } from '../composables/useStudioEditor';
import { createBlockFilter } from '../core/blockConstraints';
import { defaultBlockLabel } from '../core/blockLabel';
import { createRegionSync } from '../core/regionSync';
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
    DynamicSourceCategory,
    FontOption,
    HeaderAction,
    LinkCategory,
    PageListItem,
    PageMeta,
    PickerRegistry,
    SectionSchema,
    StudioBridge,
    StudioConfig,
    StudioFeatures,
    StudioRegionsMap,
    StudioUiOptions,
    ThemeMeta,
    ThemePreset,
    ValidationIssue,
} from '../types';

export interface UseStudioSessionOptions {
    mountEl: Ref<HTMLElement | null>;
    bridge: StudioBridge;
    page: PageMeta;
    theme: ThemeMeta | null;
    manifest?: BlockManifest | null;
    regions: StudioRegionsMap;
    themePresets: ThemePreset[];
    pages: PageListItem[];
    pickers: PickerRegistry;
    linkCategories?: LinkCategory[];
    dynamicSourceCategories?: DynamicSourceCategory[];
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
    onNavigatePage?: (url: string, page?: PageListItem) => void;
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
    let renderThemeStylesNow: (() => void) | null = null;
    const isPreviewRendering = ref(false);
    const unsavedPrompt = ref<UnsavedChangesPrompt | null>(null);
    const disposers: Array<() => void> = [];

    const registerCleanup = (fn: () => void): void => {
        disposers.push(fn);
    };

    const getRegionSectionIds = (): string[] => {
        if (!editor) {
            return Object.values(options.regions).flatMap(
                (r) => r.order ?? [],
            );
        }

        const currentRegions = extractRegionsFromPage(
            editor.engine.getPage(),
            options.regions,
        );

        return Object.values(currentRegions).flatMap((r) => r.order ?? []);
    };

    const sectionSchemas = computed<Record<string, SectionSchema>>(() => {
        if (options.manifest) {
            return manifestToSectionIndex(options.manifest);
        }

        return options.theme?.sections ?? {};
    });

    const store = useStudioStore({
        bridge: options.bridge,
        pageId: () => options.page.id,
        initialName: options.page.name,
        initialStatus: options.page.status,
        initialContent: options.page.content,
        initialVersion: options.page.version_number,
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
                const first = issues[0];
                const detail = first?.path
                    ? `${first.path}: ${first.message}`
                    : (first?.message ?? 'Check block settings.');

                editor?.ui.toast({
                    title:
                        first?.rule === 'patch_error'
                            ? 'Could not apply page update'
                            : 'Save blocked by validation',
                    description: detail,
                    type: 'error',
                });
            }
        },
        onExternalReconcile: ({ content: nextContent }) => {
            if (!editor || hasUnsavedChanges.value) {
                return;
            }

            const currentPage = editor.engine.getPage();
            const currentRegions = extractRegionsFromPage(
                currentPage,
                options.regions,
            );

            const remotePage = studioPageToEditorPage(
                nextContent,
                sectionSchemas.value,
                currentRegions,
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

    const regionSync = createRegionSync({
        getBaseRegions: () => options.regions,
        onPersist: (payload) => options.bridge.updateThemeSettings?.(payload),
    });

    const hasUnsavedChanges = computed(
        () =>
            store.hasUnsavedChanges.value ||
            themeSettings.isDirty.value ||
            regionSync.isDirty.value,
    );

    async function saveAll(): Promise<boolean> {
        const flushed = await store.flushPending();

        if (!flushed) {
            editor?.ui.toast({
                title: 'Could not save page changes',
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

        const regionsSaved = await regionSync.flush();

        if (!regionsSaved) {
            editor?.ui.toast({
                title: 'Could not save region changes',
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
                ...getRegionSectionIds(),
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
    const liveThemeTokensOverlayId = `${themeTokensStyleId}-live`;

    function pushLiveThemeTokens(): void {
        if (!editor) {
            return;
        }

        // Write instant client-side CSS var overrides to a separate `-live` style tag
        // so we NEVER clobber the server-compiled `#studio-theme-tokens` (palette + derived tokens),
        // then refresh canonical server-compiled ThemeStyles in the background.
        pushPreviewStyleEffect(
            editor,
            liveThemeTokensOverlayId,
            themeSettings.cssVars.value,
        );
        renderThemeStylesNow?.();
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
                .getManifest(options.page.id)
                .catch(() => null);
        }

        const resolvedSectionIndex = resolvedManifest
            ? manifestToSectionIndex(resolvedManifest)
            : sectionSchemas.value;

        const rawBlockSchemas: BlockSchema[] = resolvedManifest
            ? manifestToBlockSchemas(resolvedManifest)
            : themeToBlockSchemas(resolvedSectionIndex);

        // Deep-clone to strip any Vue reactive Proxies before passing into Pagekit Engine
        // (avoids DataCloneError when insertBlockFromPreset/getPage calls structuredClone).
        const blockSchemas: BlockSchema[] = JSON.parse(
            JSON.stringify(rawBlockSchemas),
        ) as BlockSchema[];

        const initialPage = studioPageToEditorPage(
            store.content.value,
            resolvedSectionIndex,
            options.regions,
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
                pageId: options.page.id,
                getBasePage: () => store.content.value,
                getBaseRegions: () => options.regions,
                getBaseVersion: () => store.versionNumber.value,
                getThemeSettings: () => themeSettings.values.value,
                themeTokensStyleId,
                sessionKey,
                hashPrefix: options.config.hashPrefix ?? 'studio',
                registerCleanup,
                onRenderError: options.onPreviewError,
                onRenderStateChange: (rendering) => {
                    isPreviewRendering.value = rendering;
                },
                onRegisterRenderNow: (fn) => {
                    renderSectionsNow = fn;
                },
                onRegisterRenderThemeStyles: (fn) => {
                    renderThemeStylesNow = fn;
                },
            }),
            createPropertiesPlugin({
                bridge: options.bridge,
                getPickers: () => options.pickers,
                getLinkCategories: () => options.linkCategories ?? [],
                getDynamicSourceCategories: () =>
                    options.dynamicSourceCategories ?? [],
                getPageId: () => options.page.id,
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
                        renderSectionsNow?.(getRegionSectionIds());
                    }
                },
            }),
            createChromePlugin({
                bridge: options.bridge,
                pageId: options.page.id,
                pageName: options.page.name,
                pages: options.pages,
                pagesTitle: options.ui.pagesTitle ?? 'Pages',
                headerActions: options.headerActions,
                viewPageUrl: options.page.public_url ?? null,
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
                onNavigatePage: options.onNavigatePage
                    ? (url, page) => {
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
                                options.onNavigatePage?.(url, page);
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
                getTemplateName: () => options.page.content.layout,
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
                regionSync.syncIfChanged(lastSyncedPage, nextPage);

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
        regionSync.cancel();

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
