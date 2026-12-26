# Custom Liquid Drops — Developer Guide

Pagekit Studio uses a sandboxed `0x15f/liquid` environment (`TemplatePolicy` + `ResourceLimits`) so theme templates can never access arbitrary PHP objects, Eloquent models, or methods outside an explicit whitelist.

To keep `pagekit-studio/laravel-php` domain-agnostic, the package ships **only core engine drops** and provides a clean contract + registry for host applications to expose their own domain objects (`document`, `workspace`, `product`, `member`, `post`, `cart`, etc.).

---

## 1. Core Drops vs. Host Drops

### Built-in Core Drops (Always Available)

| Liquid Variable / Type | Class | Purpose |
|---|---|---|
| `theme` | `ThemeDrop` | Theme ID, version, digest, resolved `settings`, `palette`, `palette_entries`, `text_color` |
| `section` | `SectionDrop` | Current section `id`, `type`, `settings`, `blocks`, `disabled`, `editor_attributes` |
| `block` | `BlockDrop` | Current block inside `section.blocks` (`id`, `type`, `settings`, `disabled`, `editor_attributes`) |
| *(hydrated setting)* | `ColorDrop` | Hydrated automatically for `palette_color` settings |
| *(hydrated setting)* | `MenuDrop` / `MenuItemDrop` | Hydrated automatically for `link_list` settings via `MenuResolver` |

> **Reserved Keys:** Top-level names `theme`, `section`, and `block` are reserved by the rendering engine and cannot be overwritten by host drop providers.

### Host-Application Drops (Owned by Your App)

Everything specific to your domain — `document`, `workspace`, `product`, `member`, `store`, `author`, `course`, etc. — is defined in your Laravel application and registered through `DropProvider` or `Studio::drop(...)`.

---

## 2. Creating a Custom Drop

Extend `PagekitStudio\Laravel\Liquid\Drops\StudioDrop` (a thin wrapper around `Keepsuit\Liquid\Drop`) and expose only safe, read-only public properties or methods:

```php
<?php

namespace App\Studio\Drops;

use PagekitStudio\Laravel\Liquid\Drops\StudioDrop;

class ProductDrop extends StudioDrop
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $slug = '',
        public readonly string $formatted_price = '',
        public readonly string $checkout_url = '',
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: is_string($data['id'] ?? null) ? $data['id'] : '',
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            slug: is_string($data['slug'] ?? null) ? $data['slug'] : '',
            formatted_price: is_string($data['formatted_price'] ?? null) ? $data['formatted_price'] : '',
            checkout_url: is_string($data['checkout_url'] ?? null) ? $data['checkout_url'] : '',
        );
    }
}
```

> **Security Tip:** Never pass raw Eloquent models directly into Liquid templates. Always wrap them in narrow read-only `StudioDrop` DTOs so sensitive columns (password hashes, internal IDs, billing keys) can never leak to template authors.

---

## 3. Registering Custom Drops (3 Ways)

Registering a drop through Pagekit Studio automatically handles **three** things:
1. **Security Whitelisting:** Adds your drop class(es) to `ThemeLiquidEnvironmentFactory`'s `TemplatePolicy`.
2. **Runtime Injection:** Resolves and injects the drop into every layout, section, and block render context in `WebLiquidRenderer`.
3. **Catalog Introspection:** Merges the drop's description and fields into `DropCatalog::toArray()` for theme documentation and editor/AI tooling.

### Option A: `DropProvider` Class + Config (Recommended for Multiple Drops)

Implement `PagekitStudio\Laravel\Liquid\Contracts\DropProvider`:

```php
<?php

namespace App\Studio\Drops;

use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Liquid\Contracts\DropProvider;

class StorefrontDropProvider implements DropProvider
{
    public function resolve(RenderRequest $request): array
    {
        $drops = [
            'document' => new DocumentDrop(
                id: (string) ($request->context['document_id'] ?? ''),
                title: (string) ($request->context['title'] ?? ''),
                kind: (string) ($request->document['kind'] ?? 'page'),
                channel: $request->channel->value,
                layout: (string) ($request->document['layout'] ?? 'page'),
            ),
        ];

        if (is_array($request->context['product'] ?? null)) {
            $drops['product'] = ProductDrop::fromArray($request->context['product']);
        }

        return $drops;
    }

    public function allowedClasses(): array
    {
        // Include any nested Drop classes returned by methods/properties too!
        return [
            DocumentDrop::class,
            ProductDrop::class,
        ];
    }

    public function describe(): array
    {
        return [
            'document' => [
                'description' => 'Current document metadata.',
                'fields' => ['id', 'title', 'kind', 'channel', 'layout'],
            ],
            'product' => [
                'description' => 'Featured product attached to the page.',
                'fields' => ['id', 'name', 'slug', 'formatted_price', 'checkout_url'],
            ],
        ];
    }
}
```

Then add it to `config/pagekit-studio.php` (resolved through Laravel's container, so constructor DI works out of the box):

```php
'drop_providers' => [
    App\Studio\Drops\StorefrontDropProvider::class,
],
```

### Option B: Programmatic `Studio::registerDropProvider()`

In any service provider's `boot()` method:

```php
use PagekitStudio\Laravel\Facades\Studio;

public function boot(): void
{
    Studio::registerDropProvider($this->app->make(StorefrontDropProvider::class));
}
```

### Option C: Quick Inline Closure via `Studio::drop()`

For a single drop without creating a separate provider class:

```php
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Facades\Studio;

Studio::drop(
    name: 'store',
    dropClass: StoreDrop::class,
    resolver: static fn (RenderRequest $request): ?StoreDrop => isset($request->context['store'])
        ? StoreDrop::fromArray($request->context['store'])
        : null,
    description: 'Active storefront metadata.',
    fields: ['name', 'currency', 'locale'],
    extraAllowedClasses: [StoreAddressDrop::class], // optional nested drops
);
```

Returning `null` from the resolver omits the variable from the template context for that request.

---

## 4. Passing Request Context to `RenderRequest`

Inside your `SectionRenderer` implementation, populate `RenderRequest::$context` with whatever data your `DropProvider` needs:

```php
new RenderRequest(
    channel: DocumentChannel::Web,
    mode: RenderMode::Editor,
    themeId: 'default',
    themeVersion: '2.0.0',
    themeDigest: $package->digest,
    themeFilesPath: resource_path('themes/default'),
    themeSettingsSchema: $package->settingsSchema,
    document: $document->draft_content,
    settings: $savedSettings,
    context: [
        'document_id' => $document->id,
        'title' => $document->title,
        'product' => $product?->only(['id', 'name', 'slug', 'formatted_price', 'checkout_url']),
    ],
    cspNonce: $cspNonce,
);
```

Then in any Liquid layout, section, or block template:

```liquid
<title>{{ document.title | default: workspace.name }}</title>

{% if product %}
  <a href="{{ product.checkout_url }}">
    Buy {{ product.name }} — {{ product.formatted_price }}
  </a>
{% endif %}
```

---

## 5. Inspecting the Combined Drop Catalog

Resolve `DropCatalog` from the container to export core + host-registered drops (for docs, autocomplete, or MCP tooling):

```php
$catalog = app(\PagekitStudio\Laravel\Liquid\Drops\DropCatalog::class)->toArray();
```
