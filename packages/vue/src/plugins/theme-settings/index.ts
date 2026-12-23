import type { ComposeEditorPlugin } from '@pagekitjs/editor';
import type { FontOption, ThemePreset, ThemeSettingsGroup } from '../../types';
import { THEME_SETTINGS_CONTEXT } from './context';
import ThemeSettingsIcon from './ThemeSettingsIcon.vue';
import ThemeSettingsPanel from './ThemeSettingsPanel.vue';

export interface ThemeSettingsPluginOptions {
    getGroups: () => ThemeSettingsGroup[];
    getValues: () => Record<string, unknown>;
    presets?: ThemePreset[];
    fonts?: FontOption[];
    panelTitle?: string;
    panelOrder?: number;
    onApplyPreset: (presetId: string) => void;
    onUpdateSetting: (key: string, value: unknown) => void;
}

/**
 * Collapsible accordion Theme Settings panel that delegates every setting to
 * the exact same registered `@pagekitjs/editor` property field renderers used
 * by the block inspector (zero duplicate per-setting UI code), with per-group
 * "Reset to defaults".
 */
export function createThemeSettingsPlugin(
    options: ThemeSettingsPluginOptions,
): ComposeEditorPlugin {
    return ({ editor, vueApp }) => {
        vueApp.provide(THEME_SETTINGS_CONTEXT, { ...options, editor });

        editor.ui.registerSidebarPanel({
            id: 'theme-settings',
            title: options.panelTitle ?? 'Theme settings',
            icon: ThemeSettingsIcon,
            render: ThemeSettingsPanel,
            order: options.panelOrder ?? 20,
        });
    };
}
