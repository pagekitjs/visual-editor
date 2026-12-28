<?php

namespace PagekitStudio\Pages;

class UrlSettingValidator
{
    /**
     * Allowed URL schemes for links and media settings.
     *
     * @var array<int, string>
     */
    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Determine whether a URL string is safe for page settings.
     * Allows relative paths (/..., ./..., about, ?query), anchors (#...), and allowlisted schemes.
     * Blocks control chars, protocol-relative URLs (//...), and dangerous schemes (javascript:, data:, vbscript:, file:).
     */
    public function isValid(string $url): bool
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            return true;
        }

        // Reject control characters or null bytes that can obfuscate schemes
        if (preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return false;
        }

        // Reject protocol-relative URLs (//evil.example)
        if (str_starts_with($trimmed, '//')) {
            return false;
        }

        // Allow same-origin anchors, queries, and root-relative paths
        if (str_starts_with($trimmed, '#') || str_starts_with($trimmed, '?') || str_starts_with($trimmed, '/')) {
            return true;
        }

        // Check for an explicit scheme (any RFC 3986 scheme or colon before first /, ?, or #)
        $beforeDelimiter = strcspn($trimmed, '/?#');
        $prefix = substr($trimmed, 0, $beforeDelimiter);

        if (str_contains($prefix, ':')) {
            $scheme = strtolower(strstr($prefix, ':', true) ?: '');

            return $scheme !== '' && in_array($scheme, self::ALLOWED_SCHEMES, true);
        }

        // Clean relative path without a scheme (e.g. "about", "images/hero.webp", "./contact")
        return true;
    }
}
