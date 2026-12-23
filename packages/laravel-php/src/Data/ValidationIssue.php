<?php

namespace PagekitStudio\Laravel\Data;

readonly class ValidationIssue
{
    /**
     * @param  array<int, mixed>|null  $allowedValues
     */
    public function __construct(
        public string $path,
        public string $rule,
        public string $message,
        public ?array $allowedValues = null,
        public ?string $suggestion = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = [
            'path' => $this->path,
            'rule' => $this->rule,
            'message' => $this->message,
        ];

        if ($this->allowedValues !== null) {
            $payload['allowed_values'] = $this->allowedValues;
        }

        if ($this->suggestion !== null) {
            $payload['suggestion'] = $this->suggestion;
        }

        return $payload;
    }
}
