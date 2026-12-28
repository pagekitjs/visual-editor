<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, ref } from 'vue';
import type { DynamicSourceRef } from '../../../types';
import { humanizeCategoryLabel, LinkIcon } from '../link';
import {
    createDefaultListItem,
    DynamicSourcePopover,
    isDynamicSourceRef,
    ListItemCard,
    normalizeDynamicSourceConfig,
    resolveListItemTitle,
    type ListFieldValue,
    type ListItemRecord,
    type ListSubfieldDefinition,
} from '../list';
import { asString } from '../styles';

const props = defineProps<{
    field: Record<string, unknown>;
    modelValue?: unknown;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: ListFieldValue];
}>();

const expandedIndex = ref<number | null>(null);
const dynamicPopoverOpen = ref(false);
const dynamicAnchorRef = ref<HTMLDivElement | null>(null);
const lastManualItems = ref<ListItemRecord[] | null>(null);

const label = computed(() => asString(props.field.label, 'Items'));
const helpText = computed(() => asString(props.field.info) || undefined);
const addLabel = computed(
    () =>
        asString(props.field.addLabel) ||
        asString(props.field.add_label) ||
        'Add item',
);
const itemLabel = computed(
    () =>
        asString(props.field.itemLabel) ||
        asString(props.field.item_label) ||
        undefined,
);

const itemSchema = computed<ListSubfieldDefinition[]>(() => {
    const raw = props.field.itemSchema ?? props.field.item_schema;

    if (Array.isArray(raw) && raw.length > 0) {
        return raw as ListSubfieldDefinition[];
    }

    // Sensible default schema if a consumer registers a `list` field without explicit item_schema
    return [
        {
            id: 'label',
            type: 'text',
            label: 'Label',
            placeholder: 'Label',
            default: 'Link',
        },
        {
            id: 'url',
            type: 'link',
            label: 'Link',
            placeholder: '#',
            default: '#',
        },
    ];
});

const minItems = computed(() => {
    const raw = props.field.minItems ?? props.field.min_items;

    return typeof raw === 'number' && raw >= 0 ? raw : 0;
});

const maxItems = computed(() => {
    const raw = props.field.maxItems ?? props.field.max_items;

    return typeof raw === 'number' && raw > 0 ? Math.min(100, raw) : 100;
});

const dynamicConfig = computed(() =>
    normalizeDynamicSourceConfig(
        props.field.dynamicSource ?? props.field.dynamic_source,
    ),
);

const connectedSource = computed<DynamicSourceRef | null>(() =>
    isDynamicSourceRef(props.modelValue) ? props.modelValue : null,
);

const items = computed<ListItemRecord[]>(() => {
    if (Array.isArray(props.modelValue)) {
        return props.modelValue.filter(
            (entry): entry is ListItemRecord =>
                Boolean(entry) &&
                typeof entry === 'object' &&
                !Array.isArray(entry),
        );
    }

    return [];
});

const canAdd = computed(() => items.value.length < maxItems.value);
const canRemove = computed(() => items.value.length > minItems.value);

function toggleItem(index: number): void {
    expandedIndex.value = expandedIndex.value === index ? null : index;
}

function addItem(): void {
    if (!canAdd.value) {
        return;
    }

    const next = [...items.value, createDefaultListItem(itemSchema.value)];
    expandedIndex.value = next.length - 1;
    emit('update:modelValue', next);
}

function updateItemField(
    index: number,
    fieldId: string,
    value: unknown,
): void {
    const next = items.value.map((item, i) =>
        i === index ? { ...item, [fieldId]: value } : item,
    );
    emit('update:modelValue', next);
}

function moveItem(index: number, delta: number): void {
    const target = index + delta;

    if (target < 0 || target >= items.value.length) {
        return;
    }

    const next = [...items.value];
    const [moved] = next.splice(index, 1);

    if (!moved) {
        return;
    }

    next.splice(target, 0, moved);

    if (expandedIndex.value === index) {
        expandedIndex.value = target;
    } else if (expandedIndex.value === target) {
        expandedIndex.value = index;
    }

    emit('update:modelValue', next);
}

function removeItem(index: number): void {
    if (!canRemove.value) {
        return;
    }

    const next = items.value.filter((_, i) => i !== index);

    if (expandedIndex.value === index) {
        expandedIndex.value = null;
    } else if (expandedIndex.value !== null && expandedIndex.value > index) {
        expandedIndex.value -= 1;
    }

    emit('update:modelValue', next);
}

function handleConnectSource(sourceRef: DynamicSourceRef): void {
    // Save the current manual array (even when empty) when leaving manual mode;
    // preserve the existing snapshot when switching from one dynamic source to another.
    if (!connectedSource.value) {
        lastManualItems.value = [...items.value];
    }

    dynamicPopoverOpen.value = false;
    expandedIndex.value = null;
    emit('update:modelValue', sourceRef);
}

function handleDisconnectSource(): void {
    const fallback =
        lastManualItems.value ??
        (Array.isArray(props.field.default)
            ? (JSON.parse(
                  JSON.stringify(props.field.default),
              ) as ListItemRecord[])
            : []);

    emit('update:modelValue', fallback);
}
</script>

