<?php

namespace PagekitStudio\Laravel\Services;

use Illuminate\Http\Response;

class PreviewFrameResponseBuilder
{
    /**
     * Generate a cryptographically secure CSP nonce for a preview frame response.
     */
    public function generateNonce(): string
    {
        return base64_encode(random_bytes(16));
    }

    /**
     * Inject the self-hosted `@pagekit-studio/vue` preview runtime script (with CSP nonce
     * and configured prefix attributes) and wrap the HTML in a hardened HTTP Response.
     *
     * @param  array{
     *     scriptPath?: string,
     *     hashPrefix?: string,
     *     eventPrefix?: string,
     *     frameAncestors?: string,
     *     extraScriptSrc?: string,
     *     extraStyleSrc?: string,
     * }  $options
     */
    public function build(string $renderedHtml, string $nonce, array $options = []): Response
    {
        $scriptPath = $options['scriptPath']
            ?? (string) config('pagekit-studio.preview_script_path', 'vendor/pagekit-studio/preview-client.js');
        $hashPrefix = $options['hashPrefix']
            ?? (string) config('pagekit-studio.hash_prefix', 'studio');
        $eventPrefix = $options['eventPrefix']
            ?? (string) config('pagekit-studio.event_prefix', 'studio');
        $frameAncestors = $options['frameAncestors']
            ?? (string) config('pagekit-studio.csp.frame_ancestors', "'self'");
        $extraScriptSrc = trim((string) ($options['extraScriptSrc'] ?? config('pagekit-studio.csp.extra_script_src', '')));
        $extraStyleSrc = trim((string) ($options['extraStyleSrc'] ?? config('pagekit-studio.csp.extra_style_src', '')));

        $previewScriptTag = sprintf(
            '<script nonce="%s" src="%s" data-hash-prefix="%s" data-event-prefix="%s"></script>',
            e($nonce),
            e(asset($scriptPath)),
            e($hashPrefix),
            e($eventPrefix),
        );

        $html = str_contains($renderedHtml, '</body>')
            ? str_replace('</body>', "{$previewScriptTag}\n</body>", $renderedHtml)
            : $renderedHtml."\n{$previewScriptTag}";

        $scriptSrc = trim("'nonce-{$nonce}' 'self' {$extraScriptSrc}");
        $styleSrc = trim("'self' 'unsafe-inline' https: {$extraStyleSrc}");

        $csp = implode(' ', [
            "default-src 'self' https: data:;",
            "script-src {$scriptSrc};",
            "style-src {$styleSrc};",
            "img-src 'self' https: data: blob:;",
            "font-src 'self' https: data:;",
            "frame-ancestors {$frameAncestors};",
        ]);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => $csp,
        ]);
    }
}
