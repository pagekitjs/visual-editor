<script setup lang="ts">
import type { DropdownGroup, DropdownItem } from '@pagekitjs/editor';
import { Dropdown } from '@pagekitjs/editor/ui';
import { computed, ref } from 'vue';
import type { DocumentListItem } from '../../types';
import { useChromeContext } from './context';

const CREATE_NEW_VALUE = '__studio_create_new__';

const chrome = useChromeContext();
const items = ref<DocumentListItem[]>([...(chrome.documents ?? [])]);
const creating = ref(false);

const currentValue = computed(() => {
    const match = items.value.find(
        (doc) =>
            doc.document_id === chrome.documentId ||
            doc.id === chrome.documentId,
    );

    return match?.id ?? chrome.documentId;
});

async function createNew(): Promise<void> {
    if (
        creating.value ||
        (!chrome.onCreateDocument && !chrome.bridge.createDocument)
    ) {
        return;
    }

    creating.value = true;
    try {
        const created = chrome.onCreateDocument
            ? await chrome.onCreateDocument()
            : await chrome.bridge.createDocument?.({
                  kind: chrome.documentKind,
                  name: 'Untitled',
              });

        if (created) {
            items.value = [created, ...items.value];
            chrome.onNavigateDocument?.(
                created.customize_url ?? created.edit_url,
                created,
            );
        }
    } finally {
        creating.value = false;
    }
}

const groups = computed<DropdownGroup[]>(() => {
    const documentItems: DropdownItem[] = items.value.map((doc) => ({
        id: doc.id,
        value: doc.id,
        label: doc.name,
        badge:
            doc.status === 'published' && !doc.has_unpublished_changes
                ? 'Live'
                : 'Draft',
        onClick: () => {
            const isCurrent =
                doc.document_id === chrome.documentId ||
                doc.id === chrome.documentId;

            if (!isCurrent) {
                chrome.onNavigateDocument?.(
                    doc.customize_url ?? doc.edit_url,
                    doc,
                );
            }
        },
    }));

    const list: DropdownGroup[] = [
        {
            id: 'documents',
            label: chrome.documentsTitle ?? 'Pages',
            items: documentItems,
        },
    ];

    if (chrome.bridge.createDocument) {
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
    () => chrome.documentName ?? chrome.documentsTitle ?? 'Pages',
);

const searchPlaceholder = computed(
    () => `Search ${(chrome.documentsTitle ?? 'pages').toLowerCase()}…`,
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
