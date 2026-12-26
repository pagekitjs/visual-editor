<?php

namespace App\Studio\Drops;

use PagekitStudio\Laravel\Liquid\Drops\StudioDrop;

/**
 * Host-application Liquid drop representing a featured or attached product.
 */
class ProductDrop extends StudioDrop
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $slug = '',
        public readonly string $description = '',
        public readonly int $price_cents = 0,
        public readonly string $currency = 'USD',
        public readonly string $formatted_price = '',
        public readonly string $checkout_url = '',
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
            description: is_string($data['description'] ?? null) ? $data['description'] : '',
            price_cents: is_int($data['price_cents'] ?? null) ? $data['price_cents'] : 0,
            currency: is_string($data['currency'] ?? null) ? $data['currency'] : 'USD',
            formatted_price: is_string($data['formatted_price'] ?? null) ? $data['formatted_price'] : '',
            checkout_url: is_string($data['checkout_url'] ?? null) ? $data['checkout_url'] : '',
        );
    }
}
