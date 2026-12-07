<?php

namespace App\Services\Research\Findings;

use App\Enums\ResearchFindingFieldEnum;
use App\Models\Research;

interface ResearchFindingExtractorInterface
{
    /**
     * The finding fields this extractor can fill; it must never return findings for any other field.
     *
     * @return list<ResearchFindingFieldEnum>
     */
    public function supportedFields(): array;

    /**
     * Labels of the fields a single page looks able to fill, for the "Potential fields" line on a result card.
     *
     * @return list<string>
     */
    public function potentialFields(Research $research, ?string $text): array;

    /**
     * @param  list<ExtractionSource>  $sources
     */
    public function extract(Research $research, array $sources): ExtractionOutcome;
}
