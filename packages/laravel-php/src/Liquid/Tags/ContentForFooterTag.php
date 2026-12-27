<?php

namespace PagekitStudio\Liquid\Tags;

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

class ContentForFooterTag extends Tag
{
    public static function tagName(): string
    {
        return 'content_for_footer';
    }

    public function parse(TagParseContext $context): static
    {
        return $this;
    }

    public function render(RenderContext $context): string
    {
        $html = $context->getRegister('content_for_footer');

        return is_string($html) ? $html : '';
    }
}
