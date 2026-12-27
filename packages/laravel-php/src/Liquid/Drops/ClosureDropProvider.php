<?php

namespace PagekitStudio\Liquid\Drops;

use Closure;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Liquid\Contracts\DropProvider;

/**
 * Internal `DropProvider` adapter backing closure-based `Studio::drop(...)` registrations.
 */
final class ClosureDropProvider implements DropProvider
{
    /**
     * @param  class-string<Drop>  $dropClass
     * @param  Closure(RenderRequest): mixed  $resolver
     * @param  list<string>  $fields
     * @param  list<class-string<Drop>>  $extraAllowedClasses
     * @param  list<string>  $themes  Optional theme IDs this dynamic source is scoped to (empty = all themes).
     * @param  list<string>  $templates  Optional template/layout names this dynamic source is scoped to (empty = all).
     */
    public function __construct(
        private readonly string $name,
        private readonly string $dropClass,
        private readonly Closure $resolver,
        private readonly string $description = '',
        private readonly array $fields = [],
        private readonly array $extraAllowedClasses = [],
        private readonly array $themes = [],
        private readonly array $templates = [],
    ) {}

    public function resolve(RenderRequest $request): array
    {
        if ($this->themes !== [] && ! in_array($request->themeId, $this->themes, true)) {
            return [];
        }

        $activeTemplate = is_string($request->context['template'] ?? null)
            ? $request->context['template']
            : (is_string($request->page['layout'] ?? null) ? $request->page['layout'] : null);

        if ($this->templates !== [] && ($activeTemplate === null || ! in_array($activeTemplate, $this->templates, true))) {
            return [];
        }

        $value = ($this->resolver)($request);

        if ($value === null) {
            return [];
        }

        return [$this->name => $value];
    }

    public function allowedClasses(): array
    {
        return array_values(array_unique([
            $this->dropClass,
            ...$this->extraAllowedClasses,
        ]));
    }

    public function describe(): array
    {
        return [
            $this->name => [
                'description' => $this->description,
                'fields' => $this->fields,
            ],
        ];
    }
}
