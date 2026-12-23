<?php

namespace PagekitStudio\Laravel\Documents;

class UrlSettingValidator
{
    /**
     * Allowed URL schemes for links and media settings.
     *
     * @var array<int, string>
     */
    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Determine whether a URL string is safe for document settings.
     * Allows relative paths (/...), anchors (#...), and allowlisted schemes.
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

        // Allow same-origin relative paths and hash anchors (but not protocol-relative //)
        if (str_starts_with($trimmed, '#')) {
            return true;
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return true;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);

        if (! is_string($scheme) || $scheme === '') {
            return false;
        }

        return in_array(strtolower($scheme), self::ALLOWED_SCHEMES, true);
    }
}
