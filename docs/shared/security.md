# Security Invariants

Pagekit Studio enforces strict, non-negotiable security invariants across `@pagekitjs/visual-studio` and every backend runtime (PHP, Go, Rust).

## Preview & Iframe Isolation

- **Strict Preview CSP:** Every `preview-frame` response attaches a fresh cryptographic nonce (`script-src 'nonce-...'`) and `frame-ancestors` header.
- **Origin & Handshake Verification:** Every `postMessage` exchange between the studio shell and preview iframe verifies both origin and session handshake tokens.
- **HTML & CSS Sanitization:** All HTML and CSS injected into the live preview iframe blocks `<script>`, inline event handlers (`onclick`, `onerror`, etc.), `javascript:` / `data:` URLs, and `</style>` breakouts.

## Server-Side Validation & Concurrency

- **Optimistic Concurrency (`base_version`):** Every `POST {documentId}/ops` request validates `base_version` server-side before applying mutations, returning `409 Conflict` on stale writes.
- **Tenant Scoping & Authorization:** All studio bridge and media endpoints enforce strict tenant isolation and host authorization policies.
- **Sandboxed Template Rendering:** Liquid templates execute inside a strict `TemplatePolicy` with an explicit read-only Drop allowlist and resource limits — raw database models are never exposed to templates.
- **CSS Variable Prefix Allowlist:** Theme token generators validate `css_var` names against the configured prefix and reject `;`, `{`, `}`, `<`, `>`, `url(`, and `expression(`.
