<?php

namespace PagekitStudio\Settings;

use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;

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
