export type DocumentChannel = 'web' | 'email' | 'form' | (string & {});

export interface StudioBlock {
    type: string;
    disabled?: boolean;
    settings: Record<string, unknown>;
}

export interface StudioSection {
    type: string;
    disabled?: boolean;
    settings: Record<string, unknown>;
    blocks?: Record<string, StudioBlock>;
    block_order?: string[];
}

export interface StudioDocument {
    schema_version: string;
    kind: string;
    channel: DocumentChannel;
    layout: string;
    sections: Record<string, StudioSection>;
    order: string[];
}

export interface DocumentMeta {
    id: string;
    name: string;
    kind: string;
    channel: DocumentChannel;
    status: string;
    has_unpublished_changes?: boolean;
    scheduled_publish_at?: string | null;
    version_number: number;
    content: StudioDocument;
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
    icon?: string;
    preview_image?: string;
    limit?: number;
    settings?: SettingSchema[];
}

export interface SectionPresetBlock {
    type: string;
    settings?: Record<string, unknown>;
}

export interface SectionPreset {
    name: string;
    settings?: Record<string, unknown>;
    blocks?: SectionPresetBlock[];
}

export interface SectionSchema {
    type: string;
    name: string;
    icon?: string;
    category?: string;
    preview_image?: string;
    channels?: DocumentChannel[];
    limit?: number;
    max_blocks?: number;
    settings?: SettingSchema[];
    blocks?: BlockSchemaDefinition[];
    presets?: SectionPreset[];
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
          id?: string;
          type: string;
          settings?: Record<string, unknown>;
          disabled?: boolean;
          index?: number;
          after?: string;
      }
    | {
          op: 'move';
          section: string;
          block?: string;
          index?: number;
          after?: string;
      }
    | {
          op: 'remove';
          section: string;
          block?: string;
      }
    | {
          op: 'toggle_disabled';
          section: string;
          block?: string;
          disabled: boolean;
      }
    | {
          op: 'replace_all';
          document: StudioDocument;
      };

export interface ApplyOpsResponse {
    ok: boolean;
    status: number;
    version_number?: number;
    content?: StudioDocument;
    inverse_ops?: StudioPatchOp[];
    current_version?: number | null;
    issues?: ValidationIssue[];
}

export interface RemoteDocumentState {
    id: string;
    name: string;
    status: string;
    has_unpublished_changes?: boolean;
    version_number: number;
    content: StudioDocument;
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
    settings?: SettingSchema[];
    accepts?: string[];
    rejects?: string[];
    private?: boolean;
    static?: boolean;
    ghost?: boolean;
    repeated?: boolean;
    limit?: number | null;
    max_blocks?: number | null;
    channels?: DocumentChannel[];
    presets?: SectionPreset[];
    icon?: string | null;
    category?: string | null;
    preview_image?: string | null;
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
    /** Chrome region IDs managed outside the main section order (default: ['header', 'footer']). */
    chromeRegionIds?: string[];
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
    /** Sidebar title for the document navigator (default: 'Pages'). */
    documentsTitle?: string;
}

export interface RenderSectionsPayload {
    documentId: string;
    sectionIds: string[];
    content: Partial<StudioDocument> & {
        sections: Record<string, StudioSection>;
    };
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

export interface DocumentListItem {
    id: string;
    document_id?: string;
    name: string;
    kind?: string;
    status?: string;
    has_unpublished_changes?: boolean;
    edit_url: string;
    customize_url?: string;
}

export interface ChromeSectionsMap {
    header?: StudioSection | null;
    footer?: StudioSection | null;
    [regionId: string]: StudioSection | null | undefined;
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
        documentId: string,
        params?: Record<string, string>,
    ): string;
    renderSections(
        payload: RenderSectionsPayload,
        options?: RenderSectionsOptions,
    ): Promise<PreviewEffects | null>;
    getManifest?(
        documentId: string,
        options?: { signal?: AbortSignal },
    ): Promise<BlockManifest | null>;
    applyOps(
        documentId: string,
        baseVersion: number,
        ops: StudioPatchOp[],
    ): Promise<ApplyOpsResponse>;
    fetchDocumentState?(
        documentId: string,
    ): Promise<RemoteDocumentState | null>;
    publishDocument?(
        documentId: string,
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
    createDocument?(payload: {
        kind?: string;
        name?: string;
    }): Promise<DocumentListItem | null>;
}

export type SaveState = 'saved' | 'saving' | 'dirty' | 'conflict' | 'error';
