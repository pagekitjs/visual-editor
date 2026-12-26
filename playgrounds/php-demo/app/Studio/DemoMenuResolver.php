<?php

namespace App\Studio;

use PagekitStudio\Laravel\Contracts\MenuResolver;
use PagekitStudio\Laravel\Liquid\Drops\MenuDrop;
use PagekitStudio\Laravel\Liquid\Drops\MenuItemDrop;

/**
 * Sample navigation menu resolver for the playground theme's `link_list` settings.
 */
final class DemoMenuResolver implements MenuResolver
{
    public function resolve(array $handles, string $requestPath = '/'): array
    {
        $menus = [
            'main' => new MenuDrop(
                handle: 'main',
                title: 'Main Navigation',
                links: [
                    new MenuItemDrop(title: 'Sales Page', url: '/pages/sales', current: $requestPath === '/pages/sales', active: $requestPath === '/pages/sales'),
                    new MenuItemDrop(title: 'Checkout', url: '/pages/checkout', current: $requestPath === '/pages/checkout', active: $requestPath === '/pages/checkout'),
                    new MenuItemDrop(title: 'Thank You', url: '/pages/thank-you', current: $requestPath === '/pages/thank-you', active: $requestPath === '/pages/thank-you'),
                ],
            ),
            'footer' => new MenuDrop(
                handle: 'footer',
                title: 'Footer Links',
                links: [
                    new MenuItemDrop(title: 'Visual Studio', url: '/studio'),
                    new MenuItemDrop(title: 'Home', url: '/'),
                ],
            ),
        ];

        $resolved = [];

        foreach ($handles as $handle) {
            $resolved[$handle] = $menus[$handle] ?? MenuDrop::empty($handle);
        }

        return $resolved;
    }
}
