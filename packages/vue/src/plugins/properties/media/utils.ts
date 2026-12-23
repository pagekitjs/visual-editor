import type { MediaKind } from '../../../types';
import type { CropAspectPreset, FileTypeMeta, MediaFilterTab } from './types';

export const DEFAULT_ACCEPT_BY_KIND: Record<MediaFilterTab, string> = {
    all: 'image/*,video/*,audio/*,.pdf,.zip,.doc,.docx,.csv,.txt,.md,.markdown',
    image: 'image/*',
    video: 'video/*',
    audio: 'audio/*',
    file: '.pdf,.zip,.doc,.docx,.xls,.xlsx,.csv,.txt,.md,.markdown,.rtf,.json',
};

export const DEFAULT_FILTER_TABS: Array<{ id: MediaFilterTab; label: string }> =
    [
        { id: 'all', label: 'All' },
        { id: 'image', label: 'Images' },
        { id: 'video', label: 'Videos' },
        { id: 'audio', label: 'Audio' },
        { id: 'file', label: 'Files' },
    ];

export const DEFAULT_ASPECT_PRESETS: CropAspectPreset[] = [
    { label: 'Free', value: null },
    { label: '1:1', value: 1 },
    { label: '4:3', value: 4 / 3 },
    { label: '16:9', value: 16 / 9 },
    { label: '3:4', value: 3 / 4 },
    { label: '9:16', value: 9 / 16 },
];

export const DEFAULT_MASONRY_COLUMNS_CLASS =
    'columns-2 gap-3 sm:columns-3 md:columns-4 lg:columns-5';

export function inferMediaKind(
    input?: {
        mime_type?: string | null;
        type?: string | null;
        url?: string | null;
    },
    fallback: MediaKind = 'image',
): MediaKind {
    if (
        input?.type === 'image' ||
        input?.type === 'video' ||
        input?.type === 'audio' ||
        input?.type === 'file'
    ) {
        return input.type;
    }

    const mime = input?.mime_type?.toLowerCase() ?? '';

    if (mime.startsWith('image/')) {
        return 'image';
    }

    if (mime.startsWith('video/')) {
        return 'video';
    }

    if (mime.startsWith('audio/')) {
        return 'audio';
    }

    if (
        mime.startsWith('text/') ||
        mime === 'application/pdf' ||
        mime === 'application/json' ||
        mime === 'application/xml' ||
        mime.includes('zip') ||
        mime.includes('compressed') ||
        mime.includes('document') ||
        mime.includes('spreadsheet') ||
        mime.includes('msword') ||
        mime.includes('ms-excel')
    ) {
        return 'file';
    }

    const url = (input?.url ?? '').split('?')[0]?.toLowerCase() ?? '';

    if (/\.(mp4|webm|mov|m4v|ogv)$/.test(url)) {
        return 'video';
    }

    if (/\.(mp3|wav|ogg|m4a|flac|aac)$/.test(url)) {
        return 'audio';
    }

    if (
        /\.(pdf|zip|rar|7z|tar|gz|doc|docx|xls|xlsx|csv|txt|md|markdown|rtf|json|xml|pptx?)$/.test(
            url,
        )
    ) {
        return 'file';
    }

    if (/\.(png|jpe?g|webp|gif|svg|avif|ico)$/.test(url)) {
        return 'image';
    }

    return fallback;
}

export function fileExtension(labelOrUrl: string): string {
    const clean = labelOrUrl.split('?')[0] ?? '';
    const dot = clean.lastIndexOf('.');

    return dot !== -1 ? clean.slice(dot + 1).toUpperCase().slice(0, 5) : 'FILE';
}

export function formatBytes(bytes?: number | null): string {
    if (!bytes || bytes <= 0) {
        return '';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(0)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function resolveFileTypeMeta(
    labelOrUrl: string,
    overrides?: Record<string, Partial<FileTypeMeta>>,
): FileTypeMeta {
    const ext = fileExtension(labelOrUrl);

    let base: FileTypeMeta;

    if (ext === 'PDF') {
        base = {
            label: 'PDF',
            color: '#dc2626',
            bg: 'rgba(220, 38, 38, 0.1)',
            kind: 'pdf',
        };
    } else if (['XLS', 'XLSX', 'CSV'].includes(ext)) {
        base = {
            label: ext,
            color: '#16a34a',
            bg: 'rgba(22, 163, 74, 0.1)',
            kind: 'sheet',
        };
    } else if (['DOC', 'DOCX', 'TXT', 'RTF', 'MD', 'MARKD'].includes(ext)) {
        base = {
            label: ext === 'MARKD' ? 'MD' : ext,
            color: '#2563eb',
            bg: 'rgba(37, 99, 235, 0.1)',
            kind: 'doc',
        };
    } else if (['ZIP', 'RAR', '7Z', 'TAR', 'GZ'].includes(ext)) {
        base = {
            label: ext,
            color: '#d97706',
            bg: 'rgba(217, 119, 6, 0.1)',
            kind: 'archive',
        };
    } else {
        base = {
            label: ext,
            color: '#475569',
            bg: 'rgba(100, 116, 139, 0.1)',
            kind: 'file',
        };
    }

    const custom = overrides?.[ext] ?? overrides?.[base.label];

    return custom ? { ...base, ...custom } : base;
}
