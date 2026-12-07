<?php

namespace App\Services\ThirdParty\ResearchSearch;

use App\Support\UrlDomain;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ExaSearchProvider implements ResearchSearchProviderInterface
{
    public function name(): string
    {
        return 'exa';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.research.exa.api_key'));
    }

    public function search(string $query, int $maxResults): array
    {
        if (! $this->isConfigured()) {
            throw new ResearchSearchException('Exa is not configured.');
        }

        $response = Http::baseUrl((string) config('services.research.exa.base_url'))
            ->withHeaders(['x-api-key' => (string) config('services.research.exa.api_key')])
            ->timeout((int) config('services.research.timeout_seconds'))
            ->acceptJson()
            ->post('/search', [
                'query' => $query,
                'numResults' => $maxResults,
                'type' => 'auto',
                'contents' => [
                    'text' => ['maxCharacters' => (int) config('services.research.max_content_characters')],
                    'highlights' => ['numSentences' => 2, 'highlightsPerUrl' => 1],
                ],
            ]);

        if ($response->failed()) {
            throw new ResearchSearchException('Exa search failed with HTTP '.$response->status().'.');
        }

        return array_values(array_filter(array_map(
            function (mixed $item): ?ResearchSearchHit {
                if (! is_array($item) || blank($item['url'] ?? null)) {
                    return null;
                }

                $text = filled($item['text'] ?? null) ? (string) $item['text'] : null;
                $highlight = is_array($item['highlights'] ?? null) ? ($item['highlights'][0] ?? null) : null;

                return new ResearchSearchHit(
                    title: (string) ($item['title'] ?? $item['url']),
                    url: (string) $item['url'],
                    snippet: filled($highlight) ? (string) $highlight : ($text !== null ? Str::limit($text, 300) : null),
                    content: $text,
                    publishedAt: isset($item['publishedDate']) ? (string) $item['publishedDate'] : null,
                );
            },
            (array) $response->json('results', []),
        )));
    }

    public function fetch(string $url): ResearchSearchHit
    {
        if (! $this->isConfigured()) {
            throw new ResearchSearchException('Exa is not configured.');
        }

        $response = Http::baseUrl((string) config('services.research.exa.base_url'))
            ->withHeaders(['x-api-key' => (string) config('services.research.exa.api_key')])
            ->timeout((int) config('services.research.timeout_seconds'))
            ->acceptJson()
            ->post('/contents', [
                'urls' => [$url],
                'text' => ['maxCharacters' => (int) config('services.research.max_content_characters')],
            ]);

        if ($response->failed()) {
            throw new ResearchSearchException('Exa contents failed with HTTP '.$response->status().'.');
        }

        $content = $response->json('results.0.text');
        $content = filled($content) ? (string) $content : null;

        return new ResearchSearchHit(
            title: (string) ($response->json('results.0.title') ?: (UrlDomain::of($url) ?? $url)),
            url: $url,
            snippet: ResearchSearchHit::snippetFrom($content),
            content: $content,
            publishedAt: $response->json('results.0.publishedDate'),
        );
    }
}
