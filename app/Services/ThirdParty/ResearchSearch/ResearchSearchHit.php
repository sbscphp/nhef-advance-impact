<?php

namespace App\Services\ThirdParty\ResearchSearch;

use Illuminate\Support\Str;

final class ResearchSearchHit
{
    /**
     * `content` is the page text when the provider could retrieve it, and null when the page was
     * blocked or sign-in only, which the UI shows as "Source not retrieved".
     */
    public function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly ?string $snippet,
        public readonly ?string $content,
        public readonly ?string $publishedAt = null,
    ) {}

    /** A directly fetched page has no search extract; its first real sentence stands in, skipping menu and heading lines. */
    public static function snippetFrom(?string $content): ?string
    {
        if (blank($content)) {
            return null;
        }

        foreach (preg_split('/\R+|(?<=[.!?])\s+/u', (string) $content) ?: [] as $line) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if (str_word_count($line) >= 8 && preg_match('/[.!?]["\')\]]?$/u', $line) === 1) {
                return Str::limit($line, 300);
            }
        }

        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $content)), 300);
    }
}
