<?php

namespace PagekitStudio\Laravel\Settings\Types;

use PagekitStudio\Laravel\Settings\AbstractSettingType;
use PagekitStudio\Laravel\Settings\SettingContext;

final class LayoutEntrySettingType extends AbstractSettingType
{
    public function __construct(
        private readonly string $typeName,
    ) {}

    public function name(): string
    {
        return $this->typeName;
    }

    public function isLayoutOnly(): bool
    {
        return true;
    }

    public function normalise(array $definition): array
    {
        $content = is_string($definition['content'] ?? null)
            ? $definition['content']
            : (is_string($definition['label'] ?? null) ? $definition['label'] : '');

        $out = [
            'id' => is_string($definition['id'] ?? null) && $definition['id'] !== ''
                ? $definition['id']
                : '_'.$this->typeName.'_'.substr(md5($content), 0, 8),
            'type' => $this->typeName,
            'label' => $content,
            'content' => $content,
        ];

        if (is_string($definition['group'] ?? null) && $definition['group'] !== '') {
            $out['group'] = $definition['group'];
        }

        if (is_array($definition['link'] ?? null)) {
            $out['link'] = $definition['link'];
        }

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        return [];
    }

    public function validationRules(array $definition): array
    {
        return [];
    }

    public function ui(): array
    {
        return [
            'field' => $this->typeName === 'header' ? 'heading' : 'info',
            'props' => ['content', 'link'],
        ];
    }
}
