<?php

namespace PagekitStudio\Laravel\Data;

readonly class ThemeLintIssue
{
    public function __construct(
        public string $severity,
        public string $file,
        public string $rule,
        public string $message,
    ) {}

    /**
     * @return array{severity: string, file: string, rule: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity,
            'file' => $this->file,
            'rule' => $this->rule,
            'message' => $this->message,
        ];
    }
}
