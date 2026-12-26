<?php

namespace App\Studio\Drops;

use PagekitStudio\Laravel\Liquid\Drops\StudioDrop;

/**
 * Host-application Liquid drop representing workspace/site brand metadata.
 */
class WorkspaceDrop extends StudioDrop
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly string $currency = 'USD',
        public readonly string $timezone = 'UTC',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: is_string($data['id'] ?? null) ? $data['id'] : '',
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            slug: is_string($data['slug'] ?? null) ? $data['slug'] : '',
            currency: is_string($data['currency'] ?? null) ? $data['currency'] : 'USD',
            timezone: is_string($data['timezone'] ?? null) ? $data['timezone'] : 'UTC',
        );
    }
}
