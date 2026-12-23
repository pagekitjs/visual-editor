<?php

namespace PagekitStudio\Laravel\Blocks;

final readonly class ManifestIssue
{
    public function __construct(
        public string $blockType,
        public string $code,
        public string $message,
        public string $severity = 'warning',
    ) {}

    /**
     * @return array{block_type: string, code: string, message: string, severity: string}
     */
    public function toArray(): array
    {
        return [
            'block_type' => $this->blockType,
            'code' => $this->code,
            'message' => $this->message,
            'severity' => $this->severity,
        ];
    }
}
