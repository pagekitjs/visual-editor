<?php

namespace PagekitStudio\Blocks;

final readonly class BlockDefinition
{
    /**
     * @param  array<int, SettingDefinition>  $settings
     * @param  array<int, string>  $accepts  Exact block types or glob patterns (e.g. ['*', '@theme/*'])
     * @param  array<int, string>  $rejects  Exact block types or glob patterns excluded from accepts
     * @param  array<int, array<string, mixed>>  $presets
     * @param  array<string, mixed>|null  $preview
     * @param  array<string, string>  $provides
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $type,
        public BlockKind $kind,
        public string $name,
        public array $settings = [],
        public array $accepts = [],
        public array $rejects = [],
        public bool $private = false,
        public bool $static = false,
        public bool $ghost = false,
        public bool $repeated = false,
        public ?int $limit = null,
        public ?int $maxBlocks = null,
        public array $presets = [],
        public ?string $icon = null,
        public ?string $category = null,
        public ?string $previewImage = null,
        public array $meta = [],
        public ?string $description = null,
        public ?array $preview = null,
        public array $provides = [],
    ) {}

    public static function section(string $type): BlockDefinitionBuilder
    {
        $normalized = str_starts_with($type, 'section:') ? $type : "section:{$type}";

        return new BlockDefinitionBuilder($normalized, BlockKind::Section);
    }

    public static function block(string $type): BlockDefinitionBuilder
    {
        return new BlockDefinitionBuilder($type, BlockKind::Block);
    }

    public static function platform(string $type): BlockDefinitionBuilder
    {
        $normalized = str_starts_with($type, 'platform:') ? $type : "platform:{$type}";

        return new BlockDefinitionBuilder($normalized, BlockKind::Platform);
    }

    /**
     * Export as the canonical `ManifestBlockDefinition` shape consumed 1:1 by `@pagekitjs/visual-studio`.
     *
     * @return array<string, mixed>
     */
    public function toDescriptor(): array
    {
        return [
            'type' => $this->type,
            'kind' => $this->kind->value,
            'name' => $this->name,
            'description' => $this->description,
            'settings' => array_map(
                static fn (SettingDefinition $setting): array => $setting->toArray(),
                $this->settings,
            ),
            'accepts' => array_values($this->accepts),
            'rejects' => array_values($this->rejects),
            'private' => $this->private,
            'static' => $this->static,
            'ghost' => $this->ghost,
            'repeated' => $this->repeated,
            'limit' => $this->limit,
            'max_blocks' => $this->maxBlocks,
            'presets' => array_values($this->presets),
            'icon' => $this->icon,
            'category' => $this->category,
            'preview_image' => $this->previewImage,
            'preview' => $this->preview,
            'provides' => $this->provides,
            'meta' => $this->meta,
        ];
    }
}
