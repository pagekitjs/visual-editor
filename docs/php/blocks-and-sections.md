# Blocks, Sections, Regions & Dynamic Sources

Pagekit Studio enforces a clean **Layout → Regions & Templates → Sections → Reusable / Nested / Static Blocks** architecture powered by **sandboxed Shopify Liquid** and `spec/` JSON Schemas.

| Kind | Where It Lives | Where It Can Be Added |
|---|---|---|
| **Region** (`regions/<id>.json`) | `regions/<id>.json` | Rendered in layouts via `{% region '<id>' %}`; holds multiple user-managed sections (e.g., `announcement_bar` + `header`) |
| **Section** (`section:<type>`) | `sections/<type>/` | Root of any matching region (`main`, `header`, `footer`, etc., governed by `enabled_on` / `disabled_on`); cannot nest inside sections/blocks (`rejects: ['section:*']`) |
| **Public Block** (`<type>`) | `blocks/<type>/` | Inside any section or container block declaring `{ "type": "@theme" }` (or listing it explicitly) |
| **Container Block** (`<type>`) | `blocks/<type>/` | A block that declares `blocks` / `accepts` and renders child blocks via `{% content_for 'blocks' %}` (or `{% blocks %}`), up to 8 levels deep |
| **Private Block** (`_<type>`) | `blocks/_<type>/` | Only inside sections or container blocks that explicitly list `{ "type": "_<type>" }` |
| **Static Block** | Any `blocks/<type>/` | Placed by the theme developer via `{% content_for 'block', type: '<type>', id: '<id>' %}` — fixed position, settings remain editable in the studio |

## Schema-Driven Icons & Previews

Icons, descriptions, categories, `preview_image`, and `preview` settings are declared directly in `schema.json` (and on `presets[]`) — nothing is hardcoded in `@pagekitjs/visual-studio`:

```json
{
  "type": "button",
  "name": "Button",
  "description": "Call-to-action button",
  "icon": "<svg viewBox=\"0 0 24 24\">...</svg>",
  "category": "Content",
  "preview_image": "assets/previews/button.png",
  "preview": {
    "settings": { "label": "Get Started", "style": "primary" }
  },
  "settings": [ ... ]
}
```

## Nested Container Blocks

Any block in `blocks/<type>/` becomes a container block by declaring `blocks` (or `accepts`) in `schema.json` and rendering `{% content_for 'blocks' %}` in `web.liquid`:

```liquid
<div class="yp-group" {{ block.editor_attributes }}>
  {% content_for 'blocks' %}
</div>
```

## Static Blocks (Shopify-Idiomatic)

Any block can be placed statically in a section or container template without creating a separate block class:

```liquid
{% content_for 'block', type: 'heading', id: 'hero_title' %}
```

Users can edit the block's settings and toggle visibility, but cannot move or delete it.

## Dynamic Sources (`@path.to.value`)

Settings can bind declaratively to whitelisted `DropRegistry` drops, `theme`, or parent-shared `provides` context:

```json
{
  "text": "@page.title",
  "handle": "@@pagekit"
}
```

Leading `@@` unescapes to a literal `@`. Host apps and themes can scope drops to specific themes or templates:

```php
$dropRegistry->define(
    name: 'course',
    dropClass: CourseDrop::class,
    resolver: fn (RenderRequest $req) => $req->context['course'] ?? null,
    description: 'Active course details',
    fields: ['title', 'price'],
    themes: ['academy'],
    templates: ['course-sales'],
);
```

## Fluent PHP Block Registration (Optional)

In addition to declarative Liquid theme files, host apps and plugins can register blocks fluently in PHP:

```php
use PagekitStudio\Blocks\BlockDefinition;

$definition = BlockDefinition::section('announcement_bar')
    ->name('Announcement Bar')
    ->description('Top promotional banner')
    ->icon('<svg viewBox="0 0 24 24">...</svg>')
    ->category('Marketing')
    ->previewSettings(['message' => 'Free shipping today!'])
    ->settings([
        ['id' => 'message', 'type' => 'text', 'label' => 'Message', 'default' => 'Free shipping today!'],
    ])
    ->accepts(['button', 'badge'])
    ->build();
```
