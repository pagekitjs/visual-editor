<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { LinkItem } from '../../../types';
import { usePropertiesContext } from '../context';
import {
    buildLinkCategories,
    isExternalUrl,
    isLikelyCustomUrl,
    LinkIcon,
    LinkPickerPopover,
    normalizeCustomUrl,
    resolveLinkDisplay,
    type LinkPickerView,
    type NormalizedLinkCategory,
} from '../link';
import { asString } from '../styles';

const props = defineProps<{
    field: Record<string, unknown>;
    modelValue?: unknown;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const { bridge, getPickers, getLinkCategories, getPageId, linkItemsCache } =
    usePropertiesContext();

const rootRef = ref<HTMLDivElement | null>(null);
const inputRef = ref<HTMLInputElement | null>(null);
const popoverRef = ref<InstanceType<typeof LinkPickerPopover> | null>(null);

const open = ref(false);
const view = ref<LinkPickerView>('categories');
const activeCategoryId = ref<string | null>(null);
const isTyping = ref(false);
const draftText = ref('');
const loadingItems = ref(false);
const placement = ref<'bottom' | 'top'>('bottom');
const fetchedItems = ref<LinkItem[] | null>(null);

let activeController: AbortController | null = null;
let searchTimer: ReturnType<typeof setTimeout> | null = null;

const current = computed(() => asString(props.modelValue));
const label = computed(() => asString(props.field.label, 'Link'));
const helpText = computed(() => asString(props.field.info) || undefined);
const placeholder = computed(
    () => asString(props.field.placeholder) || 'Paste a link or search',
);

const categories = computed<NormalizedLinkCategory[]>(() =>
    buildLinkCategories(
        getLinkCategories(),
        getPickers(),
        linkItemsCache.value,
    ),
);

const activeCategory = computed<NormalizedLinkCategory | null>(() => {
    if (!activeCategoryId.value) {
        return null;
    }

    return (
        categories.value.find((c) => c.id === activeCategoryId.value) ?? null
    );
});

const displayedItems = computed<LinkItem[]>(() => {
    if (fetchedItems.value !== null) {
        return fetchedItems.value;
    }

    return activeCategory.value?.items ?? [];
});

const resolvedDisplay = computed(() =>
    resolveLinkDisplay(current.value, categories.value),
);

const inputValue = computed(() =>
    isTyping.value ? draftText.value : resolvedDisplay.value.displayText,
);

const canOpenExternal = computed(() => {
    const val = current.value.trim();

    return val.length > 0 && val !== '#' && (isExternalUrl(val) || val.startsWith('/'));
});

const hasClearableValue = computed(
    () => (isTyping.value ? draftText.value.length > 0 : current.value.length > 0),
);

function updatePlacement(): void {
    const el = rootRef.value;

    if (!el || typeof window === 'undefined') {
        return;
    }

    const rect = el.getBoundingClientRect();
    const spaceBelow = window.innerHeight - rect.bottom;
    placement.value = spaceBelow < 270 && rect.top > spaceBelow ? 'top' : 'bottom';
}

function abortPending(): void {
    if (searchTimer) {
        clearTimeout(searchTimer);
        searchTimer = null;
    }

    if (activeController) {
        activeController.abort();
        activeController = null;
    }

    loadingItems.value = false;
}

async function fetchCategoryLinks(
    categoryId: string,
    query = '',
): Promise<void> {
    if (!bridge.listLinks) {
        return;
    }

    abortPending();
    const controller = new AbortController();
    activeController = controller;
    loadingItems.value = true;

    try {
        const response = await bridge.listLinks({
            category: categoryId,
            query: query.trim() || undefined,
            pageId: getPageId?.(),
            signal: controller.signal,
        });

        if (controller.signal.aborted) {
            return;
        }

        const items = Array.isArray(response)
            ? response
            : Array.isArray(response?.items)
              ? response.items
              : null;

        if (items !== null) {
            fetchedItems.value = items;

            // Update shared session cache when loading unfiltered category items
            if (query.trim() === '') {
                linkItemsCache.value = {
                    ...linkItemsCache.value,
                    [categoryId]: items,
                };
            }
        }
    } catch (error) {
        if (!(error instanceof Error && error.name === 'AbortError')) {
            // Gracefully retain cached/initial items on network errors
        }
    } finally {
        if (activeController === controller) {
            activeController = null;
            loadingItems.value = false;
        }
    }
}

function openPopover(): void {
    updatePlacement();
    open.value = true;
}

function shouldCommitDraftAsCustomUrl(raw: string): boolean {
    const trimmed = raw.trim();

    return trimmed === '' || isLikelyCustomUrl(trimmed);
}

function closePopover(commitIfNeeded = false): void {
    // Only commit custom URL drafts from the root view; never commit category filter search text as a link.
    if (
        commitIfNeeded &&
        view.value === 'categories' &&
        isTyping.value &&
        shouldCommitDraftAsCustomUrl(draftText.value)
    ) {
        commitTypedValue(draftText.value);
    }

    abortPending();
    open.value = false;
    view.value = 'categories';
    activeCategoryId.value = null;
    fetchedItems.value = null;
    isTyping.value = false;
    draftText.value = '';
}

function commitTypedValue(raw: string): void {
    const normalized = normalizeCustomUrl(raw);

    if (normalized !== null) {
        emit('update:modelValue', normalized);
    }
}

function handleFocus(): void {
    openPopover();
}

function handleInput(event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    isTyping.value = true;
    draftText.value = value;

    if (!open.value) {
        openPopover();
    }

    if (view.value === 'items' && activeCategoryId.value && bridge.listLinks) {
        if (searchTimer) {
            clearTimeout(searchTimer);
        }

        const categoryId = activeCategoryId.value;
        searchTimer = setTimeout(() => {
            void fetchCategoryLinks(categoryId, value);
        }, 180);
    }
}

function handleSelectCategory(category: NormalizedLinkCategory): void {
    activeCategoryId.value = category.id;
    view.value = 'items';
    fetchedItems.value = null;
    isTyping.value = false;
    draftText.value = '';
    void fetchCategoryLinks(category.id);
    void nextTick(() => inputRef.value?.focus());
}

function handleBack(): void {
    abortPending();
    view.value = 'categories';
    activeCategoryId.value = null;
    fetchedItems.value = null;
    isTyping.value = false;
    draftText.value = '';
    void nextTick(() => inputRef.value?.focus());
}

function handleSelectItem(item: LinkItem): void {
    emit('update:modelValue', item.url);
    closePopover(false);
}

function handleSelectCustom(url: string): void {
    emit('update:modelValue', url);
    closePopover(false);
}

function handleClear(): void {
    abortPending();
    isTyping.value = false;
    draftText.value = '';
    emit('update:modelValue', '');
    void nextTick(() => {
        inputRef.value?.focus();
        openPopover();
    });
}

function handleKeydown(event: KeyboardEvent): void {
    if (!open.value && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
        event.preventDefault();
        openPopover();

        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        popoverRef.value?.moveHighlight(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        popoverRef.value?.moveHighlight(-1);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const handled = popoverRef.value?.confirmHighlighted();

        if (
            !handled &&
            view.value === 'categories' &&
            isTyping.value &&
            shouldCommitDraftAsCustomUrl(draftText.value)
        ) {
            commitTypedValue(draftText.value);
            closePopover(false);
        }
    } else if (event.key === 'Escape') {
        if (open.value) {
            event.stopPropagation();

            if (view.value === 'items') {
                handleBack();
            } else {
                closePopover(false);
            }
        }
    }
}

function handleInputFocusOut(event: FocusEvent): void {
    const next = event.relatedTarget as Node | null;

    if (next && rootRef.value?.contains(next)) {
        return;
    }

    closePopover(true);
}

function handleClickOutside(event: MouseEvent): void {
    if (
        open.value &&
        rootRef.value &&
        !rootRef.value.contains(event.target as Node)
    ) {
        closePopover(true);
    }
}

watch(current, () => {
    if (!open.value) {
        isTyping.value = false;
        draftText.value = '';
    }
});

onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
});

