<?php

namespace PagekitStudio\Laravel\Liquid\Tags;

use Closure;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

class PlatformSlotTag extends Tag
{
    protected string $slotName = '';

    public static function tagName(): string
    {
        return 'platform_slot';
    }

    public function parse(TagParseContext $context): static
    {
        $name = $context->params->expression();

        if (! is_string($name) || trim($name) === '') {
            throw new SyntaxException("The 'platform_slot' tag requires a quoted slot name string.");
        }

        $this->slotName = trim($name);

        return $this;
    }

    public function render(RenderContext $context): string
    {
        $renderer = $context->getRegister('render_platform_slot');

        if (! $renderer instanceof Closure) {
            return '';
        }

        $result = $renderer($this->slotName, $context);

        return is_string($result) ? $result : '';
    }
}
