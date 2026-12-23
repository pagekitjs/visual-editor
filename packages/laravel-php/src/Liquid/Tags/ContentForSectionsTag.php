<?php

namespace PagekitStudio\Laravel\Liquid\Tags;

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

class ContentForSectionsTag extends Tag
{
    public static function tagName(): string
    {
        return 'content_for_sections';
    }

    public function parse(TagParseContext $context): static
    {
        return $this;
    }

    public function render(RenderContext $context): string
    {
        $html = $context->getRegister('rendered_sections_html');

        return is_string($html) ? $html : '';
    }
}
