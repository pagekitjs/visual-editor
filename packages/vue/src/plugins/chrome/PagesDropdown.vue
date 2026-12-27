<script setup lang="ts">
import type { DropdownGroup, DropdownItem } from '@pagekitjs/editor';
import { Dropdown } from '@pagekitjs/editor/ui';
import { computed, ref } from 'vue';
import type { PageListItem } from '../../types';
import { useChromeContext } from './context';

const CREATE_NEW_VALUE = '__studio_create_new__';

const chrome = useChromeContext();
const items = ref<PageListItem[]>([...(chrome.pages ?? [])]);
const creating = ref(false);

const currentValue = computed(() => {
    const match = items.value.find(
        (page) =>
            page.page_id === chrome.pageId ||
            page.id === chrome.pageId,
    );

    return match?.id ?? chrome.pageId;
});

async function createNew(): Promise<void> {
    if (
        creating.value ||
        (!chrome.onCreatePage && !chrome.bridge.createPage)
    ) {
        return;
    }

    creating.value = true;
    try {
        const created = chrome.onCreatePage
            ? await chrome.onCreatePage()
            : await chrome.bridge.createPage?.({
                  name: 'Untitled',
              });

        if (created) {
            items.value = [created, ...items.value];
            chrome.onNavigatePage?.(
                created.customize_url ?? created.edit_url,
                created,
            );
        }
    } finally {
        creating.value = false;
    }
}

const groups = computed<DropdownGroup[]>(() => {
    const pageItems: DropdownItem[] = items.value.map((page) => ({
        id: page.id,
        value: page.id,
        label: page.name,
        badge:
            page.status === 'published' && !page.has_unpublished_changes
                ? 'Live'
                : 'Draft',
        onClick: () => {
            const isCurrent =
                page.page_id === chrome.pageId ||
                page.id === chrome.pageId;

            if (!isCurrent) {
                chrome.onNavigatePage?.(
                    page.customize_url ?? page.edit_url,
                    page,
                );
            }
        },
    }));

    const list: DropdownGroup[] = [
        {
            id: 'pages',
            label: chrome.pagesTitle ?? 'Pages',
            items: pageItems,
        },
    ];

    if (chrome.bridge.createPage) {
        list.push({
            id: 'actions',
            items: [
                {
                    id: CREATE_NEW_VALUE,
                    value: CREATE_NEW_VALUE,
                    label: creating.value ? 'Creating…' : '+ New page',
                    disabled: creating.value,
                    onClick: () => {
                        void createNew();
                    },
                },
            ],
        });
    }

    return list;
});

const placeholder = computed(
    () => chrome.pageName ?? chrome.pagesTitle ?? 'Pages',
);

const searchPlaceholder = computed(
    () => `Search ${(chrome.pagesTitle ?? 'pages').toLowerCase()}…`,
);
</script>

<template>
    <Dropdown
        :model-value="currentValue"
        :groups="groups"
        :placeholder="placeholder"
        searchable
        :search-placeholder="searchPlaceholder"
        width="260px"
    />
</template>
