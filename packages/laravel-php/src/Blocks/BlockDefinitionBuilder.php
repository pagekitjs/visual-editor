<?php

namespace PagekitStudio\Blocks;

final class BlockDefinitionBuilder
{
    private string $name;

    /** @var array<int, SettingDefinition> */
    private array $settings = [];

    /** @var array<int, string> */
    private array $accepts = [];

    /** @var array<int, string> */
    private array $rejects = [];

    private bool $private = false;

    private bool $static = false;

    private bool $ghost = false;

    private bool $repeated = false;

    private ?int $limit = null;

    private ?int $maxBlocks = null;

    /** @var array<int, array<string, mixed>> */
    private array $presets = [];

    private ?string $icon = null;

    private ?string $category = null;

    private ?string $previewImage = null;

    private ?string $description = null;

    /** @var array<string, mixed>|null */
    private ?array $preview = null;

    /** @var array<string, string> */
    private array $provides = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    public function __construct(
        private readonly string $type,
        private readonly BlockKind $kind,
    ) {
        $this->name = ucwords(str_replace([':', '.', '_', '-'], ' ', $type));
    }

    public function name(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @param  SettingDefinition|array<string, mixed>  $setting
     */
    public function setting(SettingDefinition|array $setting): self
    {
        $this->settings[] = $setting instanceof SettingDefinition
            ? $setting
            : SettingDefinition::fromArray($setting);

        return $this;
    }

    /**
     * @param  array<int, SettingDefinition|array<string, mixed>>  $settings
     */
    public function settings(array $settings): self
    {
        foreach ($settings as $setting) {
            $this->setting($setting);
        }

        return $this;
    }

    /**
     * @param  array<int, string>  $accepts
     */
    public function accepts(array $accepts): self
    {
        $this->accepts = array_values($accepts);

        return $this;
    }

    /**
     * @param  array<int, string>  $rejects
     */
    public function rejects(array $rejects): self
    {
        $this->rejects = array_values($rejects);

        return $this;
    }

    public function private(bool $private = true): self
    {
        $this->private = $private;

        return $this;
    }

    public function static(bool $static = true): self
    {
        $this->static = $static;

        return $this;
    }

    public function ghost(bool $ghost = true): self
    {
        $this->ghost = $ghost;

        return $this;
    }

    public function repeated(bool $repeated = true): self
    {
        $this->repeated = $repeated;

        return $this;
    }

    public function limit(?int $limit): self
    {
        $this->limit = $limit;

        return $this;
    }

    public function maxBlocks(?int $maxBlocks): self
    {
        $this->maxBlocks = $maxBlocks;

        return $this;
    }

    /**
     * @param  array<int, array<string, mixed>>  $presets
     */
    public function presets(array $presets): self
    {
        $this->presets = array_values($presets);

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function category(?string $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function previewImage(?string $previewImage): self
    {
        $this->previewImage = $previewImage;

        return $this;
    }

    public function description(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $preview
     */
    public function preview(?array $preview): self
    {
        $this->preview = $preview;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function previewSettings(array $settings): self
    {
        $this->preview = array_merge($this->preview ?? [], ['settings' => $settings]);

        return $this;
    }

    /**
     * @param  array<string, string>  $provides
     */
    public function provides(array $provides): self
    {
        $this->provides = array_merge($this->provides, $provides);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function meta(array $meta): self
    {
        $this->meta = array_merge($this->meta, $meta);

        return $this;
    }

    public function build(): BlockDefinition
    {
        return new BlockDefinition(
            type: $this->type,
            kind: $this->kind,
            name: $this->name,
            settings: $this->settings,
            accepts: $this->accepts,
            rejects: $this->rejects,
            private: $this->private,
            static: $this->static,
            ghost: $this->ghost,
            repeated: $this->repeated,
            limit: $this->limit,
            maxBlocks: $this->maxBlocks,
            presets: $this->presets,
            icon: $this->icon,
            category: $this->category,
            previewImage: $this->previewImage,
            meta: $this->meta,
            description: $this->description,
            preview: $this->preview,
            provides: $this->provides,
        );
    }
}
