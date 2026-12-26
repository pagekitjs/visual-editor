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
    <div class="ps-theme-settings">
        <div v-if="presets.length > 0" class="ps-theme-presets">
            <div class="Editor-UI-panel__header ps-theme-presets-header">
                <div class="__pagekit ps-theme-presets-title-wrap">
                    <label class="Editor-UI-header__title ps-theme-presets-title">
                        Theme Preset
                    </label>
                </div>
            </div>
            <div class="ps-theme-presets-grid">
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
            class="Editor-UI-accordion__item ps-theme-group"
        >
            <button
                type="button"
                class="Editor-UI-accordion__trigger ps-theme-group-trigger"
                :class="{
                    'ps-theme-group-trigger--open': openGroups.has(
                        groupKey(group, idx),
                    ),
                }"
                @click="toggleGroup(groupKey(group, idx))"
            >
                <span>{{ group.name }}</span>
                <span class="ps-theme-group-chevron">
                    {{ openGroups.has(groupKey(group, idx)) ? '▴' : '▾' }}
                </span>
            </button>

            <div
                v-if="openGroups.has(groupKey(group, idx))"
                class="ps-theme-group-body"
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

                <div class="ps-theme-group-footer">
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

<style scoped>
.ps-theme-settings > :not(:first-child) {
    border-top: 1px solid var(--editor-ui-color-border);
}

.ps-theme-presets {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    padding: 0.75rem;
}

.ps-theme-presets-header {
    flex: none;
}

.ps-theme-presets-title-wrap {
    display: flex;
    min-width: 0;
    flex: 1;
    align-items: center;
    gap: 0.375rem;
}

.ps-theme-presets-title {
    font-weight: 600;
}

.ps-theme-presets-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.375rem;
}

.ps-theme-group {
    border-color: var(--editor-ui-color-border);
}

.ps-theme-group-trigger {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    padding: 10px 14px;
    font-size: 13px;
    font-weight: 600;
    color: var(--editor-ui-color-text);
    background: transparent;
    cursor: pointer;
}

.ps-theme-group-trigger--open {
    background: var(--editor-ui-color-surface-muted);
}

.ps-theme-group-chevron {
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-theme-group-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 0.75rem 0.875rem;
}

.ps-theme-group-footer {
    display: flex;
    justify-content: flex-end;
    padding-top: 6px;
    border-top: 1px solid var(--editor-ui-color-border);
}
</style>
