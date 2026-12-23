import type {
    ApplyOpsResponse,
    BlockManifest,
    StudioBridge,
    StudioDocument,
    StudioPatchOp,
    DocumentListItem,
    MediaKind,
    PreviewEffects,
    RemoteDocumentState,
    RenderSectionsOptions,
    RenderSectionsPayload,
    UploadedMedia,
} from '../types';

export interface HttpBridgeEndpoints {
    previewFrame?: (documentId: string) => string;
    renderSections?: (documentId: string) => string;
    manifest?: (documentId: string) => string;
    applyOps?: (documentId: string) => string;
    state?: (documentId: string) => string;
    publish?: (documentId: string) => string;
    themeSettings?: string | null;
    listMedia?: string | null;
    uploadMedia?: string | null;
    updateMedia?: ((mediaId: string) => string) | null;
    deleteMedia?: ((mediaId: string) => string) | null;
    createDocument?: string | null;
}

export interface CreateHttpBridgeOptions {
    /** Base URL prefix for standard Laravel studio routes (e.g. '/studio' or '/my-workspace/documents'). */
    baseUrl?: string;
    /** Override individual endpoint URLs when integrating with existing Laravel routes. */
    endpoints?: HttpBridgeEndpoints;
    /** Custom CSRF token resolver. Defaults to reading `<meta name="csrf-token">`. */
    getCsrfToken?: () => string;
    /** Extra headers merged into every request. */
    getHeaders?: () => Record<string, string>;
    /** Custom fetch implementation (useful for tests or custom interceptors). */
    fetchImpl?: typeof fetch;
}

function defaultCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

/**
 * Ready-to-use `StudioBridge` HTTP client tailored for Laravel backends
 * powered by `pagekitjs/studio-laravel`.
 */
