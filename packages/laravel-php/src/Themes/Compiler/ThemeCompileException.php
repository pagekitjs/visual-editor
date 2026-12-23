<?php

namespace PagekitStudio\Laravel\Themes\Compiler;

use RuntimeException;

class ThemeCompileException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $sourceFile = '',
        public readonly string $rule = 'compile_error',
    ) {
        parent::__construct($sourceFile !== '' ? "[{$sourceFile}] {$message}" : $message);
    }
}
