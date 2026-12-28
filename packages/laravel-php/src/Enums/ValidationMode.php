<?php

namespace PagekitStudio\Enums;

/**
 * Controls how `PageService` handles validation and sanitization during page mutations.
 *
 * - `Sanitize`: Auto-repairs minor structural drift (missing `settings`, `order` mismatch) and
 *   sanitizes unsafe HTML/URLs/CSS in-place instead of rejecting saves with HTTP 422, returning
 *   non-blocking `warnings`. Recommended default for interactive visual editor saves.
 * - `Draft`: Structural integrity and security invariants block saves (422); authoring rules
 *   (e.g. cleared required fields, soft block limits, extra keys) are returned as warnings.
 * - `Strict`: Structural, security, AND full theme schema compliance are enforced as errors (422).
 * - `Off`: Skips page validation/sanitization during `PageService` saves (Liquid still sandboxes
 *   and escapes output at render time).
 */
enum ValidationMode: string
{
    case Sanitize = 'sanitize';
    case Draft = 'draft';
    case Strict = 'strict';
    case Off = 'off';

    public static function fromConfig(mixed $value, self $default = self::Sanitize): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if ($value === false) {
            return self::Off;
        }

        if (is_string($value)) {
            $parsed = self::tryFrom(strtolower(trim($value)));

            if ($parsed !== null) {
                return $parsed;
            }
        }

        return $default;
    }
}
