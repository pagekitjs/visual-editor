<?php

namespace PagekitStudio\Laravel\Settings;

use PagekitStudio\Laravel\Pages\RichTextSanitizer;
use PagekitStudio\Laravel\Pages\UrlSettingValidator;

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
