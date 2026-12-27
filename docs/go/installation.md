# Installation

## Meet Pagekit Studio for Laravel Go

::: warning Preview Status
Pagekit Studio for Laravel Go (`packages/laravel-go`) is currently in early preview. Releases before `1.0` may include breaking changes to APIs and configuration. All document, patch-op, and manifest contracts strictly follow the shared `spec/` JSON Schemas.
:::

Pagekit Studio for Laravel Go integrates with [`github.com/laravel/go-framework`](https://laravel.com/go/docs/main/packages) as a standard `laravel.Package`, registering routes, middleware, views, assets, migrations, and commands through `*laravel.Registrar`.

## Installing the Package

Add the module to your Laravel Go project:

```bash
go get github.com/pagekit-studio/pagekit-studio/packages/laravel-go
```

## Registering the Package

Register `studio.New()` in your application's `bootstrap/app.go` under `laravel.Options.Packages`:

```go
package bootstrap

import (
    "github.com/laravel/go-framework/laravel"
    studio "github.com/pagekit-studio/pagekit-studio/packages/laravel-go"
)

func App() *laravel.Application {
    return laravel.New(laravel.Options{
        Packages: []laravel.Package{
            studio.New(),
        },
    })
}
```

## Frontend Studio (`@pagekitjs/visual-studio`)

Install the Vue 3 visual editor package in your frontend workspace:

```bash
npm install @pagekitjs/visual-studio
```

See the [Vue Studio Overview](/vue/overview) for mounting `<PagekitStudio>` and configuring `createHttpBridge`.

## Release Tagging

Inside the monorepo, Go module releases are tagged using the subdirectory tag convention:

```bash
git tag packages/laravel-go/v0.1.0
```
