<?php

namespace PagekitStudio\Assets;

use Closure;
use PagekitStudio\Assets\Contracts\AssetContributor;
use PagekitStudio\Data\RenderRequest;

/**
 * Registry of host and plugin `AssetContributor` instances collected during rendering.
 */
final class AssetContributorRegistry
{
    /** @var list<AssetContributor> */
    private array $contributors = [];

    public function register(AssetContributor $contributor): void
    {
        $this->contributors[] = $contributor;
    }

    /**
     * Convenience helper for registering an inline closure contributor.
     *
     * @param  Closure(RenderRequest): Assets  $resolver
     */
    public function define(Closure $resolver): void
    {
        $this->register(new class($resolver) implements AssetContributor
        {
            /** @param Closure(RenderRequest): Assets $resolver */
            public function __construct(private readonly Closure $resolver) {}

            public function assets(RenderRequest $request): Assets
            {
                return ($this->resolver)($request);
            }
        });
    }

    /**
     * @return list<AssetContributor>
     */
    public function all(): array
    {
        return $this->contributors;
    }

    public function collectFor(RenderRequest $request): Assets
    {
        $combined = Assets::empty();

        foreach ($this->contributors as $contributor) {
            $combined = $combined->merge($contributor->assets($request));
        }

        return $combined;
    }
}