<template>
    <div class="w-full">
        <div class="Editor-UI-field Editor-UI-field--stacked">
            <div class="pk-list-field__header">
                <label class="Editor-UI-field__label">{{ label }}</label>

                <div
                    v-if="dynamicConfig.allow"
                    ref="dynamicAnchorRef"
                    class="pk-list-field__ds-anchor"
                >
                    <button
                        type="button"
                        class="pk-list-field__ds-btn"
                        :class="{
                            'pk-list-field__ds-btn--connected':
                                Boolean(connectedSource),
                        }"
                        :title="
                            connectedSource
                                ? `Connected to ${connectedSource.label ?? connectedSource.$source}`
                                : 'Connect dynamic backend data'
                        "
                        aria-label="Connect dynamic backend data"
                        :aria-expanded="dynamicPopoverOpen"
                        @click.stop="dynamicPopoverOpen = !dynamicPopoverOpen"
                    >
                        <LinkIcon icon="database" :size="15" />
                    </button>

                    <DynamicSourcePopover
                        v-if="dynamicPopoverOpen"
                        :config="dynamicConfig"
                        :current-source="connectedSource?.$source ?? null"
                        :anchor-el="dynamicAnchorRef"
                        @select="handleConnectSource"
                        @close="dynamicPopoverOpen = false"
                    />
                </div>
            </div>

            <div class="Editor-UI-field__control pk-list-field">
                <!-- Connected dynamic backend source view -->
                <div v-if="connectedSource" class="pk-list-field__connected">
                    <div class="pk-list-field__connected-info">
                        <LinkIcon
                            icon="database"
                            :size="15"
                            class="pk-list-field__connected-icon"
                        />
                        <div class="pk-list-field__connected-text">
                            <span class="pk-list-field__connected-label">
                                {{
                                    connectedSource.label ||
                                    connectedSource.$source
                                }}
                            </span>
                            <span class="pk-list-field__connected-meta">
                                {{
                                    connectedSource.category
                                        ? humanizeCategoryLabel(
                                              connectedSource.category,
                                          )
                                        : 'Dynamic source'
                                }}
                            </span>
                        </div>
                    </div>

                    <div class="pk-list-field__connected-actions">
                        <button
                            type="button"
                            class="pk-list-field__connected-btn"
                            title="Change dynamic source"
                            @click.stop="dynamicPopoverOpen = true"
                        >
                            Change
                        </button>
                        <button
                            type="button"
                            class="pk-list-field__connected-clear"
                            title="Disconnect dynamic source"
                            aria-label="Disconnect dynamic source"
                            @click="handleDisconnectSource"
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

                <!-- Manual list items editor -->
                <div v-else class="pk-list-field__items">
                    <ListItemCard
                        v-for="(item, index) in items"
                        :key="index"
                        :item="item"
                        :title="
                            resolveListItemTitle(
                                item,
                                itemLabel,
                                itemSchema,
                                index,
                            )
                        "
                        :index="index"
                        :total="items.length"
                        :expanded="expandedIndex === index"
                        :can-remove="canRemove"
                        :item-schema="itemSchema"
                        @toggle="toggleItem(index)"
                        @update-field="
                            (fieldId, val) =>
                                updateItemField(index, fieldId, val)
                        "
                        @move-up="moveItem(index, -1)"
                        @move-down="moveItem(index, 1)"
                        @remove="removeItem(index)"
                    />

                    <div v-if="items.length === 0" class="pk-list-field__empty">
                        No items yet.
                    </div>

                    <Button
                        v-if="canAdd"
                        variant="secondary"
                        size="sm"
                        class="pk-list-field__add"
                        @click="addItem"
                    >
                        + {{ addLabel }}
                    </Button>
                </div>
            </div>
        </div>

        <p v-if="helpText" class="Editor-UI-field__help">
            {{ helpText }}
        </p>
    </div>
</template>

<style scoped>
.pk-list-field__header {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.pk-list-field__ds-anchor {
    position: relative;
    display: inline-flex;
    align-items: center;
}

.pk-list-field__ds-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--editor-ui-color-icon, #6b7280);
    cursor: pointer;
    transition: color 120ms ease, background-color 120ms ease;
}

.pk-list-field__ds-btn:hover {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-list-field__ds-btn--connected {
    color: var(--editor-ui-color-selected, #2563eb);
    background: color-mix(
        in srgb,
        var(--editor-ui-color-selected, #2563eb) 12%,
        transparent
    );
}

.pk-list-field {
    width: 100%;
}

.pk-list-field__items {
    display: flex;
    flex-direction: column;
    gap: 6px;
    width: 100%;
}

.pk-list-field__empty {
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px dashed var(--editor-ui-color-border, #e5e7eb);
    text-align: center;
    font-size: 12px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
}

.pk-list-field__add {
    width: 100%;
    justify-content: center;
}

.pk-list-field__connected {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    width: 100%;
    padding: 8px 10px;
    border-radius: 10px;
    border: 1px solid
        color-mix(
            in srgb,
            var(--editor-ui-color-selected, #2563eb) 35%,
            var(--editor-ui-color-border, #e5e7eb)
        );
    background: color-mix(
        in srgb,
        var(--editor-ui-color-selected, #2563eb) 6%,
        var(--editor-ui-color-surface, #ffffff)
    );
}

.pk-list-field__connected-info {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    flex: 1;
}

.pk-list-field__connected-icon {
    color: var(--editor-ui-color-selected, #2563eb);
}

.pk-list-field__connected-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.pk-list-field__connected-label {
    font-size: 13px;
    font-weight: 500;
    color: var(--editor-ui-color-text, #111827);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pk-list-field__connected-meta {
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
}

.pk-list-field__connected-actions {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
}

.pk-list-field__connected-btn {
    border: 0;
    border-radius: 6px;
    background: transparent;
    padding: 3px 6px;
    font-size: 11px;
    font-weight: 500;
    color: var(--editor-ui-color-selected, #2563eb);
    cursor: pointer;
}

.pk-list-field__connected-btn:hover {
    background: color-mix(
        in srgb,
        var(--editor-ui-color-selected, #2563eb) 12%,
        transparent
    );
}

.pk-list-field__connected-clear {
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
}

.pk-list-field__connected-clear:hover {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-list-field__connected-clear svg {
    width: 14px;
    height: 14px;
}
</style>
