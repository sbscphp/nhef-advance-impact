<?php

namespace App\Services\Research\Findings;

final class ExtractionSource
{
    /** `number` is the 1-based position shown to the officer as "Source N". */
    public function __construct(
        public readonly int $number,
        public readonly string $resultUuid,
        public readonly string $title,
        public readonly ?string $snippet,
        public readonly ?string $content,
    ) {}

    public function text(): string
    {
        return trim((string) ($this->content ?? $this->snippet ?? ''));
    }
}
