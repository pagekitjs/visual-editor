<?php

namespace App\Studio;

use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\StoredPage;

/**
 * Supplies demo workspace/product facts for Liquid drops and navigation menu pickers for the editor.
 */
final class DemoRenderContextProvider implements RenderContextProvider
{
    public function context(TenantContext $tenant, StoredPage $page): array
    {
        return [
            'request_path' => "/pages/{$page->slug}",
            'workspace' => [
                'id' => (string) $tenant->id(),
                'name' => 'Pagekit Studio Demo',
                'slug' => 'demo',
                'currency' => 'USD',
                'timezone' => 'UTC',
            ],
            'product' => [
                'id' => 'prod-course-1',
                'name' => 'Complete Visual Theme Course',
                'slug' => 'visual-theme-course',
                'description' => 'Master visual theme editing with Pagekit Studio.',
                'price_cents' => 19900,
                'currency' => 'USD',
                'formatted_price' => '$199',
                'checkout_url' => '/pages/checkout',
            ],
        ];
    }

    public function pickers(TenantContext $tenant, StoredPage $page): array
    {
        return [
            'menu' => [
                ['id' => 'main-menu', 'value' => 'main-menu', 'label' => 'Main Navigation'],
                ['id' => 'footer-company', 'value' => 'footer-company', 'label' => 'Footer — Company'],
                ['id' => 'footer-support', 'value' => 'footer-support', 'label' => 'Footer — Support'],
            ],
        ];
    }
}
