# pagekit-studio/laravel-php

[Laravel PHP](https://laravel.com/php) integration package for Pagekit Studio.

## Install

```bash
composer require pagekit-studio/laravel-php
```

`StudioServiceProvider` is auto-discovered via `composer.json`. Publish config and assets with:

```bash
php artisan vendor:publish --tag=pagekit-studio-config
php artisan vendor:publish --tag=pagekit-studio-assets
```

## Documentation

Full documentation for `pagekit-studio/laravel-php` lives in the unified documentation site under [`docs/php/`](../../docs/php/installation.md).

## Publishing note

Composer/Packagist does not install directly from a monorepo subdirectory. Use `.github/workflows/split-laravel.yml` to mirror `packages/laravel-php/` to a read-only repository when publishing.
