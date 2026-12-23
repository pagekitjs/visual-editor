<?php

namespace PagekitStudio\Laravel\Settings;

use PagekitStudio\Laravel\Documents\RichTextSanitizer;
use PagekitStudio\Laravel\Documents\UrlSettingValidator;

final readonly class SettingContext
{
    /**
     * @param  array<string, string>  $palette
     * @param  list<string>  $allowedFontKeys
     */
    public function __construct(
        public RichTextSanitizer $richTextSanitizer,
        public UrlSettingValidator $urlValidator,
        public array $palette = [],
        public array $allowedFontKeys = [],
    ) {}
}