onBeforeUnmount(() => {
    abortPending();
    document.removeEventListener('mousedown', handleClickOutside);
});
</script>

<template>
    <div class="w-full">
        <div class="Editor-UI-field Editor-UI-field--stacked">
            <div class="pk-link-field__header">
                <label class="Editor-UI-field__label">{{ label }}</label>
                <a
                    v-if="canOpenExternal"
                    :href="current"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="pk-link-field__open"
                    title="Open link in new tab"
                    aria-label="Open link in new tab"
                >
                    <LinkIcon icon="external" :size="15" />
                </a>
            </div>

            <div ref="rootRef" class="Editor-UI-field__control pk-link-field">
                <div
                    class="pk-link-field__box"
                    :class="{ 'pk-link-field__box--focused': open }"
                    @click="inputRef?.focus()"
                >
                    <LinkIcon
                        :icon="
                            isTyping && isExternalUrl(draftText)
                                ? 'external'
                                : resolvedDisplay.icon
                        "
                        :size="16"
                        class="pk-link-field__leading-icon"
                    />

                    <input
                        ref="inputRef"
                        type="text"
                        role="combobox"
                        :aria-expanded="open"
                        aria-autocomplete="list"
                        :value="inputValue"
                        :placeholder="
                            view === 'items' && activeCategory
                                ? `Search ${activeCategory.label.toLowerCase()}…`
                                : placeholder
                        "
                        class="pk-link-field__input"
                        @focus="handleFocus"
                        @focusout="handleInputFocusOut"
                        @input="handleInput"
                        @keydown="handleKeydown"
                    />

                    <button
                        v-if="hasClearableValue"
                        type="button"
                        class="pk-link-field__clear"
                        aria-label="Clear link"
                        title="Clear link"
                        @mousedown.prevent
                        @click.stop="handleClear"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="pk-link-field__clear-svg"
                        >
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                </div>

                <LinkPickerPopover
                    v-if="open"
                    ref="popoverRef"
                    :categories="categories"
                    :view="view"
                    :active-category="activeCategory"
                    :items="displayedItems"
                    :loading="loadingItems"
                    :query="isTyping ? draftText : ''"
                    :current-url="current"
                    :placement="placement"
                    @select-category="handleSelectCategory"
                    @select-item="handleSelectItem"
                    @select-custom="handleSelectCustom"
                    @back="handleBack"
                />
            </div>
        </div>

        <p v-if="helpText" class="Editor-UI-field__help">
            {{ helpText }}
        </p>
    </div>
