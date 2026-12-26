<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $title
 * @property string $slug
 * @property string $kind
 * @property string $channel
 * @property string $layout
 * @property string $status
 * @property int $version
 * @property array<string, mixed> $draft_content
 * @property array<string, mixed>|null $published_content
 * @property CarbonInterface|null $published_at
 */
class StudioDocument extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = [
        'id',
        'title',
        'slug',
        'kind',
        'channel',
        'layout',
        'status',
        'version',
        'draft_content',
        'published_content',
        'published_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'draft_content' => 'array',
            'published_content' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
