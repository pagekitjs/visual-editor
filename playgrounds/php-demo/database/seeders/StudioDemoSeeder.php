<?php

namespace Database\Seeders;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use Illuminate\Database\Seeder;

class StudioDemoSeeder extends Seeder
{
    public function run(): void
    {
        $headerRegion = $this->loadJson(resource_path('themes/default/regions/header.json'));
        $footerRegion = $this->loadJson(resource_path('themes/default/regions/footer.json'));

        StudioThemeSetting::query()->updateOrCreate(
            ['tenant_id' => 'demo'],
            [
                'theme_id' => 'default',
                'theme_version' => '3.0.0',
                'settings' => [
                    'regions' => array_filter([
                        'header' => $headerRegion,
                        'footer' => $footerRegion,
                    ]),
                ],
            ],
        );

        // Remove legacy default-theme demo documents
        StudioDocument::query()
            ->whereIn('id', ['doc-sales', 'doc-checkout', 'doc-thank-you'])
            ->delete();

        $templates = [
            [
                'id' => 'doc-home',
                'title' => 'Home',
                'slug' => 'home',
                'template' => 'home.json',
            ],
            [
                'id' => 'doc-about',
                'title' => 'About Us',
                'slug' => 'about',
                'template' => 'about.json',
            ],
            [
                'id' => 'doc-projects',
                'title' => 'Projects',
                'slug' => 'projects',
                'template' => 'projects.json',
            ],
            [
                'id' => 'doc-project-details',
                'title' => 'Project Details',
                'slug' => 'project-details',
                'template' => 'project-details.json',
            ],
            [
                'id' => 'doc-contact',
                'title' => 'Contact Us',
                'slug' => 'contact',
                'template' => 'contact.json',
            ],
        ];

        foreach ($templates as $spec) {
            $raw = $this->loadJson(resource_path("themes/default/templates/{$spec['template']}"));

            if ($raw === null) {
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
                    'kind' => 'page',
                    'channel' => 'web',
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

    /**
     * @return array<string, mixed>|null
     */
    private function loadJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }
}
