# Configuration

## Package Registration via `*laravel.Registrar`

Following the official [Laravel Go package conventions](https://laravel.com/go/docs/main/packages), `packages/laravel-go` registers all integration hooks exclusively inside `Register(r *laravel.Registrar)`:

- **Routes & Middleware:** Studio API endpoints (`/manifest`, `/preview-frame`, `/render-sections`, `/state`, `/ops`, `/publish`, `/theme-settings`) with host authentication and tenant scoping.
- **Assets:** Serves the synced `preview-runtime.iife.js` bundled under `packages/laravel-go/assets/`.
- **Views & Migrations:** Registered through the registrar when enabled by the host app.

## Preview Runtime Sync

Whenever `packages/vue/src/preview/**` is updated in the monorepo, rebuild and sync the compiled runtime so `packages/laravel-go/assets/preview-runtime.iife.js` stays byte-identical across PHP, Go, and Rust:

```bash
bun run build:vue
bun run sync:preview
```

## Verification

Run Go static analysis and tests inside `packages/laravel-go`:

```bash
cd packages/laravel-go
go vet ./...
go test ./...
```
