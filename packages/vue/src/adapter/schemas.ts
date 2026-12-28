import type {
    BlockPreset,
    BlockSchema,
    BlockStructure,
    PropertyField,
} from '@pagekitjs/types';
import { SECTION_TYPE_PREFIX } from '../core/constants';
import type {
    BlockManifest,
    ManifestBlockDefinition,
    SectionPresetBlock,
    SectionSchema,
    SettingSchema,
} from '../types';
import { resolveBlockIcon } from './icons';
import { stripSectionTypePrefix } from './ids';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

interface FieldDescriptor {
    field: string;
    copy?: readonly string[];
    fixed?: Record<string, unknown>;
}

/**
 * Pure lookup table from canonical PHP-normalised setting types to Pagekit
 * `PropertyField` descriptors. Unknown setting types throw loudly instead of
 * silently degrading to a text input.
 */
const SETTING_FIELD_TABLE: Record<string, FieldDescriptor> = {
    text: { field: 'text', copy: ['placeholder'] },
    textarea: {
        field: 'textarea',
        copy: ['rows', 'placeholder', 'variant'],
        fixed: { variant: 'plain' },
    },
    richtext: {
        field: 'textarea',
        copy: ['rows', 'placeholder'],
    },
    inline_richtext: {
        field: 'textarea',
        copy: ['rows', 'placeholder'],
    },
    number: { field: 'number', copy: ['min', 'max', 'step', 'unit'] },
    range: { field: 'range', copy: ['min', 'max', 'step', 'unit'] },
    checkbox: {
        field: 'boolean',
        copy: ['variant'],
        fixed: { variant: 'switch' },
    },
    select: { field: 'select', copy: ['options', 'variant'] },
    text_alignment: { field: 'align', copy: ['variant', 'options'] },
    typography_preset: { field: 'select', copy: ['options', 'variant'] },
    color: { field: 'color' },
    palette_color: { field: 'palette-color' },
    color_palette: { field: 'color-palette', copy: ['min', 'max'] },
    gradient: { field: 'gradient' },
    image: { field: 'media', fixed: { mediaKind: 'image' } },
    video: { field: 'media', fixed: { mediaKind: 'video' } },
    url: { field: 'link', copy: ['placeholder'] },
    link_list: { field: 'entity-picker', fixed: { entityKind: 'menu' } },
    list: {
        field: 'list',
        copy: [
            'item_schema',
            'item_label',
            'add_label',
            'min_items',
            'max_items',
            'dynamic_source',
        ],
    },
    entity: { field: 'entity-picker', copy: ['entity_kind'] },
    font: { field: 'font' },
    spacing: { field: 'spacing' },
    header: { field: 'heading', copy: ['content'] },
    paragraph: { field: 'info', copy: ['content', 'link'] },
};

function normalizeOptions(
    opts?: Array<string | { label: string; value: string }>,
): Array<{ label: string; value: string }> {
    return (opts ?? []).map((opt) =>
        typeof opt === 'string' ? { label: opt, value: opt } : opt,
    );
}

function mapPresetBlockRecursive(child: SectionPresetBlock): BlockStructure {
    return {
        ...(child.id ? { id: child.id } : {}),
        type: child.type,
        ...(child.name ? { name: child.name } : {}),
        ...(child.static ? { static: true } : {}),
        properties: cloneJson(child.settings ?? {}),
        children: Array.isArray(child.blocks)
            ? child.blocks.map(mapPresetBlockRecursive)
            : [],
    };
}

/**
 * Map a PHP-normalised `SettingSchema` to a Pagekit `PropertyField`.
 * Throws if the setting type is unregistered or if a required setting has no default.
 */
