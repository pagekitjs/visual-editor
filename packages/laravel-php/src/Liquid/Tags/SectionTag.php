<?php

namespace PagekitStudio\Laravel\Liquid\Tags;

use Closure;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

class SectionTag extends Tag
{
    protected string $sectionName = '';

    public static function tagName(): string
    {
        return 'section';
    }

    public function parse(TagParseContext $context): static
    {
        $name = $context->params->expression();

        if (! is_string($name) || trim($name) === '') {
            throw new SyntaxException("The 'section' tag requires a quoted section name string.");
        }

        $this->sectionName = trim($name);

        return $this;
    }

    public function render(RenderContext $context): string
    {
        $renderer = $context->getRegister('render_static_section');

        if (! $renderer instanceof Closure) {
            return '';
        }

        $result = $renderer($this->sectionName);

        return is_string($result) ? $result : '';
    }
}
