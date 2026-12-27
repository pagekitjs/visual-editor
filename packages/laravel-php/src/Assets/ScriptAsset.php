<?php

namespace PagekitStudio\Assets;

/**
 * Immutable script asset descriptor collected for a render pass.
 */
final readonly class ScriptAsset
{
    /**
     * @param  'link'|'inline'  $delivery
     */
    public function __construct(
        public string $id,
        public ?string $src = null,
        public ?string $inline = null,
        public string $delivery = 'link',
        public bool $defer = true,
        public bool $async = false,
        public bool $module = false,
        public int $priority = 100,
    ) {}

    public static function link(
        string $id,
        string $src,
        bool $defer = true,
        bool $async = false,
        bool $module = false,
        int $priority = 100,
    ): self {
        return new self(
            id: $id,
            src: $src,
            inline: null,
            delivery: 'link',
            defer: $defer,
            async: $async,
            module: $module,
            priority: $priority,
        );
    }

    public static function inline(
        string $id,
        string $js,
        bool $module = false,
        int $priority = 100,
    ): self {
        return new self(
            id: $id,
            src: null,
            inline: $js,
            delivery: 'inline',
            defer: false,
            async: false,
            module: $module,
            priority: $priority,
        );
    }
}
