<?php

namespace App\Services\ThirdParty\ResearchSearch;

interface ResearchSearchProviderInterface
{
    /** Stored on each run so a result set can always be traced back to the service that produced it. */
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @return list<ResearchSearchHit>
     *
     * @throws ResearchSearchException
     */
    public function search(string $query, int $maxResults): array;

    /**
     * Reads one supplied page directly; the hit's content is null when the page is blocked, sign-in only or unreachable.
     *
     * @throws ResearchSearchException
     */
    public function fetch(string $url): ResearchSearchHit;
}
