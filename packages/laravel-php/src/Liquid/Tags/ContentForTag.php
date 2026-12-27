<?php

namespace PagekitStudio\Liquid\Tags;

use Closure;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Nodes\VariableLookup;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Parse\TokenType;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Liquid\Drops\SectionDrop;

/**
 * Shopify-idiomatic `{% content_for ... %}` tag for dynamic and static theme blocks.
 *
 * Supported forms:
 * - `{% content_for 'blocks' %}` — renders all non-static child blocks in the active section or container block.
 * - `{% content_for 'block', type: 'heading', id: 'hero_title' %}` — renders a developer-placed static block
 *   whose settings remain editable in the studio while its position is fixed in markup.
 *   Additional named attributes (e.g. `item: current_item`) are forwarded as parent-shared dynamic source context.
 */
class ContentForTag extends Tag
{
    protected string $target = '';

    /** @var array<string, mixed> */
    protected array $attributes = [];

    public static function tagName(): string
    {
        return 'content_for';
    }

    public function parse(TagParseContext $context): static
    {
        $this->attributes = [];
        $target = $context->params->expression();

        if (! is_string($target) || ! in_array(trim($target), ['blocks', 'block'], true)) {
            throw new SyntaxException("The 'content_for' tag target must be 'blocks' or 'block'.");
        }

        $this->target = trim($target);

        while (! $context->params->isEnd()) {
            $context->params->consumeOrFalse(TokenType::Comma);

            if ($context->params->isEnd()) {
                break;
            }

            $attrName = $context->params->expression();

            if (! (is_string($attrName) || $attrName instanceof VariableLookup)) {
                throw new SyntaxException("Invalid attribute name in 'content_for' tag.");
            }

            $context->params->consume(TokenType::Colon);
            $this->attributes[(string) $attrName] = $context->params->expression();
        }

        $context->params->assertEnd();

        return $this;
    }

    public function render(RenderContext $context): string
    {
        if ($this->target === 'blocks') {
            return $this->renderDynamicBlocks($context);
        }

        return $this->renderStaticBlock($context);
    }

    private function renderDynamicBlocks(RenderContext $context): string
    {
        $renderer = $context->getRegister('render_block');

        if (! is_callable($renderer)) {
            return '';
        }

        $section = $context->get('section');

        if (! $section instanceof SectionDrop) {
            return '';
        }

        $currentBlock = $context->get('block');
        $children = $currentBlock instanceof BlockDrop ? $currentBlock->blocks : $section->blocks;
        $output = '';

        foreach ($children as $block) {
            if (! $block instanceof BlockDrop || $block->disabled || $block->static) {
                continue;
            }

            $rendered = $renderer($block, $section);

            if (is_string($rendered)) {
                $output .= $rendered;
            }
        }

        return $output;
    }

    private function renderStaticBlock(RenderContext $context): string
    {
        $renderer = $context->getRegister('render_static_block');

        if (! $renderer instanceof Closure) {
            return '';
        }

        $typeExpr = $this->attributes['type'] ?? null;
        $idExpr = $this->attributes['id'] ?? null;

        $type = $typeExpr !== null ? $context->evaluate($typeExpr) : null;
        $id = $idExpr !== null ? $context->evaluate($idExpr) : null;

        if (! is_string($type) || trim($type) === '' || ! is_string($id) || trim($id) === '') {
            return '';
        }

        $extraContext = [];

        foreach ($this->attributes as $key => $expr) {
            if ($key === 'type' || $key === 'id') {
                continue;
            }

            $extraContext[$key] = $context->evaluate($expr);
        }

        $result = $renderer(trim($type), trim($id), $extraContext, $context);

        return is_string($result) ? $result : '';
    }
}
