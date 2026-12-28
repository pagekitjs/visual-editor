<?php

namespace PagekitStudio\Services;

use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeResolver;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Enums\ValidationMode;
use PagekitStudio\Exceptions\PagePatchException;
use PagekitStudio\Exceptions\PageValidationException;
use PagekitStudio\Pages\PageSanitizer;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Support\StudioOptions;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;
use RuntimeException;

/**
 * Package-owned orchestration service for page state, optimistic patch updates,
 * draft validation, and publishing.
 *
 * Host applications only implement `PageStore` (persistence + row locking).
 */
final class PageService
{
    public function __construct(
        private readonly PageStore $pages,
        private readonly ThemeResolver $themes,
        private readonly PatchEngine $patchEngine,
        private readonly PageValidator $validator,
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeCompiler $compiler,
        private readonly ThemeStorage $storage,
        private readonly ?PageSanitizer $sanitizer = null,
        private readonly StudioOptions $options = new StudioOptions,
    ) {}

    public function resolveBlockContext(TenantContext $tenant, string $pageId): BlockContext
    {
        $active = $this->themes->resolve($tenant, $pageId);

        return new BlockContext(
            tenantId: $tenant->id(),
            themeId: $active->themeId,
            themeVersion: $active->version,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function state(TenantContext $tenant, string $pageId): array
    {
        $page = $this->pages->find($tenant, $pageId);

        if ($page === null) {
            throw new RuntimeException("Page '{$pageId}' not found.");
        }

        return $page->toStateArray();
    }

    /**
     * Atomically apply patch ops under a `PageStore` transaction with optimistic
     * concurrency (`base_version`) and Draft-mode validation (security & structural errors only).
     *
     * @param  array<int, array<string, mixed>>  $ops
     * @return array{status: int, body: array<string, mixed>}
     */
    public function applyOps(
        TenantContext $tenant,
        string $pageId,
        int $baseVersion,
        array $ops,
    ): array {
        return $this->pages->transaction($tenant, $pageId, function (?StoredPage $page) use ($tenant, $pageId, $baseVersion, $ops): array {
            if ($page === null) {
                return [
                    'status' => 404,
                    'body' => ['message' => "Page '{$pageId}' not found."],
                ];
            }

            if ($page->version !== $baseVersion) {
                return [
                    'status' => 409,
                    'body' => [
                        'message' => 'Document version conflict.',
                        'current_version' => $page->version,
                        'draft_version' => $page->version,
                        'content' => $page->draftContent,
                    ],
                ];
            }

            try {
                $outcome = $this->patchEngine->apply($page->draftContent, $ops);
            } catch (PagePatchException $e) {
                return [
                    'status' => 422,
                    'body' => [
                        'message' => $e->getMessage(),
                        'issues' => [
                            [
                                'path' => 'ops',
                                'rule' => 'patch_error',
                                'message' => $e->getMessage(),
                            ],
                        ],
                    ],
                ];
            }

            $contentToSave = $outcome->content;
            $warnings = [];
            $mode = $this->options->draftValidationMode;

            if ($mode === ValidationMode::Sanitize) {
                [$sectionSchemas, $blockSchemas] = $this->compiledSchemasFor($tenant, $pageId);

                if ($this->sanitizer !== null) {
                    $sanitized = $this->sanitizer->sanitize($contentToSave, $sectionSchemas, $blockSchemas);
                    $contentToSave = $sanitized['content'];
                    $warnings = array_map(
                        static fn ($issue): array => $issue->toArray(),
                        $sanitized['warnings'],
                    );
                }
            } elseif ($mode === ValidationMode::Draft || $mode === ValidationMode::Strict) {
                [$sectionSchemas, $blockSchemas] = $this->compiledSchemasFor($tenant, $pageId);

                $validation = $this->validator->check(
                    $contentToSave,
                    $sectionSchemas,
                    $blockSchemas,
                    $mode,
                );

                if ($validation->fails()) {
                    return [
                        'status' => 422,
                        'body' => [
                            'message' => 'Document validation failed.',
                            'issues' => $validation->errorsToArray(),
                        ],
                    ];
                }

                $warnings = $validation->warningsToArray();
            }

            $saved = $this->pages->saveDraft($tenant, $pageId, $contentToSave, $baseVersion);

            return [
                'status' => 200,
                'body' => [
                    'version' => $saved->version,
                    'draft_version' => $saved->version,
                    'version_number' => $saved->version,
                    'content' => $saved->draftContent,
                    'applied_ops' => $outcome->appliedOps,
                    'inverse_ops' => $outcome->inverseOps,
                    'warnings' => $warnings,
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function publish(TenantContext $tenant, string $pageId): array
    {
        $publishMode = $this->options->publishValidationMode;

        if ($publishMode === ValidationMode::Draft || $publishMode === ValidationMode::Strict) {
            $page = $this->pages->find($tenant, $pageId);

            if ($page === null) {
                throw new RuntimeException("Page '{$pageId}' not found.");
            }

            [$sectionSchemas, $blockSchemas] = $this->compiledSchemasFor($tenant, $pageId);
            $validation = $this->validator->check($page->draftContent, $sectionSchemas, $blockSchemas, $publishMode);

            if ($validation->fails()) {
                throw new PageValidationException($validation->errors);
            }
        }

        $published = $this->pages->publish($tenant, $pageId);

        return [
            'id' => $published->id,
            'status' => $published->status,
            'version' => $published->version,
            'published_at' => $published->updatedAt,
        ];
    }

    /**
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>}
     */
    private function compiledSchemasFor(TenantContext $tenant, string $pageId): array
    {
        try {
            $active = $this->themes->resolve($tenant, $pageId);
            $package = $this->packageLoader->loadFromLocator($active->filesPath, $this->storage);
            $compiled = $this->compiler->compile($package);

            return [$compiled->sectionSchemas(), $compiled->blockSchemas()];
        } catch (\Throwable) {
            return [[], []];
        }
    }
}
