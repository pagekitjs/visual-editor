<?php

namespace Database\Seeders;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use Illuminate\Database\Seeder;

class StudioDemoSeeder extends Seeder
{
    public function run(): void
    {
        StudioThemeSetting::query()->firstOrCreate(
            ['tenant_id' => 'demo'],
            [
                'theme_id' => 'default',
                'theme_version' => '2.0.0',
                'settings' => [
                    'header_section' => [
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
                    'footer_section' => [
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
            $content = is_file($templatePath)
                ? json_decode((string) file_get_contents($templatePath), true)
                : [
                    'schema_version' => '2.0',
                    'kind' => 'page',
                    'channel' => 'web',
                    'layout' => 'page',
                    'sections' => [],
                    'order' => [],
                ];

            if (! is_array($content)) {
                continue;
            }

            StudioDocument::query()->firstOrCreate(
                ['id' => $spec['id']],
                [
                    'title' => $spec['title'],
                    'slug' => $spec['slug'],
                    'kind' => is_string($content['kind'] ?? null) ? $content['kind'] : 'page',
                    'channel' => is_string($content['channel'] ?? null) ? $content['channel'] : 'web',
                    'layout' => is_string($content['layout'] ?? null) ? $content['layout'] : 'page',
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
