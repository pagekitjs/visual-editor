# Pagekit Studio for Laravel Go

[Laravel Go](https://laravel.com/go) integration package built on [`github.com/laravel/go-framework`](https://github.com/laravel/go-framework).

Docs: https://laravel.com/go/docs/main/packages

## Install

```bash
go get github.com/pagekit-studio/pagekit-studio/packages/laravel-go
```

Register `studio.New()` in your application's `bootstrap/app.go` under `laravel.Options.Packages`:

```go
laravel.Options{
    Packages: []laravel.Package{
        studio.New(),
    },
}
```

## Release tagging

Tag releases inside the monorepo as:

```bash
git tag packages/laravel-go/v0.1.0
```