</template>

<style scoped>
.pk-link-field__header {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.pk-link-field__open {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 6px;
    color: var(--editor-ui-color-icon, #6b7280);
    text-decoration: none;
    transition: color 120ms ease, background-color 120ms ease;
}

.pk-link-field__open:hover {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-link-field {
    position: relative;
    width: 100%;
}

.pk-link-field__box {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    min-height: 36px;
    padding: 0 10px;
    border-radius: 10px;
    border: 1px solid var(--editor-ui-color-border-input, #d1d5db);
    background: var(--editor-ui-color-surface, #ffffff);
    cursor: text;
    transition: border-color 120ms ease, box-shadow 120ms ease;
}

.pk-link-field__box--focused {
    border-color: var(--editor-ui-color-selected, #2563eb);
    box-shadow: 0 0 0 2px
        color-mix(
            in srgb,
            var(--editor-ui-color-selected, #2563eb) 20%,
            transparent
        );
}

.pk-link-field__leading-icon {
    color: var(--editor-ui-color-icon, #6b7280);
}

.pk-link-field__input {
    flex: 1;
    min-width: 0;
    border: 0;
    outline: none;
    background: transparent;
    padding: 7px 0;
    font-size: 13px;
    line-height: 1.3;
    color: var(--editor-ui-color-text, #111827);
}

.pk-link-field__input::placeholder {
    color: var(--editor-ui-color-text-secondary, #9ca3af);
}

.pk-link-field__clear {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    padding: 0;
    border: 0;
    border-radius: 9999px;
    background: transparent;
    color: var(--editor-ui-color-icon, #6b7280);
    cursor: pointer;
    transition: color 120ms ease, background-color 120ms ease;
}

.pk-link-field__clear:hover {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-link-field__clear-svg {
    width: 14px;
    height: 14px;
}
</style>
