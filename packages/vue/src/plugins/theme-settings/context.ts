import type { PagekitEditor } from '@pagekitjs/editor';
import { inject, type InjectionKey } from 'vue';
import type { ThemeSettingsPluginOptions } from './index';

export interface ThemeSettingsContext extends ThemeSettingsPluginOptions {
    editor: PagekitEditor;
}

export const THEME_SETTINGS_CONTEXT: InjectionKey<ThemeSettingsContext> =
    Symbol('pagekit-studio:theme-settings');

export function useThemeSettingsContext(): ThemeSettingsContext {
    const context = inject(THEME_SETTINGS_CONTEXT);

    if (!context) {
        throw new Error(
            'useThemeSettingsContext() must be called inside a mounted Studio editor with createThemeSettingsPlugin().',
        );
    }

    return context;
}
