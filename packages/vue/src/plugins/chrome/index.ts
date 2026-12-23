import type { ComposeEditorPlugin } from '@pagekitjs/editor';
import { ref, type Ref } from 'vue';
import type {
    StudioBridge,
    HeaderAction,
    DocumentListItem,
} from '../../types';
import BackIconButton from './BackIconButton.vue';
import {
    CHROME_PLUGIN_CONTEXT,
    UNSAVED_CHANGES_MODAL_ID,
    type UnsavedChangesPrompt,
} from './context';
import PagesDropdown from './PagesDropdown.vue';
import UnsavedChangesModal from './UnsavedChangesModal.vue';
import ViewPageIconButton from './ViewPageIconButton.vue';

export interface ChromePluginOptions {
    bridge: StudioBridge;
    documentId: string;
    documentName?: string;
    documentKind?: string;
    documents?: DocumentListItem[];
    documentsTitle?: string;
    headerActions?: HeaderAction[];
    viewPageUrl?: string | null;
    onBack?: () => void;
    onViewPage?: (url: string) => void;
    onNavigateDocument?: (url: string, doc?: DocumentListItem) => void;
    onCreateDocument?: () => Promise<DocumentListItem | null>;
    unsavedPrompt?: Ref<UnsavedChangesPrompt | null>;
}

/**
 * Framework-agnostic editor chrome plugin registering Vue SFCs
 * (`BackIconButton`, `PagesDropdown`, `UnsavedChangesModal`) into
 * `@pagekitjs/editor`'s header slots and modal registry.
 */
export function createChromePlugin(
    options: ChromePluginOptions,
): ComposeEditorPlugin {
    return ({ vueApp, editor }) => {
        const unsavedPrompt =
            options.unsavedPrompt ?? ref<UnsavedChangesPrompt | null>(null);

        vueApp.provide(CHROME_PLUGIN_CONTEXT, {
            ...options,
            editor,
            unsavedPrompt,
        });

        editor.ui.registerModal({
            id: UNSAVED_CHANGES_MODAL_ID,
            title: 'Unsaved changes',
            size: 'sm',
            render: UnsavedChangesModal,
        });

        editor.ui.removeHeaderAction('back-button');
        editor.ui.removeHeaderAction('title');

        if (options.onBack) {
            editor.ui.registerHeaderAction({
                id: 'back-button',
                slot: 'left',
                order: -200,
                render: BackIconButton,
            });
        }

        if (options.documents && options.documents.length > 0) {
            editor.ui.registerHeaderAction({
                id: 'studio-pages-dropdown',
                slot: 'center',
                order: 10,
                render: PagesDropdown,
            });
        }

        if (options.viewPageUrl) {
            editor.ui.registerHeaderAction({
                id: 'studio-view-page',
                slot: 'right',
                order: 90,
                render: ViewPageIconButton,
            });
        }

        for (const action of options.headerActions ?? []) {
            editor.ui.registerHeaderAction({
                id: action.id,
                slot: action.slot ?? 'right',
                order: action.order ?? 80,
                button: {
                    text: action.label,
                    variant: action.variant ?? 'secondary',
                    onClick: () => {
                        void action.onClick();
                    },
                },
            });
        }
    };
}
