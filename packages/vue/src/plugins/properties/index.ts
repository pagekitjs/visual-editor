import type { ComposeEditorPlugin } from '@pagekitjs/editor';
import { ref } from 'vue';
import type { StudioBridge, FontOption, PickerRegistry } from '../../types';
import {
    inferMediaKind,
    MEDIA_PICKER_MODAL_ID,
    PROPERTIES_CONTEXT,
    type MediaLibraryItem,
    type MediaPickerModalState,
} from './context';
import ColorPaletteField from './fields/ColorPaletteField.vue';
import EntityPickerField from './fields/EntityPickerField.vue';
import FontField from './fields/FontField.vue';
import GradientField from './fields/GradientField.vue';
import HeadingField from './fields/HeadingField.vue';
import InfoField from './fields/InfoField.vue';
import LinkField from './fields/LinkField.vue';
import MediaField from './fields/MediaField.vue';
import PaletteColorField from './fields/PaletteColorField.vue';
import { MediaPickerModal, type MediaPickerOptions } from './media';
import { DEFAULT_FONTS } from './styles';

export interface PropertiesPluginOptions {
    bridge: StudioBridge;
    getPickers?: () => PickerRegistry;
    getPalette?: () => Record<string, string>;
    fonts?: FontOption[];
    /** Typed configuration options for the built-in Media Library modal and cropper. */
    media?: MediaPickerOptions;
}

function seedMediaItems(getPickers: () => PickerRegistry): MediaLibraryItem[] {
    return (getPickers().media ?? [])
        .filter((m) => Boolean(m.url ?? m.value))
        .map((m) => {
            const url = (m.url ?? m.value)!;
            const meta = m.meta as
                | { mime_type?: string; type?: string; size_bytes?: number }
                | undefined;

            return {
                id: m.id,
                label: m.label || 'Media asset',
                title: m.label || 'Media asset',
                url,
                type: inferMediaKind(
                    {
                        mime_type: meta?.mime_type,
                        type: meta?.type,
                        url,
                    },
                    'image',
                ),
                mime_type: meta?.mime_type,
                size_bytes: meta?.size_bytes ?? null,
            };
        });
}

/**
 * Registers custom Liquid property field renderers (`link`, `media`, `image`,
 * `entity-picker`, `font`, `gradient`, `palette-color`, `color-palette`,
 * `heading`, `info`) and a session-persistent Pagekit media picker modal
 * alongside `@pagekitjs/plugin-common-properties`.
 */
export function createPropertiesPlugin(
    options: PropertiesPluginOptions,
): ComposeEditorPlugin {
    const getPickers = options.getPickers ?? (() => ({}));
    const fonts = options.fonts ?? DEFAULT_FONTS;

    return ({ editor, vueApp }) => {
        const mediaModalState = ref<MediaPickerModalState>({
            kind: 'image',
            currentUrl: '',
            onSelect: null,
        });
        const mediaItems = ref<MediaLibraryItem[]>(seedMediaItems(getPickers));
        const mediaLoaded = ref(false);

        vueApp.provide(PROPERTIES_CONTEXT, {
            editor,
            bridge: options.bridge,
            getPickers,
            getPalette: options.getPalette,
            fonts,
            mediaModalState,
            mediaItems,
            mediaLoaded,
            mediaOptions: options.media ?? {},
        });

        editor.ui.registerModal({
            id: MEDIA_PICKER_MODAL_ID,
            title: 'Media Library',
            size: '6xl',
            render: MediaPickerModal,
        });

        editor.ui.registerPropertyField({
            type: 'link',
            render: LinkField,
        });
        editor.ui.registerPropertyField({
            type: 'media',
            render: MediaField,
        });
        editor.ui.registerPropertyField({
            type: 'image',
            render: MediaField,
        });
        editor.ui.registerPropertyField({
            type: 'entity-picker',
            render: EntityPickerField,
        });
        editor.ui.registerPropertyField({
            type: 'font',
            render: FontField,
        });
        editor.ui.registerPropertyField({
            type: 'gradient',
            render: GradientField,
        });
        editor.ui.registerPropertyField({
            type: 'palette-color',
            render: PaletteColorField,
        });
        editor.ui.registerPropertyField({
            type: 'color-palette',
            render: ColorPaletteField,
        });
        editor.ui.registerPropertyField({
            type: 'heading',
            render: HeadingField,
        });
        editor.ui.registerPropertyField({
            type: 'info',
            render: InfoField,
        });
    };
}
