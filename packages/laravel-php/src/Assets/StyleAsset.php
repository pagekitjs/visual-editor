<?php

namespace PagekitStudio\Assets;

/**
 * Immutable stylesheet asset descriptor collected for a render pass.
 */
final readonly class StyleAsset
{
    /**
     * @param  'link'|'inline'  $delivery
     */
    public function __construct(
        public string $id,
        public ?string $src = null,
        public ?string $inline = null,
        public string $delivery = 'link',
        public ?string $media = null,
        public int $priority = 100,
    ) {}

    public static function link(
        string $id,
        string $src,
        ?string $media = null,
        int $priority = 100,
    ): self {
        return new self(
            id: $id,
            src: $src,
            inline: null,
            delivery: 'link',
            media: $media,
            priority: $priority,
        );
    }

    public static function inline(
        string $id,
        string $css,
        ?string $media = null,
        int $priority = 100,
    ): self {
        return new self(
            id: $id,
            src: null,
            inline: $css,
            delivery: 'inline',
            media: $media,
            priority: $priority,
        );
    }
}
