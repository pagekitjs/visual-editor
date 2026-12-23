import type { MediaKind } from '../../../types';

export type MediaFilterTab = 'all' | MediaKind;
export type MediaSortOrder = 'newest' | 'name';

export interface CropAspectPreset {
    label: string;
    value: number | null;
}

export interface FileTypeMeta {
    label: string;
    color: string;
    bg: string;
    kind: 'pdf' | 'sheet' | 'doc' | 'archive' | 'file';
}

export interface UploadProgressItem {
    id: string;
    name: string;
    size: number;
    kind: MediaKind;
    previewUrl?: string;
    progress: number;
    status: 'uploading' | 'error';
    error?: string;
}

export interface MediaPickerOptions {
    /** Override accepted MIME types/extensions per filter tab. */
    accept?: Partial<Record<MediaFilterTab, string>>;
    /** Custom cropper aspect ratio presets (defaults to Free, 1:1, 4:3, 16:9, 3:4, 9:16). */
    aspectPresets?: CropAspectPreset[];
    /** Override or add file-type icon badges keyed by uppercase extension (e.g. 'PDF', 'FIG'). */
    fileTypes?: Record<string, Partial<FileTypeMeta>>;
    /** Allow cropping/rotating/flipping images inside the edit view (default: true). */
    enableCrop?: boolean;
    /** Show the "Add from URL" button in the modal header (default: true). */
    enableUrlInput?: boolean;
    /** Show the refresh icon button in the modal header (default: true). */
    enableRefresh?: boolean;
    /** Tailwind CSS columns class for the masonry grid. */
    masonryColumnsClass?: string;
    /** Optional maximum upload file size in bytes (checked client-side before upload). */
    maxUploadBytes?: number;
}
