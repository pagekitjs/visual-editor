<?php

namespace PagekitStudio\Liquid\Tags;

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

class ContentForHeaderTag extends Tag
{
    public static function tagName(): string
    {
        return 'content_for_header';
    }

    public function parse(TagParseContext $context): static
    {
        return $this;
    }

    public function render(RenderContext $context): string
    {
        $html = $context->getRegister('content_for_header');

        return is_string($html) ? $html : '';
    }
}
