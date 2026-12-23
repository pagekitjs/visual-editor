<?php

namespace PagekitStudio\Laravel\Liquid;

use Keepsuit\Liquid\Contracts\LiquidFileSystem;
use Keepsuit\Liquid\Exceptions\FileSystemException;

class ThemeFileSystem implements LiquidFileSystem
{
    /**
     * @param  array<string, string>  $files  Map of relative theme paths to contents
     */
    public function __construct(
        private readonly array $files,
    ) {}

    public function readTemplateFile(string $templateName): string
    {
        $sanitized = ltrim(str_replace('\\', '/', $templateName), '/');

        if (str_contains($sanitized, '..') || preg_match('/^[a-zA-Z0-9_\/-]+$/', $sanitized) !== 1) {
            throw new FileSystemException("Illegal snippet name '{$templateName}'.");
        }

        $candidates = [
            "snippets/{$sanitized}.liquid",
            "{$sanitized}.liquid",
        ];

        foreach ($candidates as $path) {
            if (array_key_exists($path, $this->files)) {
                return $this->files[$path];
            }
        }

        throw new FileSystemException("Theme snippet '{$templateName}' not found.");
    }
}
