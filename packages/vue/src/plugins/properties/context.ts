import type { PagekitEditor } from '@pagekitjs/editor';
import { inject, type InjectionKey, type Ref } from 'vue';
import type {
    DynamicSourceCategory,
    DynamicSourceItem,
    FontOption,
    LinkCategory,
    LinkItem,
    MediaKind,
    PickerRegistry,
    StudioBridge,
    UploadedMedia,
} from '../../types';
import type { MediaPickerOptions } from './media/types';

export { inferMediaKind } from './media/utils';

export const MEDIA_PICKER_MODAL_ID = 'studio-media-picker';

export interface MediaLibraryItem extends UploadedMedia {
    id: string;
    label: string;
    url: string;
    type: MediaKind;
}

export interface MediaPickerModalState {
    kind: MediaKind;
    currentUrl: string;
    onSelect: ((url: string) => void) | null;
}

export interface PropertiesContext {
    editor: PagekitEditor;
    bridge: StudioBridge;
    getPickers: () => PickerRegistry;
    getLinkCategories: () => LinkCategory[];
    getDynamicSourceCategories: () => DynamicSourceCategory[];
    getPageId?: () => string | undefined;
    linkItemsCache: Ref<Record<string, LinkItem[]>>;
    dynamicSourcesCache: Ref<Record<string, DynamicSourceItem[]>>;
    getPalette?: () => Record<string, string>;
    fonts: FontOption[];
    mediaModalState: Ref<MediaPickerModalState>;
    mediaItems: Ref<MediaLibraryItem[]>;
    mediaLoaded: Ref<boolean>;
    mediaOptions: MediaPickerOptions;
}

export const PROPERTIES_CONTEXT: InjectionKey<PropertiesContext> =
    Symbol('pagekit-studio:properties');

export function usePropertiesContext(): PropertiesContext {
    const context = inject(PROPERTIES_CONTEXT);

    if (!context) {
        throw new Error(
            'usePropertiesContext() must be called inside a mounted Studio editor with createPropertiesPlugin().',
        );
    }

    return context;
}
