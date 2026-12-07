<?php

namespace App\Services\Research\Findings;

use App\Enums\ResearchFindingFieldEnum;

final class ExtractedFinding
{
    /** A null value means the page raised the field but gave no usable value, so the officer has to verify it. */
    public function __construct(
        public readonly ResearchFindingFieldEnum $field,
        public readonly ?string $value,
        public readonly ?string $evidence,
        public readonly string $resultUuid,
        public readonly bool $hasConflict = false,
    ) {}

    public function withConflict(): self
    {
        return new self($this->field, $this->value, $this->evidence, $this->resultUuid, true);
    }
}
