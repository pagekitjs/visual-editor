<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class MemberDrop extends Drop
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $first_name = '',
        public readonly string $email = '',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: is_string($data['id'] ?? null) ? $data['id'] : '',
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            first_name: is_string($data['first_name'] ?? null) ? $data['first_name'] : '',
            email: is_string($data['email'] ?? null) ? $data['email'] : '',
        );
    }
}