export function mapSettingToPropertyField(
    setting: SettingSchema,
): PropertyField {
    const descriptor = SETTING_FIELD_TABLE[setting.type];

    if (!descriptor) {
        throw new Error(
            `Unregistered setting type "${setting.type}" on setting "${setting.id}".`,
        );
    }

    if (
        setting.required &&
        setting.type !== 'header' &&
        setting.type !== 'paragraph' &&
        (setting.default === undefined ||
            setting.default === null ||
            setting.default === '')
    ) {
        throw new Error(
            `Required setting "${setting.id}" must declare a non-empty default value.`,
        );
    }

    const field: Record<string, unknown> = {
        id: setting.id,
        type: descriptor.field,
        label: setting.label ?? setting.id,
        ...descriptor.fixed,
    };

    if (setting.default !== undefined) {
        field.default = cloneJson(setting.default);
    }

    if (setting.group) {
        field.group = setting.group;
    }

    if (setting.visible_if) {
        field.visibleIf = cloneJson(setting.visible_if);
    }

    if (setting.info) {
        field.info = setting.info;
    }

    if (setting.responsive) {
        field.responsive = true;
    }

    if (setting.inline) {
        field.inline = true;
    }

    if (setting.multiline) {
        field.multiline = true;
    }

    const raw = setting as unknown as Record<string, unknown>;

    for (const key of descriptor.copy ?? []) {
        const val = raw[key];

        if (val === undefined) {
            continue;
        }

        if (key === 'options' && Array.isArray(val)) {
            field.options = cloneJson(
                normalizeOptions(
                    val as Array<string | { label: string; value: string }>,
                ),
            );
        } else if (key === 'entity_kind') {
            field.entityKind = val;
        } else if (key === 'item_schema' && Array.isArray(val)) {
            field.itemSchema = (val as SettingSchema[])
                .filter((sub) => sub && sub.type !== 'list')
                .map(mapSettingToPropertyField);
        } else if (key === 'item_label') {
            field.itemLabel = val;
        } else if (key === 'add_label') {
            field.addLabel = val;
        } else if (key === 'min_items') {
            field.minItems = val;
        } else if (key === 'max_items') {
            field.maxItems = val;
        } else if (key === 'dynamic_source') {
            field.dynamicSource = cloneJson(val);
        } else {
            field[key] = cloneJson(val);
        }
    }

    return field as PropertyField;
}

/**
 * Convert a backend-resolved `BlockManifest` 1:1 into `@pagekitjs/types` `BlockSchema[]`.
 */
export function manifestToBlockSchemas(manifest: BlockManifest): BlockSchema[] {
    const out: BlockSchema[] = [];

    for (const def of manifest.blocks) {
        const isSection = def.kind === 'section';

        const presets: BlockPreset[] = (def.presets ?? []).map((preset) => ({
            name: preset.name,
            ...(preset.description ? { description: preset.description } : {}),
            ...(preset.icon ? { icon: preset.icon } : {}),
            ...(preset.category ? { category: preset.category } : {}),
            ...(preset.preview_image
                ? { previewImageUrl: preset.preview_image }
                : {}),
            properties: cloneJson(preset.settings ?? {}),
            ...(Array.isArray(preset.blocks) && preset.blocks.length > 0
                ? {
                      children: preset.blocks.map(mapPresetBlockRecursive),
                  }
                : {}),
        }));

        const previewImageUrl =
            def.preview_image ?? def.preview?.image ?? undefined;

        const schema: BlockSchema = {
            type: def.type,
            properties: (def.settings ?? []).map(mapSettingToPropertyField),
            accepts: def.accepts ?? [],
            ...(def.rejects && def.rejects.length > 0
                ? { rejects: def.rejects }
                : {}),
            ...(def.private ? { private: true } : {}),
            ...(presets.length > 0 ? { presets } : {}),
            meta: {
                ...def.meta,
                name: def.name,
                ...(def.description ? { description: def.description } : {}),
                kind: def.kind,
                isSection,
                icon: resolveBlockIcon(def.icon, isSection),
                category:
                    def.category ?? (isSection ? 'Sections' : 'Blocks'),
                ...(previewImageUrl ? { previewImageUrl } : {}),
                ...(def.preview ? { preview: cloneJson(def.preview) } : {}),
                ...(def.provides && Object.keys(def.provides).length > 0
                    ? { provides: cloneJson(def.provides) }
                    : {}),
                ...(def.static ? { static: true } : {}),
                ...(def.ghost ? { ghost: true } : {}),
                ...(def.repeated ? { repeated: true } : {}),
                ...(typeof def.limit === 'number' ? { limit: def.limit } : {}),
                ...(typeof def.max_blocks === 'number'
                    ? { maxBlocks: def.max_blocks }
                    : {}),
            },
        };

        out.push(schema);
    }

    return out;
}

/**
 * Derive a section-keyed `Record<string, SectionSchema>` index from a `BlockManifest`
 * for fast lookup during `studioPageToEditorPage` hydration.
 */
