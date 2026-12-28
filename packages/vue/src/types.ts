export interface StudioBlock {
    type: string;
    disabled?: boolean;
    static?: boolean;
    settings: Record<string, unknown>;
    blocks?: Record<string, StudioBlock>;
    block_order?: string[];
}

export interface StudioSection {
    type: string;
    disabled?: boolean;
    settings: Record<string, unknown>;
    blocks?: Record<string, StudioBlock>;
    block_order?: string[];
}

export interface StudioRegion {
    id: string;
    name: string;
    sections: Record<string, StudioSection>;
    order: string[];
}

export type StudioRegionsMap = Record<string, StudioRegion>;

export interface StudioPage {
    schema_version: string;
    layout: string;
    sections: Record<string, StudioSection>;
    order: string[];
}

export interface PageMeta {
    id: string;
    name: string;
    status: string;
    has_unpublished_changes?: boolean;
    scheduled_publish_at?: string | null;
    version_number: number;
    content: StudioPage;
    public_url?: string | null;
}

export interface SettingOption {
    label: string;
    value: string;
}

export interface SettingSchema {
    id: string;
    type: string;
    label?: string;
    default?: unknown;
    options?: Array<string | SettingOption>;
    min?: number;
    max?: number;
    step?: number;
    unit?: string;
    required?: boolean;
    group?: string;
    placeholder?: string;
    visible_if?: unknown;
    css_var?: string;
    info?: string;
    variant?: string;
    rows?: number;
    responsive?: boolean;
    inline?: boolean;
    multiline?: boolean;
}

export interface ThemeSettingsGroup {
    name: string;
    settings: SettingSchema[];
}

export interface BlockSchemaDefinition {
    type: string;
    name: string;
    description?: string;
    icon?: string;
    preview_image?: string;
    preview?: BlockPreviewDefinition;
    limit?: number;
    max_blocks?: number;
    accepts?: string[];
    rejects?: string[];
    settings?: SettingSchema[];
    presets?: SectionPreset[];
}

export interface SectionPresetBlock {
    id?: string;
    type: string;
    name?: string;
    static?: boolean;
    settings?: Record<string, unknown>;
    blocks?: SectionPresetBlock[];
}

export interface SectionPreset {
    name: string;
    description?: string | null;
    icon?: string | null;
    category?: string | null;
    preview_image?: string | null;
    settings?: Record<string, unknown>;
    blocks?: SectionPresetBlock[];
}

export type BlockPresetDefinition = SectionPreset;

export interface BlockPreviewDefinition {
    image?: string | null;
    settings?: Record<string, unknown>;
    blocks?: SectionPresetBlock[];
}

export interface SectionSchema {
    type: string;
    name: string;
    description?: string;
    icon?: string;
    category?: string;
    preview_image?: string;
    preview?: BlockPreviewDefinition;
    limit?: number;
    max_blocks?: number;
    settings?: SettingSchema[];
    blocks?: BlockSchemaDefinition[];
    presets?: SectionPreset[];
    provides?: Record<string, string>;
    ai?: {
        purpose?: string;
        when_to_use?: string;
    };
}

export interface ThemeMeta {
    id: string;
    version_id?: string;
    semver?: string;
    digest?: string;
    sections: Record<string, SectionSchema>;
    settings_schema?:
        | Array<ThemeSettingsGroup | SettingSchema>
        | Record<string, unknown>;
    settings_values?: Record<string, unknown>;
    editor_css?: string;
}

export interface ThemePreset {
    id: string;
    name: string;
    description?: string;
    settings: Record<string, unknown>;
}

export interface ValidationIssue {
    path: string;
    rule: string;
    message: string;
    severity?: 'error' | 'warning';
    suggestion?: string;
}

export type StudioPatchOp =
    | {
          op: 'set';
          path: string;
          value: unknown;
          unset_on_null?: boolean;
      }
    | {
          op: 'add_section';
          id?: string;
          type: string;
          settings?: Record<string, unknown>;
          blocks?: Record<string, StudioBlock>;
          block_order?: string[];
          disabled?: boolean;
          index?: number;
          after?: string;
      }
    | {
          op: 'add_block';
          section: string;
          parent_path?: string[];
          id?: string;
          type: string;
          settings?: Record<string, unknown>;
          blocks?: Record<string, StudioBlock>;
          block_order?: string[];
          disabled?: boolean;
          static?: boolean;
          index?: number;
          after?: string;
      }
    | {
          op: 'move';
          section: string;
          parent_path?: string[];
          block?: string;
          index?: number;
          after?: string;
      }
    | {
          op: 'remove';
          section: string;
          parent_path?: string[];
          block?: string;
      }
    | {
          op: 'toggle_disabled';
          section: string;
          parent_path?: string[];
          block?: string;
          disabled: boolean;
      }
    | {
          op: 'replace_all';
          page: StudioPage;
      };

export interface ApplyOpsResponse {
    ok: boolean;
    status: number;
    version_number?: number;
    content?: StudioPage;
    inverse_ops?: StudioPatchOp[];
    current_version?: number | null;
    issues?: ValidationIssue[];
    warnings?: ValidationIssue[];
}

export interface RemotePageState {
    id: string;
    name: string;
    status: string;
    has_unpublished_changes?: boolean;
    version_number: number;
    content: StudioPage;
    public_url?: string | null;
}

export interface PreviewEffects {
    html: Record<string, string>;
    css: string[];
    js: string[];
}

export interface ManifestIssue {
    block_type: string;
    code: string;
    message: string;
    severity: 'error' | 'warning';
}

