<?php

namespace PagekitStudio\Data;

/**
 * Immutable persistence record returned by `PageStore`.
 */
final readonly class StoredPage
{
    /**
     * @param  array<string, mixed>  $draftContent
     * @param  array<string, mixed>|null  $publishedContent
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public string $status,
        public int $version,
        public array $draftContent,
        public ?array $publishedContent = null,
        public ?string $updatedAt = null,
        public ?string $publicUrl = null,
        public ?string $editUrl = null,
        public array $meta = [],
    ) {}

    /**
     * Serialise into the Studio `/state` API payload.
     *
     * @return array<string, mixed>
     */
    public function toStateArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->title,
            'title' => $this->title,
            'slug' => $this->slug,
            'status' => $this->status,
            'version' => $this->version,
            'draft_version' => $this->version,
            'version_number' => $this->version,
            'content' => $this->draftContent,
            'draft_content' => $this->draftContent,
            'published_content' => $this->publishedContent,
            'updated_at' => $this->updatedAt,
            'public_url' => $this->publicUrl,
        ];
    }
}
