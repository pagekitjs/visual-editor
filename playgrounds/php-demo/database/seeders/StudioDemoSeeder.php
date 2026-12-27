<?php

namespace Database\Seeders;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use Illuminate\Database\Seeder;

class StudioDemoSeeder extends Seeder
{
    public function run(): void
    {
        StudioThemeSetting::query()->updateOrCreate(
            ['tenant_id' => 'demo'],
            [
                'theme_id' => 'default',
                'theme_version' => '2.0.0',
                'settings' => [
                    'regions' => [
                        'header' => [
                            'id' => 'header',
                            'name' => 'Header',
                            'sections' => [
                                'main_header' => [
                                    'type' => 'header',
                                    'settings' => [
                                        'sticky' => true,
                                    ],
                                    'blocks' => [
                                        'h_logo' => [
                                            'type' => 'logo',
                                            'settings' => ['text' => 'Pagekit Studio'],
                                        ],
                                        'h_menu' => [
                                            'type' => 'menu',
                                            'settings' => ['menu' => 'main'],
                                        ],
                                        'h_cta' => [
                                            'type' => 'button',
                                            'settings' => [
                                                'label' => 'Enroll now',
                                                'url' => '/pages/checkout',
                                                'style' => 'primary',
                                            ],
                                        ],
                                    ],
                                    'block_order' => ['h_logo', 'h_menu', 'h_cta'],
                                ],
                            ],
                            'order' => ['main_header'],
                        ],
                        'footer' => [
                            'id' => 'footer',
                            'name' => 'Footer',
                            'sections' => [
                                'main_footer' => [
                                    'type' => 'footer',
                                    'settings' => [
                                        'copyright' => '© Pagekit Studio Demo. All rights reserved.',
                                    ],
                                    'blocks' => [
                                        'f_menu' => [
                                            'type' => 'menu',
                                            'settings' => ['menu' => 'footer'],
                                        ],
                                    ],
                                    'block_order' => ['f_menu'],
                                ],
                            ],
                            'order' => ['main_footer'],
                        ],
                    ],
                ],
            ],
        );

        $templates = [
            [
                'id' => 'doc-sales',
                'title' => 'Course Sales Page',
                'slug' => 'sales',
                'template' => 'sales.json',
            ],
            [
                'id' => 'doc-checkout',
                'title' => 'Checkout Page',
                'slug' => 'checkout',
                'template' => 'checkout.json',
            ],
            [
                'id' => 'doc-thank-you',
                'title' => 'Thank You Page',
                'slug' => 'thank-you',
                'template' => 'thank-you.json',
            ],
        ];

        foreach ($templates as $spec) {
            $templatePath = resource_path("themes/default/templates/{$spec['template']}");
            $raw = is_file($templatePath)
                ? json_decode((string) file_get_contents($templatePath), true)
                : [
                    'schema_version' => '2.0',
                    'layout' => 'page',
                    'sections' => [],
                    'order' => [],
                ];

            if (! is_array($raw)) {
                continue;
            }

            $content = [
                'schema_version' => is_string($raw['schema_version'] ?? null) ? $raw['schema_version'] : '2.0',
                'layout' => is_string($raw['layout'] ?? null) ? $raw['layout'] : 'page',
                'sections' => is_array($raw['sections'] ?? null) ? $raw['sections'] : [],
                'order' => is_array($raw['order'] ?? null) ? array_values($raw['order']) : [],
            ];

            StudioDocument::query()->updateOrCreate(
                ['id' => $spec['id']],
                [
                    'title' => $spec['title'],
                    'slug' => $spec['slug'],
                    'kind' => is_string($raw['kind'] ?? null) ? $raw['kind'] : 'page',
                    'channel' => is_string($raw['channel'] ?? null) ? $raw['channel'] : 'web',
                    'layout' => $content['layout'],
                    'status' => 'published',
                    'version' => 1,
                    'draft_content' => $content,
                    'published_content' => $content,
                    'published_at' => now(),
                ],
            );
        }
    }
}
