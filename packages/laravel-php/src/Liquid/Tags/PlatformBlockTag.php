<?php

namespace PagekitStudio\Laravel\Liquid\Tags;

use Closure;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

class PlatformBlockTag extends Tag
{
    protected string $blockType = '';

    public static function tagName(): string
    {
        return 'platform_block';
    }

    public function parse(TagParseContext $context): static
    {
        $type = $context->params->expression();

        if (! is_string($type) || trim($type) === '') {
            throw new SyntaxException("The 'platform_block' tag requires a quoted block type string.");
        }

        $this->blockType = trim($type);

        return $this;
    }

    public function render(RenderContext $context): string
    {
        $renderer = $context->getRegister('render_platform_block');

        if (! $renderer instanceof Closure) {
            return '';
        }

        $result = $renderer($this->blockType, $context);

        return is_string($result) ? $result : '';
    }
}
