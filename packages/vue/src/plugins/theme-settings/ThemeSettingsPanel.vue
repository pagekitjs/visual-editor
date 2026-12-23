<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, ref, type Component } from 'vue';
import { mapSettingToPropertyField } from '../../adapter/schemas';
import type { SettingSchema, ThemeSettingsGroup } from '../../types';
import { useThemeSettingsContext } from './context';

type MappedPropertyField = ReturnType<typeof mapSettingToPropertyField>;

interface ResolvedField {
    setting: SettingSchema;
    propField: MappedPropertyField;
    component: Component;
}

const options = useThemeSettingsContext();
const { editor } = options;

const openGroups = ref<Set<string>>(new Set(['logo', '0']));
const presets = computed(() => options.presets ?? []);
const groups = computed(() => options.getGroups());
const values = computed(() => options.getValues());

function groupKey(group: ThemeSettingsGroup, idx: number): string {
    return (group as { id?: string }).id ?? String(idx);
}

function toggleGroup(key: string): void {
    const next = new Set(openGroups.value);

    if (next.has(key)) {
        next.delete(key);
    } else {
        next.add(key);
    }

    openGroups.value = next;
}

function resetGroup(group: ThemeSettingsGroup): void {
    for (const field of group.settings) {
        if (
            field.id &&
            field.type !== 'header' &&
            field.type !== 'paragraph' &&
            field.default !== undefined
        ) {
            options.onUpdateSetting(field.id, field.default);
        }
    }
}

function resolveGroupFields(group: ThemeSettingsGroup): ResolvedField[] {
    const resolved: ResolvedField[] = [];

    for (const setting of group.settings) {
        const propField = mapSettingToPropertyField(setting);
        const registered = editor.ui.state.propertyFields.get(propField.type);

        if (!registered || typeof registered.render === 'string') {
            continue;
        }

        resolved.push({
            setting,
            propField,
            component: registered.render as Component,
        });
    }

    return resolved;
}
</script>

<template>
    <div class="divide-y">
        <div v-if="presets.length > 0" class="space-y-1.5 p-3">
            <label class="Editor-UI-header__title" style="font-weight: 600">
                Theme Preset
            </label>
            <div class="grid grid-cols-2 gap-1.5">
                <Button
                    v-for="preset in presets"
                    :key="preset.id"
                    variant="secondary"
                    size="sm"
                    @click="options.onApplyPreset(preset.id)"
                >
                    {{ preset.name }}
                </Button>
            </div>
        </div>

        <div
            v-for="(group, idx) in groups"
            :key="groupKey(group, idx)"
            class="Editor-UI-accordion__item"
            style="border-color: var(--editor-ui-color-border)"
        >
            <button
                type="button"
                class="Editor-UI-accordion__trigger"
                :style="{
                    display: 'flex',
                    width: '100%',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    padding: '10px 14px',
                    fontSize: '13px',
                    fontWeight: '600',
                    color: 'var(--editor-ui-color-text)',
                    background: openGroups.has(groupKey(group, idx))
                        ? 'var(--editor-ui-color-surface-muted)'
                        : 'transparent',
                    cursor: 'pointer',
                }"
                @click="toggleGroup(groupKey(group, idx))"
            >
                <span>{{ group.name }}</span>
                <span
                    style="
                        font-size: 11px;
                        color: var(--editor-ui-color-text-secondary);
                    "
                >
                    {{ openGroups.has(groupKey(group, idx)) ? '▴' : '▾' }}
                </span>
            </button>

            <div
                v-if="openGroups.has(groupKey(group, idx))"
                class="space-y-3 px-3.5 py-3"
            >
                <component
                    :is="entry.component"
                    v-for="(entry, fIdx) in resolveGroupFields(group)"
                    :key="entry.setting.id || `field-${fIdx}`"
                    :field="entry.propField"
                    :model-value="
                        values[entry.setting.id] ?? entry.propField.default
                    "
                    @update:model-value="
                        (next: unknown) =>
                            options.onUpdateSetting(entry.setting.id, next)
                    "
                />

                <div
                    style="
                        padding-top: 6px;
                        border-top: 1px solid var(--editor-ui-color-border);
                        display: flex;
                        justify-content: flex-end;
                    "
                >
                    <Button
                        variant="plain"
                        size="sm"
                        @click="resetGroup(group)"
                    >
                        Reset to defaults
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
