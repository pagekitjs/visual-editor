import { computed, ref } from 'vue';
import type {
    StudioBridge,
    SettingSchema,
    ThemePreset,
    ThemeSettingsGroup,
} from '../types';

export interface UseThemeSettingsOptions {
    bridge: StudioBridge;
    settingsSchema?:
        | Array<ThemeSettingsGroup | SettingSchema>
        | Record<string, unknown>;
    presets?: ThemePreset[];
    initialValues?: Record<string, unknown>;
    /** Optional CSS var generator for instant client-side preview updates. */
    generateCssVars?: (
        values: Record<string, unknown>,
    ) => Record<string, string>;
}

/**
 * Normalize a theme's `settings_schema` (grouped array, flat array, or object map)
 * into a flat list of `ThemeSettingsGroup[]`.
 */
export function normalizeThemeSettingsSchema(
    schema?:
        | Array<ThemeSettingsGroup | SettingSchema>
        | Record<string, unknown>,
): ThemeSettingsGroup[] {
    if (!schema) {
        return [];
    }

    if (Array.isArray(schema)) {
        const groups: ThemeSettingsGroup[] = [];
        const ungrouped: SettingSchema[] = [];

        for (const entry of schema) {
            if (
                entry &&
                typeof entry === 'object' &&
                'settings' in entry &&
                Array.isArray(entry.settings)
            ) {
                groups.push({
                    name:
                        typeof entry.name === 'string' && entry.name.length > 0
                            ? entry.name
                            : 'General',
                    settings: entry.settings as SettingSchema[],
                });
            } else if (entry && typeof entry === 'object' && 'id' in entry) {
                ungrouped.push(entry as SettingSchema);
            }
        }

        if (ungrouped.length > 0) {
            groups.unshift({ name: 'Theme Settings', settings: ungrouped });
        }

        return groups;
    }

    if (typeof schema === 'object') {
        if (Array.isArray(schema.groups)) {
            return normalizeThemeSettingsSchema(
                schema.groups as Array<ThemeSettingsGroup | SettingSchema>,
            );
        }

        if (Array.isArray(schema.settings)) {
            return normalizeThemeSettingsSchema(
                schema.settings as SettingSchema[],
            );
        }

        const groups: ThemeSettingsGroup[] = [];

        for (const [groupName, fields] of Object.entries(schema)) {
            if (Array.isArray(fields)) {
                groups.push({
                    name: groupName,
                    settings: fields as SettingSchema[],
                });
            }
        }

        return groups;
    }

    return [];
}

function extractSchemaDefaults(
    groups: ThemeSettingsGroup[],
): Record<string, unknown> {
    const defaults: Record<string, unknown> = {};

    for (const group of groups) {
        for (const setting of group.settings) {
            if (setting.id && setting.default !== undefined) {
                defaults[setting.id] = setting.default;
            }
        }
    }

    return defaults;
}

function buildDefaultCssVars(
    groups: ThemeSettingsGroup[],
    values: Record<string, unknown>,
): Record<string, string> {
    const vars: Record<string, string> = {};

    for (const group of groups) {
        for (const setting of group.settings) {
            if (!setting.css_var) {
                continue;
            }

            const raw = values[setting.id] ?? setting.default;

            if (typeof raw === 'string' && raw.length > 0) {
                vars[setting.css_var] = raw;
            } else if (typeof raw === 'number') {
                vars[setting.css_var] = setting.unit
                    ? `${raw}${setting.unit}`
                    : String(raw);
            }
        }
    }

    return vars;
}

export function useThemeSettings(options: UseThemeSettingsOptions) {
    const groups = computed(() =>
        normalizeThemeSettingsSchema(options.settingsSchema),
    );
    const schemaDefaults = extractSchemaDefaults(groups.value);
    const presetDefaults = options.presets?.[0]?.settings ?? {};

    const values = ref<Record<string, unknown>>({
        ...schemaDefaults,
        ...presetDefaults,
        ...options.initialValues,
    });

    const saving = ref(false);
    const isDirty = ref(false);

    const cssVars = computed<Record<string, string>>(() => {
        if (options.generateCssVars) {
            return options.generateCssVars(values.value);
        }

        return buildDefaultCssVars(groups.value, values.value);
    });

    async function save(): Promise<boolean> {
        if (!isDirty.value || !options.bridge.updateThemeSettings) {
            return true;
        }

        saving.value = true;
        try {
            const payload: Record<string, unknown> = { ...values.value };
            delete payload.navigation;
            await options.bridge.updateThemeSettings(payload);
            isDirty.value = false;

            return true;
        } catch {
            return false;
        } finally {
            saving.value = false;
        }
    }

    function applyPreset(presetId: string): void {
        const preset = options.presets?.find((p) => p.id === presetId);

        if (!preset) {
            return;
        }

        values.value = { ...values.value, ...preset.settings };
        isDirty.value = true;
    }

    function updateSetting(key: string, value: unknown): void {
        values.value = {
            ...values.value,
            [key]: value,
            ...(key !== 'theme_preset' ? { theme_preset: 'custom' } : {}),
        };
        isDirty.value = true;
    }

    return {
        groups,
        values,
        cssVars,
        saving,
        isDirty,
        save,
        applyPreset,
        updateSetting,
    };
}
