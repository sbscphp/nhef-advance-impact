<?php

namespace App\Services\Research\Findings;

final class ExtractionOutcome
{
    /**
     * @param  list<ExtractedFinding>  $findings
     * @param  list<array{text: string, sources: list<int>}>  $summary
     */
    public function __construct(
        public readonly array $findings,
        public readonly array $summary,
    ) {}
}
