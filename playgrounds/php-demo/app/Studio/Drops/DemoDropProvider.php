<?php

namespace App\Studio\Drops;

use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Liquid\Contracts\DropProvider;

/**
 * Registers the demo application's custom Liquid drops (`workspace`, `document`,
 * `product`, `member`) with Pagekit Studio's sandboxed Liquid engine.
 */
class DemoDropProvider implements DropProvider
{
    public function resolve(RenderRequest $request): array
    {
        $workspaceData = is_array($request->context['workspace'] ?? null)
            ? $request->context['workspace']
            : [
                'id' => 'demo',
                'name' => 'Pagekit Studio Demo',
                'slug' => 'demo',
                'currency' => 'USD',
                'timezone' => 'UTC',
            ];

        $drops = [
            'workspace' => WorkspaceDrop::fromArray($workspaceData),
            'document' => new DocumentDrop(
                id: is_string($request->context['document_id'] ?? null) ? $request->context['document_id'] : '',
                title: is_string($request->context['title'] ?? null) ? $request->context['title'] : '',
                kind: is_string($request->context['kind'] ?? null) ? $request->context['kind'] : 'page',
                channel: is_string($request->context['channel'] ?? null) ? $request->context['channel'] : 'web',
                layout: is_string($request->page['layout'] ?? null) ? $request->page['layout'] : 'page',
            ),
        ];

        if (is_array($request->context['product'] ?? null)) {
            $drops['product'] = ProductDrop::fromArray($request->context['product']);
        }

        if (is_array($request->context['member'] ?? null)) {
            $drops['member'] = MemberDrop::fromArray($request->context['member']);
        }

        return $drops;
    }

    public function allowedClasses(): array
    {
        return [
            WorkspaceDrop::class,
            DocumentDrop::class,
            ProductDrop::class,
            MemberDrop::class,
        ];
    }

    public function describe(): array
    {
        return [
            'workspace' => [
                'description' => 'Read-only demo workspace brand metadata.',
                'fields' => ['id', 'name', 'slug', 'currency', 'timezone'],
            ],
            'document' => [
                'description' => 'Current document metadata.',
                'fields' => ['id', 'title', 'kind', 'channel', 'layout'],
            ],
            'product' => [
                'description' => 'Attached or referenced demo product (when present in context).',
                'fields' => ['id', 'name', 'slug', 'description', 'price_cents', 'currency', 'formatted_price', 'checkout_url'],
            ],
            'member' => [
                'description' => 'Authenticated member (when present in context).',
                'fields' => ['id', 'name', 'first_name', 'email'],
            ],
        ];
    }
}
