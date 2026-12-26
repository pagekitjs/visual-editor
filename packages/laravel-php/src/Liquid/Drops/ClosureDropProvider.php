<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Closure;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Liquid\Contracts\DropProvider;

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
     */
    public function __construct(
        private readonly string $name,
        private readonly string $dropClass,
        private readonly Closure $resolver,
        private readonly string $description = '',
        private readonly array $fields = [],
        private readonly array $extraAllowedClasses = [],
    ) {}

    public function resolve(RenderRequest $request): array
    {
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