export function manifestToSectionIndex(
    manifest: BlockManifest,
): Record<string, SectionSchema> {
    const byType = new Map<string, ManifestBlockDefinition>();

    for (const def of manifest.blocks) {
        byType.set(def.type, def);
    }

    const index: Record<string, SectionSchema> = {};

    for (const def of manifest.blocks) {
        if (def.kind !== 'section') {
            continue;
        }

        const sectionType = stripSectionTypePrefix(def.type);
        const childBlocks = (def.accepts ?? [])
            .map((childType) => byType.get(childType))
            .filter((b): b is ManifestBlockDefinition => b !== undefined)
            .map((b) => ({
                type: b.type,
                name: b.name,
                description: b.description ?? undefined,
                icon: b.icon ?? undefined,
                preview_image: b.preview_image ?? undefined,
                preview: b.preview ?? undefined,
                limit: b.limit ?? undefined,
                max_blocks: b.max_blocks ?? undefined,
                accepts: b.accepts ?? [],
                rejects: b.rejects ?? [],
                settings: b.settings ?? [],
                presets: b.presets ?? [],
            }));

        index[sectionType] = {
            type: sectionType,
            name: def.name,
            description: def.description ?? undefined,
            icon: def.icon ?? undefined,
            category: def.category ?? undefined,
            preview_image: def.preview_image ?? undefined,
            preview: def.preview ?? undefined,
            limit: def.limit ?? undefined,
            max_blocks: def.max_blocks ?? undefined,
            settings: def.settings ?? [],
            blocks: childBlocks,
            presets: def.presets ?? [],
            provides: def.provides,
        };
    }

    return index;
}

/**
 * Translate theme `SectionSchema` definitions into Pagekit `BlockSchema[]`
 * using global shared block types.
 */
export function themeToBlockSchemas(
    sections: Record<string, SectionSchema>,
): BlockSchema[] {
    const blocks: ManifestBlockDefinition[] = [];
    const emittedBlocks = new Set<string>();

    for (const [sectionType, schema] of Object.entries(sections)) {
        const extendedSchema = schema as SectionSchema & {
            enabled_on?: { regions?: string[]; templates?: string[] };
            disabled_on?: { regions?: string[]; templates?: string[] };
        };

        blocks.push({
            type: `${SECTION_TYPE_PREFIX}${sectionType}`,
            kind: 'section',
            name: schema.name ?? sectionType,
            description: schema.description ?? schema.ai?.purpose ?? null,
            settings: schema.settings ?? [],
            accepts: (schema.blocks ?? []).map((b) => b.type),
            rejects: ['section:*'],
            limit: schema.limit ?? null,
            max_blocks: schema.max_blocks ?? null,
            presets: schema.presets ?? [],
            icon: schema.icon ?? null,
            category: schema.category ?? 'Sections',
            preview_image: schema.preview_image ?? null,
            preview: schema.preview ?? null,
            provides: schema.provides,
            meta: {
                description: schema.description ?? schema.ai?.purpose ?? '',
                ...(extendedSchema.enabled_on
                    ? { enabledOn: extendedSchema.enabled_on }
                    : {}),
                ...(extendedSchema.disabled_on
                    ? { disabledOn: extendedSchema.disabled_on }
                    : {}),
            },
        });

        for (const childSchema of schema.blocks ?? []) {
            if (emittedBlocks.has(childSchema.type)) {
                continue;
            }
            emittedBlocks.add(childSchema.type);

            blocks.push({
                type: childSchema.type,
                kind: 'block',
                name: childSchema.name ?? childSchema.type,
                description: childSchema.description ?? null,
                settings: childSchema.settings ?? [],
                accepts: childSchema.accepts ?? [],
                rejects: childSchema.rejects ?? ['section:*'],
                private: childSchema.type.startsWith('_'),
                limit: childSchema.limit ?? null,
                max_blocks: childSchema.max_blocks ?? null,
                presets: childSchema.presets ?? [],
                icon: childSchema.icon ?? null,
                category: schema.name ?? sectionType,
                preview_image: childSchema.preview_image ?? null,
                preview: childSchema.preview ?? null,
            });
        }
    }

    return manifestToBlockSchemas({ version: 1, digest: 'local', blocks });
}
