## Summary

<!-- Describe what changed and why. -->

## Packages Touched

- [ ] `spec/`
- [ ] `packages/vue` (`@pagekitjs/visual-studio`)
- [ ] `packages/laravel-php` (`pagekitjs/studio-php`)
- [ ] `packages/laravel-go`
- [ ] `packages/laravel-rust`
- [ ] `docs/`
- [ ] `.github/` / tooling

## Checklist (Enforced by [CONTRIBUTING.md](../CONTRIBUTING.md))

- [ ] Followed contract-first parity (`spec/` updated if wire format changed)
- [ ] Ran `bun run sync:preview` if `packages/vue/src/preview/**` changed
- [ ] Added a changeset (`bun run changeset`) for user-facing `@pagekitjs/visual-studio` changes
- [ ] Updated `docs/` if public APIs, config, or schemas changed
- [ ] Ran all relevant tests, typechecks, and builds for touched packages

## Verification

<!-- Paste the verification commands run and their results. -->
