<?php

use App\Models\StudioDocument;
use Database\Seeders\StudioDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(StudioDemoSeeder::class);
});

it('redirects /studio to the first seeded document editor', function (): void {
    $response = $this->get('/studio');

    $response->assertRedirect();
});

it('renders the studio inertia editor page with bootstrap payload', function (): void {
    $document = StudioDocument::query()->firstOrFail();

    $response = $this->get("/studio/{$document->id}");

    $response->assertOk();
    $response->assertSee($document->title);
});

it('serves block manifest, preview frame with custom drops, section renders, ops, and theme settings', function (): void {
    $document = StudioDocument::query()->findOrFail('doc-home');

    // 1. Block manifest
    $manifest = $this->getJson("/studio/api/{$document->id}/manifest");
    $manifest->assertOk();
    $manifest->assertHeader('ETag');
    $manifest->assertJsonStructure(['data' => ['digest', 'blocks']]);

    // 2. Preview frame renders custom document & workspace drops in <title> and injects preview runtime
    $preview = $this->get("/studio/api/{$document->id}/preview-frame");
    $preview->assertOk();
    $preview->assertHeader('Content-Security-Policy');
    $preview->assertSee('<title>Home</title>', false);
    $preview->assertSee('vendor/pagekit-studio/preview-client.js', false);

    // 3. Partial section render
    $render = $this->postJson("/studio/api/{$document->id}/render-sections", [
        'section_ids' => ['hero'],
        'mode' => 'editor',
    ]);
    $render->assertOk();
    $render->assertJsonStructure(['html' => ['hero'], 'css', 'js']);

    // 3b. Theme-styles-only render (empty section_ids) returns full compiled ThemeStyles CSS
    $stylesOnly = $this->postJson("/studio/api/{$document->id}/render-sections", [
        'section_ids' => [],
        'settings' => [
            'logo_height' => 42,
        ],
        'mode' => 'editor',
    ]);
    $stylesOnly->assertOk();
    $stylesOnly->assertJsonPath('html', []);
    expect($stylesOnly->json('css.0'))->toContain('id="studio-theme-tokens"')
        ->toContain('--theme-logo-height: 42px;')
        ->toContain('--theme-palette-color1: #fb4d17;');

    // 4. Patch ops with optimistic concurrency
    $ops = $this->postJson("/studio/api/{$document->id}/ops", [
        'base_version' => $document->version,
        'ops' => [
            [
                'op' => 'set',
                'path' => '/sections/hero/blocks/h_title/settings/text',
                'value' => 'Updated Hero Headline',
            ],
        ],
    ]);
    $ops->assertOk();
    $ops->assertJsonPath('version', 2);

    // Stale base_version returns 409 conflict
    $conflict = $this->postJson("/studio/api/{$document->id}/ops", [
        'base_version' => 1,
        'ops' => [
            [
                'op' => 'set',
                'path' => '/sections/hero/blocks/h_title/settings/text',
                'value' => 'Stale Write',
            ],
        ],
    ]);
    $conflict->assertStatus(409);

    // 5. Theme settings update
    $settings = $this->patchJson('/studio/api/theme-settings', [
        'settings' => [
            'logo_height' => 40,
        ],
    ]);
    $settings->assertOk();
    $settings->assertJsonPath('settings.logo_height', 40);

    // 6. Live public preview renders published content
    $public = $this->get('/pages/home');
    $public->assertOk();
    $public->assertSee('<title>Home</title>', false);
    $public->assertSee('Building Your Vision from the Ground Up', false);
});
