import type {
    ApplyOpsResponse,
    BlockManifest,
    DynamicSourceCategory,
    DynamicSourceItem,
    LinkCategory,
    LinkItem,
    MediaKind,
    PageListItem,
    PreviewEffects,
    RemotePageState,
    RenderSectionsOptions,
    RenderSectionsPayload,
    StudioBridge,
    StudioPage,
    StudioPatchOp,
    UploadedMedia,
} from '../types';

export interface HttpBridgeEndpoints {
    previewFrame?: (pageId: string) => string;
    renderSections?: (pageId: string) => string;
    manifest?: (pageId: string) => string;
    applyOps?: (pageId: string) => string;
    state?: (pageId: string) => string;
    publish?: (pageId: string) => string;
    themeSettings?: string | null;
    listMedia?: string | null;
    uploadMedia?: string | null;
    updateMedia?: ((mediaId: string) => string) | null;
    deleteMedia?: ((mediaId: string) => string) | null;
    createPage?: string | null;
    links?: string | null;
    dynamicSources?: string | null;
}

export interface CreateHttpBridgeOptions {
    /** Base URL prefix for standard Laravel studio routes (e.g. '/studio' or '/my-workspace/pages'). */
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

function appendQueryParams(
    endpoint: string,
    params: Record<string, string | undefined>,
): string {
    const hashIndex = endpoint.indexOf('#');
    const hash = hashIndex >= 0 ? endpoint.slice(hashIndex) : '';
    const withoutHash = hashIndex >= 0 ? endpoint.slice(0, hashIndex) : endpoint;
    const queryIndex = withoutHash.indexOf('?');
    const basePath =
        queryIndex >= 0 ? withoutHash.slice(0, queryIndex) : withoutHash;
    const search = new URLSearchParams(
        queryIndex >= 0 ? withoutHash.slice(queryIndex + 1) : '',
    );

    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== '') {
            search.set(key, value);
        }
    }

    const qs = search.toString();

    return `${basePath}${qs ? `?${qs}` : ''}${hash}`;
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
    const createPageUrl =
        endpoints.createPage !== undefined
            ? endpoints.createPage
            : null;
    const linksUrl =
        endpoints.links !== undefined ? endpoints.links : `${base}/links`;
    const dynamicSourcesUrl =
        endpoints.dynamicSources !== undefined
            ? endpoints.dynamicSources
            : `${base}/dynamic-sources`;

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
            pageId: string,
            params?: Record<string, string>,
        ): string {
            const url = previewFrameUrl(pageId);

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
            const res = await fetchFn(renderSectionsUrl(payload.pageId), {
                method: 'POST',
                headers: jsonHeaders(),
                signal: requestOptions?.signal,
                body: JSON.stringify({
                    section_ids: payload.sectionIds,
                    ...(payload.content ? { content: payload.content } : {}),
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
            pageId: string,
            requestOptions?: { signal?: AbortSignal },
        ): Promise<BlockManifest | null> {
            const res = await fetchFn(manifestUrl(pageId), {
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
            pageId: string,
            baseVersion: number,
            ops: StudioPatchOp[],
        ): Promise<ApplyOpsResponse> {
            const res = await fetchFn(applyOpsUrl(pageId), {
                method: 'POST',
                headers: jsonHeaders(),
                body: JSON.stringify({ base_version: baseVersion, ops }),
            });

            const data = (await res.json().catch(() => ({}))) as Record<
                string,
                unknown
            >;

            let issues: ApplyOpsResponse['issues'] = Array.isArray(data.issues)
                ? (data.issues as ApplyOpsResponse['issues'])
                : undefined;

            // Preserve Laravel's standard 422 `{ message, errors }` bag when `issues` is absent
            if (
                !res.ok &&
                (!issues || issues.length === 0) &&
                data.errors &&
                typeof data.errors === 'object' &&
                !Array.isArray(data.errors)
            ) {
                const parsed: NonNullable<ApplyOpsResponse['issues']> = [];

                for (const [field, messages] of Object.entries(
                    data.errors as Record<string, unknown>,
                )) {
                    const list = Array.isArray(messages)
                        ? messages
                        : [messages];

                    for (const msg of list) {
                        if (typeof msg === 'string' && msg.length > 0) {
                            parsed.push({
                                path: `/${field}`,
                                rule: 'request_validation',
                                message: msg,
                            });
                        }
                    }
                }

                if (parsed.length > 0) {
                    issues = parsed;
                }
            }

            if (
                !res.ok &&
                (!issues || issues.length === 0) &&
                typeof data.message === 'string' &&
                data.message.length > 0
            ) {
                issues = [
                    {
                        path: '/',
                        rule: 'validation',
                        message: data.message,
                    },
                ];
            }

            return {
                ok: res.ok,
                status: res.status,
                version_number:
                    typeof data.version_number === 'number'
                        ? data.version_number
                        : typeof data.version === 'number'
                          ? data.version
                          : undefined,
                content: data.content as StudioPage | undefined,
                inverse_ops: Array.isArray(data.inverse_ops)
                    ? (data.inverse_ops as StudioPatchOp[])
                    : undefined,
                current_version:
                    typeof data.current_version === 'number'
                        ? data.current_version
                        : null,
                issues,
                warnings: Array.isArray(data.warnings)
                    ? (data.warnings as ApplyOpsResponse['warnings'])
                    : undefined,
            };
        },

        async fetchPageState(
            pageId: string,
        ): Promise<RemotePageState | null> {
            const res = await fetchFn(stateUrl(pageId), {
                headers: {
                    Accept: 'application/json',
                    ...options.getHeaders?.(),
                },
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as {
                data?: Record<string, unknown>;
            };
            const raw = (json.data ?? json) as Record<string, unknown>;
            const resolvedVersion =
                typeof raw.version_number === 'number'
                    ? raw.version_number
                    : typeof raw.draft_version === 'number'
                      ? raw.draft_version
                      : typeof raw.version === 'number'
                        ? raw.version
                        : 1;

            return {
                id: String(raw.id ?? pageId),
                name: String(raw.name ?? raw.title ?? ''),
                status: String(raw.status ?? 'draft'),
                version_number: resolvedVersion,
                content: raw.content as StudioPage,
            };
        },

        async publishPage(
            pageId: string,
        ): Promise<{ ok: boolean; status?: string }> {
            const res = await fetchFn(publishUrl(pageId), {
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

    if (createPageUrl) {
        bridge.createPage = async (payload: {
            name?: string;
        }): Promise<PageListItem | null> => {
            const res = await fetchFn(createPageUrl, {
                method: 'POST',
                headers: jsonHeaders(),
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                return null;
            }

            const json = (await res.json()) as { data?: PageListItem };

            return json.data ?? (json as unknown as PageListItem);
        };
    }

    if (linksUrl) {
        bridge.listLinks = async (params?: {
            category?: string;
            query?: string;
            pageId?: string;
            signal?: AbortSignal;
        }) => {
            const url = appendQueryParams(linksUrl, {
                category: params?.category,
                q: params?.query,
                page_id: params?.pageId,
            });

            try {
                const res = await fetchFn(url, {
                    headers: {
                        Accept: 'application/json',
                        ...options.getHeaders?.(),
                    },
                    signal: params?.signal,
                });

                if (!res.ok) {
                    return null;
                }

                const json = (await res.json()) as {
                    categories?: LinkCategory[];
                    items?: LinkItem[];
                    data?: LinkItem[];
                };

                if (Array.isArray(json)) {
                    return json as LinkItem[];
                }

                if (Array.isArray(json.items)) {
                    return { items: json.items };
                }

                if (Array.isArray(json.categories)) {
                    return { categories: json.categories };
                }

                if (Array.isArray(json.data)) {
                    return { items: json.data };
                }

                return null;
            } catch (error) {
                if (
                    error instanceof Error &&
                    error.name === 'AbortError'
                ) {
                    throw error;
                }

                return null;
            }
        };
    }

    if (dynamicSourcesUrl) {
        bridge.listDynamicSources = async (params?: {
            category?: string;
            kind?: string;
            query?: string;
            signal?: AbortSignal;
        }) => {
            const url = appendQueryParams(dynamicSourcesUrl, {
                category: params?.category,
                kind: params?.kind,
                q: params?.query,
            });

            try {
                const res = await fetchFn(url, {
                    headers: {
                        Accept: 'application/json',
                        ...options.getHeaders?.(),
                    },
                    signal: params?.signal,
                });

                if (!res.ok) {
                    return null;
                }

                const json = (await res.json()) as {
                    categories?: DynamicSourceCategory[];
                    items?: DynamicSourceItem[];
                    data?: DynamicSourceItem[];
                };

                if (Array.isArray(json)) {
                    return json as DynamicSourceItem[];
                }

                if (Array.isArray(json.items)) {
                    return { items: json.items };
                }

                if (Array.isArray(json.categories)) {
                    return { categories: json.categories };
                }

                if (Array.isArray(json.data)) {
                    return { items: json.data };
                }

                return null;
            } catch (error) {
                if (
                    error instanceof Error &&
                    error.name === 'AbortError'
                ) {
                    throw error;
                }

                return null;
            }
        };
    }

    return bridge;
}
