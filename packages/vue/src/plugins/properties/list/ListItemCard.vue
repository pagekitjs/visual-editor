<script setup lang="ts">
import { PropertyField } from '@pagekitjs/editor/ui';
import type { ListItemRecord, ListSubfieldDefinition } from './types';

defineProps<{
    item: ListItemRecord;
    title: string;
    index: number;
    total: number;
    expanded: boolean;
    canRemove: boolean;
    itemSchema: ListSubfieldDefinition[];
}>();

const emit = defineEmits<{
    toggle: [];
    'update-field': [fieldId: string, value: unknown];
    'move-up': [];
    'move-down': [];
    remove: [];
}>();

function handleSubfieldUpdate(fieldId: string, value: unknown): void {
    emit('update-field', fieldId, value);
}
</script>

<template>
    <div
        class="pk-list-card"
        :class="{ 'pk-list-card--expanded': expanded }"
    >
        <div class="pk-list-card__header">
            <button
                type="button"
                class="pk-list-card__trigger"
                :aria-expanded="expanded"
                @click="emit('toggle')"
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="pk-list-card__chevron"
                    :class="{ 'pk-list-card__chevron--open': expanded }"
                >
                    <path d="m9 18 6-6-6-6" />
                </svg>
                <span class="pk-list-card__title">{{ title }}</span>
            </button>

            <div class="pk-list-card__actions">
                <button
                    type="button"
                    class="pk-list-card__btn"
                    :disabled="index === 0"
                    title="Move up"
                    aria-label="Move item up"
                    @click.stop="emit('move-up')"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="m18 15-6-6-6 6" />
                    </svg>
                </button>
                <button
                    type="button"
                    class="pk-list-card__btn"
                    :disabled="index === total - 1"
                    title="Move down"
                    aria-label="Move item down"
                    @click.stop="emit('move-down')"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                </button>
                <button
                    v-if="canRemove"
                    type="button"
                    class="pk-list-card__btn pk-list-card__btn--danger"
                    title="Remove item"
                    aria-label="Remove item"
                    @click.stop="emit('remove')"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M18 6 6 18" />
                        <path d="m6 6 12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <div v-if="expanded" class="pk-list-card__body">
            <PropertyField
                v-for="subField in itemSchema"
                :key="String(subField.id)"
                :field="subField"
                :model-value="item[String(subField.id)]"
                @update:model-value="
                    handleSubfieldUpdate(String(subField.id), $event)
                "
            />
        </div>
    </div>
</template>

<style scoped>
.pk-list-card {
    border-radius: 10px;
    border: 1px solid var(--editor-ui-color-border, #e5e7eb);
    background: var(--editor-ui-color-surface, #ffffff);
    transition: border-color 120ms ease;
}

.pk-list-card--expanded {
    border-color: var(--editor-ui-color-border-input, #d1d5db);
}

.pk-list-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    padding: 6px 8px;
}

.pk-list-card__trigger {
    display: flex;
    flex: 1;
    min-width: 0;
    align-items: center;
    gap: 6px;
    border: 0;
    background: transparent;
    padding: 2px 0;
    text-align: left;
    color: var(--editor-ui-color-text, #111827);
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
}

.pk-list-card__chevron {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: var(--editor-ui-color-icon, #6b7280);
    transition: transform 140ms ease;
}

.pk-list-card__chevron--open {
    transform: rotate(90deg);
}

.pk-list-card__title {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pk-list-card__actions {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    gap: 2px;
}

.pk-list-card__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--editor-ui-color-icon, #6b7280);
    cursor: pointer;
    transition: color 120ms ease, background-color 120ms ease;
}

.pk-list-card__btn:hover:not(:disabled) {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-list-card__btn--danger:hover:not(:disabled) {
    color: var(--editor-ui-color-critical, #dc2626);
}

.pk-list-card__btn:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}

.pk-list-card__btn svg {
    width: 13px;
    height: 13px;
}

.pk-list-card__body {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 10px;
    border-top: 1px solid var(--editor-ui-color-border, #e5e7eb);
}
</style>
