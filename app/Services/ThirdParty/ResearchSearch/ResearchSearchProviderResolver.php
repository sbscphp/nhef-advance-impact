<?php

namespace App\Services\ThirdParty\ResearchSearch;

use Illuminate\Contracts\Container\Container;

/** Picks the search service named by RESEARCH_SEARCH_PROVIDER; add a provider by implementing the interface and listing it here. */
class ResearchSearchProviderResolver
{
    /** @var array<string, class-string<ResearchSearchProviderInterface>> */
    private const PROVIDERS = [
        'tavily' => TavilySearchProvider::class,
        'exa' => ExaSearchProvider::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function resolve(): ResearchSearchProviderInterface
    {
        $name = strtolower(trim((string) config('services.research.search_provider')));
        $class = self::PROVIDERS[$name] ?? null;

        if ($class === null) {
            throw new ResearchSearchException('Unknown research search provider "'.$name.'".');
        }

        return $this->container->make($class);
    }

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        return array_keys(self::PROVIDERS);
    }
}
