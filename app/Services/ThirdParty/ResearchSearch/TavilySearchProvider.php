<?php

namespace App\Services\ThirdParty\ResearchSearch;

use App\Support\UrlDomain;
use Illuminate\Support\Facades\Http;

class TavilySearchProvider implements ResearchSearchProviderInterface
{
    public function name(): string
    {
        return 'tavily';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.research.tavily.api_key'));
    }

    public function search(string $query, int $maxResults): array
    {
        if (! $this->isConfigured()) {
            throw new ResearchSearchException('Tavily is not configured.');
        }

        $response = Http::baseUrl((string) config('services.research.tavily.base_url'))
            ->withToken((string) config('services.research.tavily.api_key'))
            ->timeout((int) config('services.research.timeout_seconds'))
            ->acceptJson()
            ->post('/search', [
                'query' => $query,
                'max_results' => $maxResults,
                'search_depth' => (string) config('services.research.tavily.search_depth'),
                'include_raw_content' => 'text',
                'include_answer' => false,
            ]);

        if ($response->failed()) {
            throw new ResearchSearchException('Tavily search failed with HTTP '.$response->status().'.');
        }

        return array_values(array_filter(array_map(
            fn (mixed $item): ?ResearchSearchHit => is_array($item) && filled($item['url'] ?? null)
                ? new ResearchSearchHit(
                    title: (string) ($item['title'] ?? $item['url']),
                    url: (string) $item['url'],
                    snippet: isset($item['content']) ? (string) $item['content'] : null,
                    content: filled($item['raw_content'] ?? null) ? (string) $item['raw_content'] : null,
                    publishedAt: isset($item['published_date']) ? (string) $item['published_date'] : null,
                )
                : null,
            (array) $response->json('results', []),
        )));
    }

    public function fetch(string $url): ResearchSearchHit
    {
        if (! $this->isConfigured()) {
            throw new ResearchSearchException('Tavily is not configured.');
        }

        $response = Http::baseUrl((string) config('services.research.tavily.base_url'))
            ->withToken((string) config('services.research.tavily.api_key'))
            ->timeout((int) config('services.research.timeout_seconds'))
            ->acceptJson()
            ->post('/extract', [
                'urls' => [$url],
                'extract_depth' => 'basic',
                'format' => 'text',
            ]);

        if ($response->failed()) {
            throw new ResearchSearchException('Tavily extract failed with HTTP '.$response->status().'.');
        }

        $content = $response->json('results.0.raw_content');
        $content = filled($content) ? (string) $content : null;

        return new ResearchSearchHit(
            title: (string) ($response->json('results.0.title') ?: (UrlDomain::of($url) ?? $url)),
            url: $url,
            snippet: ResearchSearchHit::snippetFrom($content),
            content: $content,
        );
    }
}
