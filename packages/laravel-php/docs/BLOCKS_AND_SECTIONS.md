# Sections & Blocks Registration

The package enforces Shopify's **Section vs Block** separation cleanly via `BlockManifest` and Pagekit's `blockFilterFunction`:

| Kind | Where It Lives | Where It Can Be Added |
|---|---|---|
| **Section** (`section:<type>`) | `sections/<type>/` | Root of a region (`main`) only; cannot nest inside other sections/blocks (`rejects: ['section:*']`) |
| **Public Block** (`<type>`) | `blocks/<type>/` | Inside any section that declares `{ "type": "@theme" }` (or lists it explicitly) |
| **Private Block** (`_<type>`) | `blocks/_<type>/` | Only inside sections that explicitly list `{ "type": "_<type>" }` |
| **Static Chrome** (`header`, `footer`) | `sections/header/`, `sections/footer/` | Dedicated chrome regions outside `main`; cannot be duplicated or deleted |

## Registering Blocks Programmatically

In addition to theme files, host apps can register blocks via PHP or config.

### 1. Via `BlockDefinition` Builder (Config or Custom `BlockSource`)

```php
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockRegistry;

$definition = BlockDefinition::section('announcement')
    ->name('Announcement Bar')
    ->category('Marketing')
    ->channels(['web'])
    ->settings([
        ['id' => 'message', 'type' => 'text', 'label' => 'Message', 'default' => 'Free shipping today!'],
        ['id' => 'url', 'type' => 'url', 'label' => 'Link', 'default' => '#'],
    ])
    ->accepts(['button', 'badge'])
    ->build();
```

### 2. Custom `BlockSource`

Implement `PagekitStudio\Laravel\Blocks\Contracts\BlockSource` and register it with `BlockRegistry`:

```php
final class MyPluginBlockSource implements BlockSource
{
    public function id(): string { return 'my_plugin'; }
    public function fingerprint(BlockContext $context): string { return 'v1'; }
    public function definitions(BlockContext $context): iterable { /* ... */ }
}

app(BlockRegistry::class)->register(new MyPluginBlockSource);
```

### 3. Platform-Owned Dynamic Blocks

Implement `PagekitStudio\Laravel\Contracts\PlatformBlockRenderer` and register it with `PlatformBlockRegistry` to render server-owned fragments (e.g., checkout forms, lead forms, live feeds) while keeping them styled via theme CSS custom properties.

## Presets

Sections **must** include `presets` to appear in the editor's "+ Add section" picker:

```json
"presets": [
  {
    "name": "Hero",
    "settings": { "section_width": "page", "layout_direction": "column" },
    "blocks": [
      { "type": "heading", "settings": { "text": "Headline", "heading_tag": "h1" } },
      { "type": "button", "settings": { "label": "Get started", "url": "#" } }
    ]
  }
]
```
