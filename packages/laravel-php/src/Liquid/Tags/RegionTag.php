<?php

namespace PagekitStudio\Liquid\Tags;

use Closure;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

/**
 * Renders a shared multi-section theme region (`{% region 'header' %}`).
 *
 * Regions are defined in `regions/<id>.json` and can be overridden per tenant
 * with multiple user-managed sections (e.g., announcement bar + header).
 */
class RegionTag extends Tag
{
    protected string $regionId = '';

    public static function tagName(): string
    {
        return 'region';
    }

    public function parse(TagParseContext $context): static
    {
        $id = $context->params->expression();

        if (! is_string($id) || trim($id) === '') {
            throw new SyntaxException("The 'region' tag requires a quoted region ID string.");
        }

        $this->regionId = trim($id);

        return $this;
    }

    public function render(RenderContext $context): string
    {
        $renderer = $context->getRegister('render_region');

        if (! $renderer instanceof Closure) {
            return '';
        }

        $result = $renderer($this->regionId);

        return is_string($result) ? $result : '';
    }
}
