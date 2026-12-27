<?php

namespace App\Studio;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use Illuminate\Support\Facades\DB;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Contracts\PageRepository;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Exceptions\PagePatchException;

/**
 * Eloquent-backed `DocumentRepository` implementing optimistic concurrency (`base_version`),
 * server-side validation, atomic `PatchEngine` updates, and publishing.
 */
final class DemoDocumentRepository implements PageRepository
{
    public function __construct(
        private readonly PatchEngine $patchEngine,
        private readonly PageValidator $validator,
        private readonly DemoSectionSchemaRepository $schemaRepository,
    ) {}

    public function resolveBlockContext(TenantContext $tenant, string $pageId): BlockContext
    {
        $document = StudioDocument::query()->findOrFail($pageId);
        $themeSetting = StudioThemeSetting::query()->where('tenant_id', (string) $tenant->id())->first();

        return new BlockContext(
            tenantId: $tenant->id(),
            themeId: $themeSetting->theme_id ?? 'default',
            themeVersion: $themeSetting->theme_version ?? '2.0.0',
        );
    }

    public function getState(TenantContext $tenant, string $pageId): array
    {
        $document = StudioDocument::query()->findOrFail($pageId);

        return [
            'id' => $document->id,
            'title' => $document->title,
            'slug' => $document->slug,
            'status' => $document->status,
            'version' => $document->version,
            'draft_version' => $document->version,
            'content' => $document->draft_content,
            'draft_content' => $document->draft_content,
            'published_content' => $document->published_content,
            'updated_at' => $document->updated_at?->toIso8601String(),
        ];
    }

    public function applyOps(TenantContext $tenant, string $pageId, int $baseVersion, array $ops): array
    {
        return DB::transaction(function () use ($pageId, $baseVersion, $ops): array {
            /** @var StudioDocument $document */
            $document = StudioDocument::query()->lockForUpdate()->findOrFail($pageId);

            if ($document->version !== $baseVersion) {
                return [
                    'status' => 409,
                    'body' => [
                        'message' => 'Document version conflict.',
                        'current_version' => $document->version,
                        'draft_version' => $document->version,
                        'content' => $document->draft_content,
                    ],
                ];
            }

            try {
                $outcome = $this->patchEngine->apply($document->draft_content, $ops);
            } catch (PagePatchException $e) {
                return [
                    'status' => 422,
                    'body' => [
                        'message' => $e->getMessage(),
                        'issues' => [
                            [
                                'path' => 'ops',
                                'code' => 'patch_error',
                                'message' => $e->getMessage(),
                            ],
                        ],
                    ],
                ];
            }

            $validation = $this->validator->forDraft()->check(
                $outcome->content,
                '3.0.0',
                $this->schemaRepository->forThemeVersion('3.0.0'),
                $this->schemaRepository->blockSchemas(),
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

            $document->draft_content = $outcome->content;
            $document->version = $document->version + 1;
            $document->save();

            return [
                'status' => 200,
                'body' => [
                    'version' => $document->version,
                    'draft_version' => $document->version,
                    'version_number' => $document->version,
                    'content' => $document->draft_content,
                    'applied_ops' => $outcome->appliedOps,
                    'inverse_ops' => $outcome->inverseOps,
                    'warnings' => $validation->warningsToArray(),
                ],
            ];
        });
    }

    public function publish(TenantContext $tenant, string $pageId): array
    {
        /** @var StudioDocument $document */
        $document = StudioDocument::query()->findOrFail($pageId);

        $publishedAt = now();
        $document->published_content = $document->draft_content;
        $document->status = 'published';
        $document->published_at = $publishedAt;
        $document->save();

        return [
            'id' => $document->id,
            'status' => $document->status,
            'version' => $document->version,
            'published_at' => $publishedAt->toIso8601String(),
        ];
    }
}
