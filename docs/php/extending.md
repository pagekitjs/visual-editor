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

## 2. Dynamic Backend Data Sources (`Studio::dynamicSource` / `DynamicSourceProvider`)

Register dynamic backend lists that users can bind to any `list` property field by clicking the **database icon** in the field header:

```php
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Rendering\HydrationContext;

Studio::dynamicSource(
    id: 'faq_groups',
    label: 'FAQ Groups',
    kind: 'faq',
    icon: 'file',
    list: function (TenantContext $tenant, string $query): array {
        return FaqGroup::query()
            ->where('tenant_id', $tenant->id())
            ->when($query !== '', fn ($q) => $q->where('name', 'like', "%{$query}%"))
            ->get()
            ->map(fn ($group) => new DynamicSourceItem(
                id: (string) $group->slug,
                source: "faq_groups:{$group->slug}",
                label: $group->name,
                category: 'faq_groups',
                kind: 'faq',
                icon: 'file',
                description: "{$group->items_count} questions",
            ))
            ->all();
    },
    resolve: function (string $id, HydrationContext $context): array {
        // Always scope render-time queries to the rendering tenant (`$context->tenant`)
        // so overlapping slugs can never leak records across tenants.
        if ($context->tenant === null) {
            return [];
        }

        $group = FaqGroup::query()
            ->where('tenant_id', $context->tenant->id())
            ->where('slug', $id)
            ->with('items')
            ->first();

        return $group?->items->map(fn ($item) => [
            'question' => $item->question,
            'answer' => $item->answer,
        ])->all() ?? [];
    },
);
```

For reusable class-based providers, implement `PagekitStudio\Contracts\DynamicSourceProvider` and register it via `config('pagekit-studio.dynamic_sources')` or `Studio::registerDynamicSource(...)`.

## 3. Asset Contributors (`Studio::contribute`)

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

## 4. Host-Rendered Blocks (`Studio::hostBlock`)

Render interactive host widgets (checkout buttons, booking calendars, auth gates) from PHP via `{% host_block 'checkout_button' %}`. Implement `DefinesBlock` alongside `HostBlock` to automatically expose its schema in the editor manifest:

```php
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\Contracts\DefinesBlock;
use PagekitStudio\Contracts\HostBlock;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Laravel\Facades\Studio;

Studio::hostBlock(new class implements HostBlock, DefinesBlock
{
    public function type(): string { return 'checkout_button'; }

    public function definition(): BlockDefinition
    {
        return BlockDefinition::block('checkout_button')
            ->name('Checkout Button')
            ->settings([
                ['id' => 'label', 'type' => 'text', 'label' => 'Button label', 'default' => 'Buy Now'],
            ])
            ->build();
    }

    public function render(array $settings, RenderRequest $request): string
    {
        $label = htmlspecialchars((string) ($settings['label'] ?? 'Buy Now'), ENT_QUOTES, 'UTF-8');

        return "<button class=\"btn-checkout\">{$label}</button>";
    }
});
```

## 5. Custom Liquid Filters & Tags (`Studio::liquidExtension`)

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

    public function allowedClasses(): array
    {
        return [];
    }

    public function signature(): string
    {
        return 'my-currency-filters:v1';
    }
});
```

## 6. Custom Setting Types (`Studio::settingType`)

Extend `PagekitStudio\Settings\AbstractSettingType` to add custom setting field types with server-side validation, CSS serialization, Liquid hydration, and UI field mapping:

```php
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;

Studio::settingType(new class extends AbstractSettingType
{
    public function name(): string
    {
        return 'money_cents';
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        return [];
    }

    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        return is_numeric($value) ? '$' . number_format(((int) $value) / 100, 2) : null;
    }

    public function ui(): array
    {
        return ['field' => 'number', 'props' => ['min', 'max', 'step']];
    }
});
```

## 7. Custom Font Catalog (`FontCatalog`)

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
