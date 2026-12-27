<?php

namespace PagekitStudio\Enums;

/**
 * Controls whether schema/authoring rules block persistence or emit non-blocking warnings.
 *
 * - `Draft`: Structural integrity and security invariants block saves (422); authoring rules
 *   (e.g. cleared required fields, soft block limits, extra keys) are returned as warnings.
 * - `Strict`: Structural, security, AND full theme schema compliance are enforced as errors.
 */
enum ValidationMode: string
{
    case Draft = 'draft';
    case Strict = 'strict';
}