export function createHttpBridge(
    options: CreateHttpBridgeOptions = {},
): StudioBridge {
    const base = (options.baseUrl ?? '/studio').replace(/\/+$/, '');
    const endpoints = options.endpoints ?? {};
    const resolveCsrf = options.getCsrfToken ?? defaultCsrfToken;
    const fetchFn = options.fetchImpl ?? globalThis.fetch.bind(globalThis);

    const previewFrameUrl =
        endpoints.previewFrame ??
        ((id: string) => `${base}/${id}/preview-frame`);
    const renderSectionsUrl =
        endpoints.renderSections ??
        ((id: string) => `${base}/${id}/render-sections`);
    const manifestUrl =
        endpoints.manifest ?? ((id: string) => `${base}/${id}/manifest`);
    const applyOpsUrl =
        endpoints.applyOps ?? ((id: string) => `${base}/${id}/ops`);
    const stateUrl = endpoints.state ?? ((id: string) => `${base}/${id}/state`);
    const publishUrl =
        endpoints.publish ?? ((id: string) => `${base}/${id}/publish`);
    const themeSettingsUrl =
        endpoints.themeSettings !== undefined
            ? endpoints.themeSettings
            : `${base}/theme-settings`;
    const uploadMediaUrl =
        endpoints.uploadMedia !== undefined ? endpoints.uploadMedia : null;
    const updateMediaUrl =
        endpoints.updateMedia !== undefined ? endpoints.updateMedia : null;
    const listMediaUrl =
        endpoints.listMedia !== undefined ? endpoints.listMedia : null;
    const deleteMediaUrl =
        endpoints.deleteMedia !== undefined ? endpoints.deleteMedia : null;
    const createDocumentUrl =
        endpoints.createDocument !== undefined
            ? endpoints.createDocument
            : null;

    function jsonHeaders(): Record<string, string> {
        return {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': resolveCsrf(),
            ...options.getHeaders?.(),
        };
    }

    const bridge: StudioBridge = {
        getPreviewFrameUrl(
            documentId: string,
            params?: Record<string, string>,
        ): string {
            const url = previewFrameUrl(documentId);

            if (!params || Object.keys(params).length === 0) {
                return url;
            }

            const qs = new URLSearchParams(params).toString();

            return url.includes('?') ? `${url}&${qs}` : `${url}?${qs}`;
        },

        async renderSections(
            payload: RenderSectionsPayload,
            requestOptions?: RenderSectionsOptions,
        ): Promise<PreviewEffects | null> {
            const res = await fetchFn(renderSectionsUrl(payload.documentId), {
                method: 'POST',
                headers: jsonHeaders(),
                signal: requestOptions?.signal,
                body: JSON.stringify({
                    section_ids: payload.sectionIds,
                    content: payload.content,
                    ...(typeof payload.baseVersion === 'number'
                        ? { base_version: payload.baseVersion }
                        : {}),
                    ...(payload.settings ? { settings: payload.settings } : {}),
                    mode: payload.mode ?? 'editor',
                }),
            });

            if (!res.ok) {
                throw new Error(
                    `Failed to render sections (${res.status} ${res.statusText})`,
                );
            }

            return (await res.json()) as PreviewEffects;
        },

        async getManifest(
            documentId: string,
            requestOptions?: { signal?: AbortSignal },
        ): Promise<BlockManifest | null> {
            const res = await fetchFn(manifestUrl(documentId), {
                headers: {
                    Accept: 'application/json',
                    ...options.getHeaders?.(),
                },
                signal: requestOptions?.signal,
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as { data?: BlockManifest };

            return json.data ?? (json as unknown as BlockManifest);
        },

        async applyOps(
            documentId: string,
            baseVersion: number,
            ops: StudioPatchOp[],
        ): Promise<ApplyOpsResponse> {
            const res = await fetchFn(applyOpsUrl(documentId), {
                method: 'POST',
                headers: jsonHeaders(),
                body: JSON.stringify({ base_version: baseVersion, ops }),
            });

            const data = (await res.json().catch(() => ({}))) as Record<
                string,
                unknown
            >;

            return {
                ok: res.ok,
                status: res.status,
                version_number:
                    typeof data.version_number === 'number'
                        ? data.version_number
                        : undefined,
                content: data.content as StudioDocument | undefined,
                inverse_ops: Array.isArray(data.inverse_ops)
                    ? (data.inverse_ops as StudioPatchOp[])
                    : undefined,
                current_version:
                    typeof data.current_version === 'number'
                        ? data.current_version
                        : null,
                issues: Array.isArray(data.issues)
                    ? (data.issues as ApplyOpsResponse['issues'])
                    : undefined,
            };
        },

        async fetchDocumentState(
            documentId: string,
        ): Promise<RemoteDocumentState | null> {
            const res = await fetchFn(stateUrl(documentId), {
                headers: {
                    Accept: 'application/json',
                    ...options.getHeaders?.(),
                },
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as { data?: RemoteDocumentState };

            return json.data ?? (json as unknown as RemoteDocumentState);
        },

        async publishDocument(
            documentId: string,
        ): Promise<{ ok: boolean; status?: string }> {
            const res = await fetchFn(publishUrl(documentId), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrf(),
                    ...options.getHeaders?.(),
                },
            });

            if (!res.ok) {
                return { ok: false };
            }

            const data = (await res.json().catch(() => ({}))) as {
                status?: string;
            };

            return { ok: true, status: data.status };
        },
    };

    if (themeSettingsUrl) {
        bridge.updateThemeSettings = async (
            settings: Record<string, unknown>,
        ): Promise<boolean> => {
            const res = await fetchFn(themeSettingsUrl, {
                method: 'PATCH',
                headers: jsonHeaders(),
                body: JSON.stringify({ settings }),
            });

            return res.ok;
        };
    }

    if (listMediaUrl) {
        bridge.listMedia = async (params?: {
            kind?: MediaKind;
            query?: string;
        }): Promise<UploadedMedia[]> => {
            const search = new URLSearchParams();

            if (params?.kind) {
                search.set('kind', params.kind);
            }

            if (params?.query) {
                search.set('q', params.query);
            }

            const qs = search.toString();
            const url = qs ? `${listMediaUrl}?${qs}` : listMediaUrl;

            const res = await fetchFn(url, {
                headers: {
                    Accept: 'application/json',
                    ...options.getHeaders?.(),
                },
            });

            if (!res.ok) {
                return [];
            }

            const json = (await res.json()) as { data?: UploadedMedia[] };

            return Array.isArray(json.data) ? json.data : [];
        };
    }

    if (uploadMediaUrl) {
        bridge.uploadMedia = async (
            file: File,
            kind: MediaKind,
            meta?: {
                title?: string;
                alt_text?: string | null;
                onProgress?: (percent: number) => void;
            },
        ): Promise<UploadedMedia | null> => {
            const formData = new FormData();
            formData.append('file', file);
            formData.append('kind', kind);

            if (meta?.title !== undefined) {
                formData.append('title', meta.title);
            }

            if (meta?.alt_text !== undefined && meta.alt_text !== null) {
                formData.append('alt_text', meta.alt_text);
            }

            if (meta?.onProgress && typeof XMLHttpRequest !== 'undefined') {
                const onProgress = meta.onProgress;

                return new Promise((resolve, reject) => {
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', uploadMediaUrl, true);
                    xhr.setRequestHeader('Accept', 'application/json');

                    const csrf = resolveCsrf();

                    if (csrf) {
                        xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
                    }

                    const extraHeaders = options.getHeaders?.() ?? {};

                    for (const [key, value] of Object.entries(extraHeaders)) {
                        xhr.setRequestHeader(key, value);
                    }

                    xhr.upload.onprogress = (event) => {
                        if (event.lengthComputable && event.total > 0) {
                            const pct = Math.min(
                                100,
                                Math.max(
                                    0,
                                    Math.round(
                                        (event.loaded / event.total) * 100,
                                    ),
                                ),
                            );
                            onProgress(pct);
                        }
                    };

                    xhr.onload = () => {
                        if (xhr.status >= 200 && xhr.status < 300) {
                            onProgress(100);

                            try {
                                const json = JSON.parse(xhr.responseText) as {
                                    data?: UploadedMedia;
                                };
                                resolve(
                                    json.data ??
                                        (json as unknown as UploadedMedia),
                                );
                            } catch {
                                resolve(null);
                            }
                        } else {
                            resolve(null);
                        }
                    };

                    xhr.onerror = () => {
                        reject(new Error('Network error during upload'));
                    };

                    xhr.onabort = () => {
                        resolve(null);
                    };

                    xhr.send(formData);
                });
            }

            const res = await fetchFn(uploadMediaUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrf(),
                    ...options.getHeaders?.(),
                },
                body: formData,
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as { data?: UploadedMedia };

            return json.data ?? (json as unknown as UploadedMedia);
        };
    }

    if (updateMediaUrl) {
        bridge.updateMedia = async (
            mediaId: string,
            payload: { title?: string; alt_text?: string | null },
        ): Promise<UploadedMedia | null> => {
            const res = await fetchFn(updateMediaUrl(mediaId), {
                method: 'PATCH',
                headers: jsonHeaders(),
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as { data?: UploadedMedia };

            return json.data ?? (json as unknown as UploadedMedia);
        };
    }

    if (deleteMediaUrl) {
        bridge.deleteMedia = async (mediaId: string): Promise<boolean> => {
            const res = await fetchFn(deleteMediaUrl(mediaId), {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrf(),
                    ...options.getHeaders?.(),
                },
            });

            return res.ok;
        };
    }

    if (createDocumentUrl) {
        bridge.createDocument = async (payload: {
            kind?: string;
            name?: string;
        }): Promise<DocumentListItem | null> => {
            const res = await fetchFn(createDocumentUrl, {
                method: 'POST',
                headers: jsonHeaders(),
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as { data?: DocumentListItem };

            return json.data ?? (json as unknown as DocumentListItem);
        };
    }

    return bridge;
}
