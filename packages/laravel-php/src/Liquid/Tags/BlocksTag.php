<?php

namespace PagekitStudio\Liquid\Tags;

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Liquid\Drops\SectionDrop;

class BlocksTag extends Tag
{
    public static function tagName(): string
    {
        return 'blocks';
    }

    public function parse(TagParseContext $context): static
    {
        return $this;
    }

    public function render(RenderContext $context): string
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
}
