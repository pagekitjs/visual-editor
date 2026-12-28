<?php

namespace PagekitStudio\Rendering;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Template;

/**
 * Caches parsed Liquid templates by `(themeDigest, templateKey)` so repeated
 * block and section instances are parsed once instead of on every render.
 */
final class TemplateCache
{
    /** @var array<string, Template> */
    private array $templates = [];

    public function parse(Environment $env, string $digest, string $key, string $source): Template
    {
        $cacheKey = $digest."\0".$key;

        return $this->templates[$cacheKey] ??= $env->parseString($source, $key);
    }

    public function flush(): void
    {
        $this->templates = [];
    }
}
