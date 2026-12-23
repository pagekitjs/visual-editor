<?php

namespace PagekitStudio\Laravel\Storage\Data;

final readonly class ThemeDescriptor
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $id,
        public string $version,
        public string $name,
        public string $digest,
        public string|int|null $tenantId = null,
        public bool $isShared = false,
        public array $meta = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'name' => $this->name,
            'digest' => $this->digest,
            'tenant_id' => $this->tenantId,
            'is_shared' => $this->isShared,
            'meta' => $this->meta,
        ];
    }
}
