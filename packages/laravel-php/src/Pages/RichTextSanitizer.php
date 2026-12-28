<?php

namespace PagekitStudio\Pages;

use DOMDocument;
use DOMElement;
use DOMNode;

class RichTextSanitizer
{
    /**
     * Allowlisted HTML tags for rich text settings.
     *
     * @var array<int, string>
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's',
        'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'code',
    ];

    /**
     * Tags whose entire inner text/content should be stripped rather than unwrapped.
     *
     * @var array<int, string>
     */
    private const DROP_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'noscript',
    ];

    public function __construct(
        private readonly UrlSettingValidator $urlValidator,
    ) {}

    /**
     * Detect whether a string contains disallowed tags, event handlers, or unsafe URLs.
     */
    public function containsDisallowedMarkup(string $html): bool
    {
        if (trim($html) === '') {
            return false;
        }

        if (preg_match('/<\s*(script|style|iframe|object|embed|svg|form|input|textarea|button|meta|link|base)\b/i', $html) === 1) {
            return true;
        }

        if (preg_match('/\bon[a-z]+\s*=/i', $html) === 1) {
            return true;
        }

        if (preg_match('/\b(javascript|vbscript|data)\s*:/i', $html) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Sanitize rich text HTML to the safe allowlisted subset.
     */
    public function sanitize(string $html): string
    {
        $trimmed = trim($html);

        if ($trimmed === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        $wrapped = '<?xml encoding="UTF-8"><div id="__yp_root">'.$trimmed.'</div>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        $root = $dom->getElementById('__yp_root');

        if ($root === null) {
            return htmlspecialchars(strip_tags($trimmed), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $this->sanitizeChildren($root);

        $output = '';

        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            $this->sanitizeChildren($child);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }

                $parent->removeChild($child);

                continue;
            }

            $this->sanitizeAttributes($child, $tag);
        }
    }

    private function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $attrNames = [];

        if ($element->hasAttributes()) {
            foreach ($element->attributes as $attr) {
                $attrNames[] = $attr->name;
            }
        }

        foreach ($attrNames as $name) {
            $lower = strtolower($name);

            if ($tag === 'a' && $lower === 'href') {
                $href = $element->getAttribute($name);

                if (! $this->urlValidator->isValid($href)) {
                    $element->removeAttribute($name);
                }

                continue;
            }

            if ($tag === 'a' && $lower === 'target') {
                $target = $element->getAttribute($name);

                if (! in_array($target, ['_blank', '_self'], true)) {
                    $element->removeAttribute($name);
                } elseif ($target === '_blank') {
                    $element->setAttribute('rel', 'noopener noreferrer');
                }

                continue;
            }

            if ($tag === 'a' && $lower === 'rel') {
                continue;
            }

            $element->removeAttribute($name);
        }
    }
}
