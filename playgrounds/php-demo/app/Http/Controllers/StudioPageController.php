<?php

namespace App\Http\Controllers;

use App\Models\StudioDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Services\PreviewService;

class StudioPageController extends Controller
{
    public function index(): RedirectResponse
    {
        $first = StudioDocument::query()->orderBy('id')->firstOrFail();

        return redirect()->route('studio.editor', ['document' => $first->id]);
    }

    public function show(StudioDocument $document): InertiaResponse
    {
        return Inertia::render('Studio/Editor', [
            'studio' => Studio::editor((string) $document->id)->toArray(),
        ]);
    }

    public function publicPreview(
        StudioDocument $document,
        TenantContext $tenant,
        PreviewService $preview,
    ): Response {
        return response($preview->renderLivePage($tenant, (string) $document->id), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
