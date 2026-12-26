<?php

namespace App\Studio;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use Illuminate\Support\Facades\DB;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Contracts\DocumentRepository;
use PagekitStudio\Laravel\Contracts\TenantContext;
use PagekitStudio\Laravel\Documents\DocumentValidator;
use PagekitStudio\Laravel\Documents\PatchEngine;
use PagekitStudio\Laravel\Exceptions\DocumentPatchException;

/**
 * Eloquent-backed `DocumentRepository` implementing optimistic concurrency (`base_version`),
 * server-side validation, atomic `PatchEngine` updates, and publishing.
 */
final class DemoDocumentRepository implements DocumentRepository
{
    public function __construct(
        private readonly PatchEngine $patchEngine,
        private readonly DocumentValidator $validator,
    ) {}

    public function resolveBlockContext(TenantContext $tenant, string $documentId): BlockContext
    {
        $document = StudioDocument::query()->findOrFail($documentId);
        $themeSetting = StudioThemeSetting::query()->where('tenant_id', (string) $tenant->id())->first();

        return new BlockContext(
            tenantId: $tenant->id(),
            themeVersionId: $themeSetting->theme_version ?? '2.0.0',
            channel: $document->channel,
            documentKind: $document->kind,
            themeId: $themeSetting->theme_id ?? 'default',
        );
    }

    public function getState(TenantContext $tenant, string $documentId): array
    {
        $document = StudioDocument::query()->findOrFail($documentId);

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

    public function applyOps(TenantContext $tenant, string $documentId, int $baseVersion, array $ops): array
    {
        return DB::transaction(function () use ($documentId, $baseVersion, $ops): array {
            /** @var StudioDocument $document */
            $document = StudioDocument::query()->lockForUpdate()->findOrFail($documentId);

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
            } catch (DocumentPatchException $e) {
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

            $issues = $this->validator->validate($outcome->content, '2.0.0');

            if ($issues !== []) {
                return [
                    'status' => 422,
                    'body' => [
                        'message' => 'Document validation failed.',
                        'issues' => array_map(
                            static fn ($issue): array => [
                                'path' => $issue->path,
                                'message' => $issue->message,
                            ],
                            $issues,
                        ),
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
                ],
            ];
        });
    }

    public function publish(TenantContext $tenant, string $documentId): array
    {
        /** @var StudioDocument $document */
        $document = StudioDocument::query()->findOrFail($documentId);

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
