# Extending Studio

Every runtime concern in `pagekitjs/studio-php` is open for extension via typed registries exposed on the `Studio` facade (`PagekitStudio\Laravel\Facades\Studio`). Register extensions inside `AppServiceProvider::boot()`.

## 1. Custom Liquid Drops (`Studio::drop` / `DropProvider`)

Expose domain models (workspace, product, member, storefront) to theme templates without touching the renderer:

```php
use App\Studio\Drops\ProductDrop;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Laravel\Facades\Studio;

Studio::drop(
    name: 'product',
    dropClass: ProductDrop::class,
    resolver: fn (RenderRequest $req): ?ProductDrop => isset($req->context['product'])
        ? ProductDrop::fromArray($req->context['product'])
        : null,
    description: 'Currently attached product.',
    fields: ['id', 'name', 'formatted_price', 'checkout_url'],
);
```

For multi-drop bundles, implement `PagekitStudio\Liquid\Contracts\DropProvider` and list it in `config('pagekit-studio.drop_providers')`.

## 2. Asset Contributors (`Studio::contribute`)

Inject host stylesheets, scripts, analytics tags, or inline styles into `{{ content_for_header }}` and `{{ content_for_footer }}` with automatic CSP nonce handling and URL deduplication:

```php
use PagekitStudio\Assets\Assets;
use PagekitStudio\Assets\ScriptAsset;
use PagekitStudio\Assets\StyleAsset;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Laravel\Facades\Studio;

Studio::contribute(fn (RenderRequest $request): Assets => new Assets(
    styles: [new StyleAsset(href: '/assets/app-theme-bridge.css')],
    scripts: [new ScriptAsset(src: '/assets/analytics.js', defer: true)],
));
```

You can also register class-based `AssetContributor` implementations via `config('pagekit-studio.asset_contributors')`.

## 3. Host-Rendered Blocks (`Studio::hostBlock`)

Render interactive host widgets (checkout buttons, booking calendars, auth gates) from PHP via `{% host_block 'checkout_button' %}` while keeping your block schema discoverable in the editor:

```php
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Contracts\HostBlock;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Laravel\Facades\Studio;

Studio::hostBlock(new class implements HostBlock
{
    public function type(): string { return 'checkout_button'; }

    public function definition(): BlockDefinition { /* schema & defaults */ }

    public function render(array $settings, RenderRequest $request): string
    {
        $label = e((string) ($settings['label'] ?? 'Buy Now'));
        return "<button class=\"btn-checkout\">{$label}</button>";
    }
});
```

## 4. Custom Liquid Filters & Tags (`Studio::liquidExtension`)

Add custom Liquid filters or tags to the sandboxed Liquid environment:

```php
use Keepsuit\Liquid\Environment;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Liquid\Contracts\LiquidExtension;

Studio::liquidExtension(new class implements LiquidExtension
{
    public function register(Environment $env): void
    {
        $env->filterRegistry->register(MyCurrencyFilters::class);
    }
});
```

## 5. Custom Setting Types (`Studio::settingType`)

Add custom setting field types with both server-side validation and Liquid hydration (`SettingType::hydrate()`):

```php
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\SettingType;

Studio::settingType(new class implements SettingType
{
    public function type(): string { return 'money_cents'; }

    public function validate(mixed $value, array $schema, string $path): array { return []; }

    public function hydrate(mixed $value, array $schema, HydrationContext $context): mixed
    {
        return is_numeric($value) ? '$' . number_format(((int) $value) / 100, 2) : null;
    }
});
```

## 6. Custom Font Catalog (`FontCatalog`)

Provide font metadata for the Liquid `font_face` filter by binding `PagekitStudio\Rendering\FontCatalog` in `AppServiceProvider::register()`:

```php
use PagekitStudio\Rendering\FontCatalog;

$this->app->singleton(FontCatalog::class, fn (): FontCatalog => new FontCatalog([
    'Inter' => [
        'family' => 'Inter',
        'weights' => [400, 500, 600, 700],
        'url' => '/fonts/inter.woff2',
    ],
]));
```
