<?php

namespace App\Studio;

use App\Models\StudioDocument;
use Closure;
use Illuminate\Support\Facades\DB;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\StoredPage;

/**
 * Thin Eloquent persistence port for Studio pages.
 *
 * Optimistic concurrency, patch application, and validation are owned by
 * `PagekitStudio\Services\PageService`.
 */
final class EloquentPageStore implements PageStore
{
    public function find(TenantContext $tenant, string $id): ?StoredPage
    {
        $document = StudioDocument::query()->find($id);

        return $document instanceof StudioDocument ? $this->toStoredPage($document) : null;
    }

    public function list(TenantContext $tenant): array
    {
        return array_values(
            StudioDocument::query()
                ->orderBy('title')
                ->get()
                ->map(fn (StudioDocument $doc): StoredPage => $this->toStoredPage($doc))
                ->all(),
        );
    }

    public function transaction(TenantContext $tenant, string $id, Closure $callback): mixed
    {
        return DB::transaction(function () use ($id, $callback): mixed {
            $document = StudioDocument::query()->lockForUpdate()->find($id);

            return $callback($document instanceof StudioDocument ? $this->toStoredPage($document) : null);
        });
    }

    public function saveDraft(TenantContext $tenant, string $id, array $content, int $expectedVersion): StoredPage
    {
        /** @var StudioDocument $document */
        $document = StudioDocument::query()->findOrFail($id);
        $document->draft_content = $content;
        $document->version = $expectedVersion + 1;
        $document->save();

        return $this->toStoredPage($document);
    }

    public function publish(TenantContext $tenant, string $id): StoredPage
    {
        /** @var StudioDocument $document */
        $document = StudioDocument::query()->findOrFail($id);
        $document->published_content = $document->draft_content;
        $document->status = 'published';
        $document->published_at = now();
        $document->save();

        return $this->toStoredPage($document);
    }

    private function toStoredPage(StudioDocument $document): StoredPage
    {
        return new StoredPage(
            id: (string) $document->id,
            title: $document->title,
            slug: $document->slug,
            status: $document->status,
            version: $document->version,
            draftContent: $document->draft_content,
            publishedContent: $document->published_content,
            updatedAt: $document->updated_at?->toIso8601String(),
            publicUrl: route('studio.public-page', ['document' => $document->slug]),
            editUrl: route('studio.editor', ['document' => $document->id]),
        );
    }
}
