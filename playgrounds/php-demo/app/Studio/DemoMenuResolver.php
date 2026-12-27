<?php

namespace App\Studio;

use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Liquid\Drops\MenuDrop;
use PagekitStudio\Liquid\Drops\MenuItemDrop;

/**
 * Sample navigation menu resolver for the playground Bricknet theme's `link_list` settings.
 */
final class DemoMenuResolver implements MenuResolver
{
    public function resolve(array $handles, string $requestPath = '/'): array
    {
        $menus = [
            'main-menu' => new MenuDrop(
                handle: 'main-menu',
                title: 'Main Navigation',
                links: [
                    new MenuItemDrop(title: 'Home', url: '/pages/home', current: $requestPath === '/pages/home', active: $requestPath === '/pages/home'),
                    new MenuItemDrop(title: 'About', url: '/pages/about', current: $requestPath === '/pages/about', active: $requestPath === '/pages/about'),
                    new MenuItemDrop(title: 'Projects', url: '/pages/projects', current: $requestPath === '/pages/projects', active: $requestPath === '/pages/projects'),
                    new MenuItemDrop(title: 'Contact Us', url: '/pages/contact', current: $requestPath === '/pages/contact', active: $requestPath === '/pages/contact'),
                ],
            ),
            'footer-company' => new MenuDrop(
                handle: 'footer-company',
                title: 'Company',
                links: [
                    new MenuItemDrop(title: 'Home', url: '/pages/home'),
                    new MenuItemDrop(title: 'About', url: '/pages/about'),
                    new MenuItemDrop(title: 'Projects', url: '/pages/projects'),
                    new MenuItemDrop(title: 'Project Details', url: '/pages/project-details'),
                ],
            ),
            'footer-support' => new MenuDrop(
                handle: 'footer-support',
                title: 'Support',
                links: [
                    new MenuItemDrop(title: 'Contact Us', url: '/pages/contact'),
                    new MenuItemDrop(title: 'FAQ', url: '/pages/contact#pk-faq'),
                    new MenuItemDrop(title: 'Visual Studio', url: '/studio'),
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
