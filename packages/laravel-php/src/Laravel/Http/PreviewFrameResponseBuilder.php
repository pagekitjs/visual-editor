<?php

namespace PagekitStudio\Laravel\Http;

use Illuminate\Http\Response;
use PagekitStudio\Support\StudioOptions;

class PreviewFrameResponseBuilder
{
    public function __construct(
        private readonly StudioOptions $options = new StudioOptions,
    ) {}

    /**
     * Generate a cryptographically secure CSP nonce for a preview frame response.
     */
    public function generateNonce(): string
    {
        return base64_encode(random_bytes(16));
    }

    /**
     * Inject the self-hosted `@pagekitjs/visual-studio` preview runtime script (with CSP nonce
     * and configured prefix attributes) and wrap the HTML in a hardened HTTP Response.
     *
     * @param  array{
     *     scriptPath?: string,
     *     hashPrefix?: string,
     *     eventPrefix?: string,
     *     frameAncestors?: string,
     *     extraScriptSrc?: string,
     *     extraStyleSrc?: string,
     * }  $overrides
     */
    public function build(string $renderedHtml, string $nonce, array $overrides = []): Response
    {
        $scriptPath = $overrides['scriptPath'] ?? $this->options->previewScriptPath;
        $hashPrefix = $overrides['hashPrefix'] ?? $this->options->hashPrefix;
        $eventPrefix = $overrides['eventPrefix'] ?? $this->options->eventPrefix;
        $frameAncestors = $overrides['frameAncestors'] ?? $this->options->cspFrameAncestors;
        $extraScriptSrc = trim($overrides['extraScriptSrc'] ?? $this->options->cspExtraScriptSrc);
        $extraStyleSrc = trim($overrides['extraStyleSrc'] ?? $this->options->cspExtraStyleSrc);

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
