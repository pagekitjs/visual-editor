import type { PagekitEditor } from '@pagekitjs/editor';
import { inject, type InjectionKey, type Ref } from 'vue';
import type { ChromePluginOptions } from './index';

export const UNSAVED_CHANGES_MODAL_ID = 'studio-unsaved-changes';

export interface UnsavedChangesPrompt {
    title: string;
    message: string;
    confirmLabel: string;
    showSaveAction?: boolean;
    onDiscard: () => void | Promise<void>;
    onSaveAndContinue?: () => Promise<boolean>;
}

export interface ChromePluginContext extends ChromePluginOptions {
    editor: PagekitEditor;
    unsavedPrompt: Ref<UnsavedChangesPrompt | null>;
}

export const CHROME_PLUGIN_CONTEXT: InjectionKey<ChromePluginContext> = Symbol(
    'pagekit-studio:chrome',
);

export function useChromeContext(): ChromePluginContext {
    const context = inject(CHROME_PLUGIN_CONTEXT);

    if (!context) {
        throw new Error(
            'useChromeContext() must be called inside a mounted Studio editor with createChromePlugin().',
        );
    }

    return context;
}
