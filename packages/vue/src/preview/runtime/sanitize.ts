const ALLOWED_TAGS = new Set([
    'a',
    'b',
    'br',
    'code',
    'em',
    'i',
    'li',
    'mark',
    'ol',
    'p',
    's',
    'small',
    'span',
    'strong',
    'sub',
    'sup',
    'u',
    'ul',
]);

const ALLOWED_ATTRS_BY_TAG: Record<string, Set<string>> = {
    a: new Set(['href', 'target', 'rel', 'title', 'class']),
    '*': new Set(['class', 'title', 'aria-label']),
};

const SAFE_URL_PROTOCOLS = /^(https?:|mailto:|tel:|\/|#)/i;

/**
 * Sanitize inline HTML for 0ms `data-live-update-*` `html` / `outerHTML` modes.
 * Strips `<script>`, `<iframe>`, event handler attributes (`on*`), and unsafe URLs
 * (`javascript:`, `data:`, `vbscript:`) while preserving safe inline formatting tags.
 */
export function sanitizeLiveHtml(input: string): string {
    if (!input) {
        return '';
    }

    if (typeof DOMParser === 'undefined') {
        return input
            .replace(/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '')
            .replace(/<iframe\b[^<]*(?:(?!<\/iframe>)<[^<]*)*<\/iframe>/gi, '')
            .replace(/\son[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
            .replace(/\b(?:javascript|vbscript|data):/gi, '');
    }

    const doc = new DOMParser().parseFromString(input, 'text/html');
    sanitizeNode(doc.body);

    return doc.body.innerHTML;
}

function sanitizeNode(root: Node): void {
    const children = Array.from(root.childNodes);

    for (const child of children) {
        if (child.nodeType === Node.COMMENT_NODE) {
            child.parentNode?.removeChild(child);
            continue;
        }

        if (child.nodeType !== Node.ELEMENT_NODE) {
            continue;
        }

        const el = child as Element;
        const tag = el.tagName.toLowerCase();

        if (!ALLOWED_TAGS.has(tag)) {
            if (
                tag === 'script' ||
                tag === 'style' ||
                tag === 'iframe' ||
                tag === 'object' ||
                tag === 'embed'
            ) {
                el.parentNode?.removeChild(el);
                continue;
            }

            // Unwrap disallowed non-executable wrapper tags, preserving sanitized children
            sanitizeNode(el);
            const frag = el.ownerDocument.createDocumentFragment();
            while (el.firstChild) {
                frag.appendChild(el.firstChild);
            }
            el.parentNode?.replaceChild(frag, el);
            continue;
        }

        const tagAttrs = ALLOWED_ATTRS_BY_TAG[tag];
        const globalAttrs = ALLOWED_ATTRS_BY_TAG['*'];

        for (const attr of Array.from(el.attributes)) {
            const name = attr.name.toLowerCase();

            if (name.startsWith('on')) {
                el.removeAttribute(attr.name);
                continue;
            }

            const allowed =
                (tagAttrs && tagAttrs.has(name)) ||
                (globalAttrs && globalAttrs.has(name));

            if (!allowed) {
                el.removeAttribute(attr.name);
                continue;
            }

            if (name === 'href') {
                const trimmed = attr.value.trim();
                if (trimmed && !SAFE_URL_PROTOCOLS.test(trimmed)) {
                    el.removeAttribute(attr.name);
                }
            }
        }

        if (tag === 'a' && el.getAttribute('target') === '_blank') {
            el.setAttribute('rel', 'noopener noreferrer');
        }

        sanitizeNode(el);
    }
}