export interface ManifestBlockDefinition {
    type: string;
    kind: 'section' | 'block' | 'platform';
    name: string;
    description?: string | null;
    settings?: SettingSchema[];
    accepts?: string[];
    rejects?: string[];
    private?: boolean;
    static?: boolean;
    ghost?: boolean;
    repeated?: boolean;
    limit?: number | null;
    max_blocks?: number | null;
    presets?: SectionPreset[];
    icon?: string | null;
    category?: string | null;
    preview_image?: string | null;
    preview?: BlockPreviewDefinition | null;
    provides?: Record<string, string>;
    meta?: Record<string, unknown>;
}

export interface BlockManifest {
    version: number;
    digest: string;
    blocks: ManifestBlockDefinition[];
    issues?: ManifestIssue[];
}

export interface StudioConfig {
    /** Hash parameter prefix for preview iframe handshake (default: 'studio'). */
    hashPrefix?: string;
    /** Style element ID used when pushing live CSS custom properties into the preview. */
    themeTokensStyleId?: string;
    /** Debounce delay (ms) before preview updates are dispatched. */
    previewUpdateDelay?: number;
    /** Optional viewport device presets passed to `createPagekitEditor({ devices })`. */
    devices?: {
        presets?: Array<{
            id: string;
            label: string;
            width: number;
            icon?: string;
        }>;
    };
    /** Optional custom CSS variable generator for instant live theme token preview. */
    generateCssVars?: (
        values: Record<string, unknown>,
    ) => Record<string, string>;
}

export interface StudioFeatures {
    /** Sync selected block ID to `?block=...` query param (default: true). */
    urlState?: boolean;
    /** Prefetch GDPR-friendly Bunny Fonts catalog for Font pickers (default: false). */
    bunnyFonts?: boolean;
    /** Poll remote document state for external/MCP reconciliation (default: true). */
    externalSync?: boolean;
}

export interface StudioUiOptions {
    /** Editor color theme ('light' default in @pagekitjs/editor v1.3+, or 'dark'). */
    theme?: 'light' | 'dark';
    /** Properties panel alignment ('left' | 'right'). */
    propertiesPanelAlign?: 'left' | 'right';
    /** Block inserter UI mode ('popover' | 'panel'). */
    blocksDisplayMode?: 'popover' | 'panel';
    /** Sidebar title for the page navigator (default: 'Pages'). */
    pagesTitle?: string;
}

export interface RenderSectionsPayload {
    pageId: string;
    sectionIds: string[];
    content?: Partial<StudioPage> & {
        sections: Record<string, StudioSection>;
    };
    regions?: StudioRegionsMap;
    baseVersion?: number;
    settings?: Record<string, unknown>;
    mode?: 'editor' | 'preview';
}

export interface RenderSectionsOptions {
    signal?: AbortSignal;
}

export type MediaKind = 'image' | 'video' | 'audio' | 'file';

export interface UploadedMedia {
    id?: string;
    url: string;
    title?: string;
    alt_text?: string | null;
    type?: MediaKind;
    mime_type?: string;
    size_bytes?: number | null;
    created_at?: string;
}

export interface PickerItem {
    id: string;
    label: string;
    value?: string;
    url?: string;
    meta?: Record<string, unknown>;
}

/**
 * Generic registry of picker items keyed by entity/media kind
 * (e.g. `{ page: [...], product: [...], form: [...], media: [...] }`).
 */
export type PickerRegistry = Record<string, PickerItem[]>;

export interface PageListItem {
    id: string;
    page_id?: string;
    name: string;
    status?: string;
    has_unpublished_changes?: boolean;
    edit_url: string;
    customize_url?: string;
}

export interface HeaderAction {
    id: string;
    label: string;
    slot?: 'left' | 'center' | 'right';
    order?: number;
    variant?: 'default' | 'primary' | 'secondary';
    onClick: () => void | Promise<void>;
}

export interface FontOption {
    label: string;
    value: string;
    google?: string;
}

/**
 * Transport contract between `@pagekitjs/studio` and any backend (Laravel, Node, etc.).
 */
export interface StudioBridge {
    getPreviewFrameUrl(
        pageId: string,
        params?: Record<string, string>,
    ): string;
    renderSections(
        payload: RenderSectionsPayload,
        options?: RenderSectionsOptions,
    ): Promise<PreviewEffects | null>;
    getManifest?(
        pageId: string,
        options?: { signal?: AbortSignal },
    ): Promise<BlockManifest | null>;
    applyOps(
        pageId: string,
        baseVersion: number,
        ops: StudioPatchOp[],
    ): Promise<ApplyOpsResponse>;
    fetchPageState?(
        pageId: string,
    ): Promise<RemotePageState | null>;
    publishPage?(
        pageId: string,
    ): Promise<{ ok: boolean; status?: string }>;
    updateThemeSettings?(settings: Record<string, unknown>): Promise<boolean>;
    uploadMedia?(
        file: File,
        kind: MediaKind,
        meta?: {
            title?: string;
            alt_text?: string | null;
            onProgress?: (percent: number) => void;
        },
    ): Promise<UploadedMedia | null>;
    updateMedia?(
        mediaId: string,
        payload: { title?: string; alt_text?: string | null },
    ): Promise<UploadedMedia | null>;
    listMedia?(params?: {
        kind?: MediaKind;
        query?: string;
    }): Promise<UploadedMedia[]>;
    deleteMedia?(mediaId: string): Promise<boolean>;
    createPage?(payload: {
        name?: string;
    }): Promise<PageListItem | null>;
}

export type SaveState = 'saved' | 'saving' | 'dirty' | 'conflict' | 'error';
