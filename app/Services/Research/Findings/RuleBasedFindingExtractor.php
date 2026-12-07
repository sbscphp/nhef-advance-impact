<?php

namespace App\Services\Research\Findings;

use App\Enums\ResearchFindingFieldEnum;
use App\Models\Research;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Extracts only what a page states verbatim (dates, amounts, emails, place and focus-area terms),
 * each with the sentence it came from. It never infers values, so unknown fields stay unknown.
 */
class RuleBasedFindingExtractor implements ResearchFindingExtractorInterface
{
    private const DEADLINE_PATTERN = '/\b(deadline|closing date|closes on|close on|due date|apply by|applications? (?:are |is )?due|submission date|submit by)\b/i';

    private const FUNDING_CONTEXT_PATTERN = '/\b(grants?|awards?|fund(?:s|ing|ed)?|up to|support|donat\w*|scholarships?)\b/i';

    private const AMOUNT_PATTERN = '/(?:US\$|\$|USD\s?|NGN\s?|₦|£|GBP\s?|€|EUR\s?)\d{1,3}(?:,\d{3})+(?:\.\d+)?(?:\s?(?:million|billion|m|k)\b)?|(?:US\$|\$|USD\s?|NGN\s?|₦|£|GBP\s?|€|EUR\s?)\d+(?:\.\d+)?\s?(?:million|billion|m|k)\b|(?:US\$|\$|₦|£|€)\d{3,}/i';

    private const SINGLE_VALUE_FIELDS = [
        ResearchFindingFieldEnum::APPLICATION_DEADLINE,
        ResearchFindingFieldEnum::FUNDING_AMOUNT,
        ResearchFindingFieldEnum::CONTACT_EMAIL,
    ];

    private const ABBREVIATIONS = 'Dr|Mr|Mrs|Ms|Mx|Prof|Engr|Arc|Barr|Alh|Hon|Rev|Gen|Gov|Sen|Rep|St|Mt|Jr|Sr|Inc|Ltd|Co|Corp|No|vs|etc|Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec';

    private const MONTHS = 'Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|June?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?';

    public function supportedFields(): array
    {
        return [
            ResearchFindingFieldEnum::GEOGRAPHIC_FOCUS,
            ResearchFindingFieldEnum::FOCUS_AREAS,
            ResearchFindingFieldEnum::APPLICATION_DEADLINE,
            ResearchFindingFieldEnum::FUNDING_AMOUNT,
            ResearchFindingFieldEnum::ELIGIBILITY,
            ResearchFindingFieldEnum::CONTACT_EMAIL,
        ];
    }

    public function potentialFields(Research $research, ?string $text): array
    {
        $text = $this->normalise((string) $text);
        if ($text === '') {
            return [];
        }

        $sentences = $this->sentences($text);
        $found = [];

        if ($this->matchedLocations($research, $text) !== []) {
            $found[] = ResearchFindingFieldEnum::GEOGRAPHIC_FOCUS;
        }
        if ($this->matchedFocusAreas($research, $text) !== []) {
            $found[] = ResearchFindingFieldEnum::FOCUS_AREAS;
        }
        if ($this->firstMatching($sentences, self::DEADLINE_PATTERN) !== null) {
            $found[] = ResearchFindingFieldEnum::APPLICATION_DEADLINE;
        }
        if ($this->fundingAmount($sentences) !== null) {
            $found[] = ResearchFindingFieldEnum::FUNDING_AMOUNT;
        }
        if ($this->firstMatching($sentences, '/\beligib/i') !== null) {
            $found[] = ResearchFindingFieldEnum::ELIGIBILITY;
        }
        if ($this->email($text) !== null) {
            $found[] = ResearchFindingFieldEnum::CONTACT_EMAIL;
        }

        return array_map(fn (ResearchFindingFieldEnum $field): string => $field->label(), $found);
    }

    public function extract(Research $research, array $sources): ExtractionOutcome
    {
        $findings = [];
        $summary = [];
        $unresolvedDeadlineSource = null;

        foreach ($sources as $source) {
            $text = $this->normalise($source->text());
            if ($text === '') {
                continue;
            }

            $sentences = $this->sentences($text);

            $lead = $this->leadSentence($source);
            if ($lead !== null) {
                $summary[] = ['text' => $lead, 'sources' => [$source->number]];
            }

            $locations = $this->matchedLocations($research, $text);
            if ($locations !== []) {
                $findings[] = new ExtractedFinding(
                    ResearchFindingFieldEnum::GEOGRAPHIC_FOCUS,
                    implode(', ', $locations),
                    $this->firstMatching($sentences, $this->termsPattern($locations)),
                    $source->resultUuid,
                );
            }

            $focusAreas = $this->matchedFocusAreas($research, $text);
            if ($focusAreas !== []) {
                $findings[] = new ExtractedFinding(
                    ResearchFindingFieldEnum::FOCUS_AREAS,
                    implode(', ', $focusAreas),
                    $this->firstMatching($sentences, $this->termsPattern($focusAreas)),
                    $source->resultUuid,
                );
            }

            $deadline = $this->deadline($sentences);
            if ($deadline !== null) {
                [$date, $evidence] = $deadline;
                if ($date !== null) {
                    $findings[] = new ExtractedFinding(ResearchFindingFieldEnum::APPLICATION_DEADLINE, $date, $evidence, $source->resultUuid);
                } elseif ($unresolvedDeadlineSource === null) {
                    $unresolvedDeadlineSource = [$source, $evidence];
                }
            }

            $amount = $this->fundingAmount($sentences);
            if ($amount !== null) {
                $findings[] = new ExtractedFinding(ResearchFindingFieldEnum::FUNDING_AMOUNT, $amount[0], $amount[1], $source->resultUuid);
            }

            $eligibility = $this->firstMatching($sentences, '/\beligib/i');
            if ($eligibility !== null) {
                $findings[] = new ExtractedFinding(ResearchFindingFieldEnum::ELIGIBILITY, Str::limit($eligibility, 500), $eligibility, $source->resultUuid);
            }

            $email = $this->email($text);
            if ($email !== null) {
                $findings[] = new ExtractedFinding(ResearchFindingFieldEnum::CONTACT_EMAIL, $email, $this->firstMatching($sentences, '/'.preg_quote($email, '/').'/'), $source->resultUuid);
            }
        }

        $hasDatedDeadline = array_filter($findings, fn (ExtractedFinding $f): bool => $f->field === ResearchFindingFieldEnum::APPLICATION_DEADLINE) !== [];
        if (! $hasDatedDeadline && $unresolvedDeadlineSource !== null) {
            [$source, $evidence] = $unresolvedDeadlineSource;
            $findings[] = new ExtractedFinding(ResearchFindingFieldEnum::APPLICATION_DEADLINE, null, $evidence, $source->resultUuid);
            $summary[] = [
                'text' => 'Open question: confirm the next application deadline before proceeding.',
                'sources' => [$source->number],
            ];
        }

        return new ExtractionOutcome($this->collapse($findings), array_slice($summary, 0, 10));
    }

    /**
     * Drops repeats, and a term list already contained in another source's list. Only single-valued
     * fields (deadline, amount, email) are flagged as conflicts when sources disagree.
     *
     * @param  list<ExtractedFinding>  $findings
     * @return list<ExtractedFinding>
     */
    private function collapse(array $findings): array
    {
        $byField = [];
        foreach ($findings as $finding) {
            $key = strtolower(trim((string) $finding->value));
            $byField[$finding->field->value][$key] ??= $finding;
        }

        $collapsed = [];
        foreach ($byField as $field => $distinct) {
            $field = ResearchFindingFieldEnum::from($field);

            if (in_array($field, [ResearchFindingFieldEnum::GEOGRAPHIC_FOCUS, ResearchFindingFieldEnum::FOCUS_AREAS], true)) {
                $collapsed = [...$collapsed, ...$this->withoutContainedTermLists($distinct)];

                continue;
            }

            $conflict = in_array($field, self::SINGLE_VALUE_FIELDS, true) && count($distinct) > 1;
            foreach ($distinct as $finding) {
                $collapsed[] = $conflict ? $finding->withConflict() : $finding;
            }
        }

        return $collapsed;
    }

    /**
     * @param  array<string, ExtractedFinding>  $findings
     * @return list<ExtractedFinding>
     */
    private function withoutContainedTermLists(array $findings): array
    {
        $terms = array_map(fn (string $value): array => array_map('trim', explode(',', $value)), array_keys($findings));

        return array_values(array_filter(
            array_values($findings),
            function (ExtractedFinding $finding, int $index) use ($terms): bool {
                foreach ($terms as $other => $otherTerms) {
                    if ($other !== $index && count($otherTerms) > count($terms[$index]) && array_diff($terms[$index], $otherTerms) === []) {
                        return false;
                    }
                }

                return true;
            },
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * @return list<string>
     */
    private function matchedLocations(Research $research, string $text): array
    {
        $terms = array_filter([
            trim((string) $research->state),
            trim((string) $research->country?->name),
        ]);

        return $this->termsIn($terms, $text);
    }

    /**
     * @return list<string>
     */
    private function matchedFocusAreas(Research $research, string $text): array
    {
        return $this->termsIn(array_filter(array_map('trim', (array) ($research->focus_areas ?? []))), $text);
    }

    /**
     * @param  array<int, string>  $terms
     * @return list<string>
     */
    private function termsIn(array $terms, string $text): array
    {
        return array_values(array_filter(
            array_unique($terms),
            fn (string $term): bool => $term !== '' && preg_match($this->termsPattern([$term]), $text) === 1,
        ));
    }

    /**
     * @param  list<string>  $terms
     */
    private function termsPattern(array $terms): string
    {
        return '/\b(?:'.implode('|', array_map(fn (string $t): string => preg_quote($t, '/'), $terms)).')\b/iu';
    }

    /**
     * @param  list<string>  $sentences
     * @return array{0: string|null, 1: string}|null
     */
    private function deadline(array $sentences): ?array
    {
        $firstMention = null;

        foreach ($sentences as $sentence) {
            if (preg_match(self::DEADLINE_PATTERN, $sentence) !== 1) {
                continue;
            }

            $firstMention ??= $sentence;
            $date = $this->dateIn($sentence);
            if ($date !== null) {
                return [$date, $sentence];
            }
        }

        return $firstMention === null ? null : [null, $firstMention];
    }

    private function dateIn(string $sentence): ?string
    {
        $months = self::MONTHS;
        $patterns = [
            '/\b(?:'.$months.')\.? \d{1,2}(?:st|nd|rd|th)?,? \d{4}\b/i',
            '/\b\d{1,2}(?:st|nd|rd|th)? (?:of )?(?:'.$months.')\.?,? \d{4}\b/i',
            '/\b\d{4}-\d{2}-\d{2}\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sentence, $match) === 1) {
                try {
                    $cleaned = preg_replace('/(\d)(st|nd|rd|th)\b/i', '$1', str_ireplace(' of ', ' ', $match[0]));

                    return Carbon::parse((string) $cleaned)->toDateString();
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $sentences
     * @return array{0: string, 1: string}|null
     */
    private function fundingAmount(array $sentences): ?array
    {
        foreach ($sentences as $sentence) {
            if (preg_match(self::FUNDING_CONTEXT_PATTERN, $sentence) === 1 && preg_match(self::AMOUNT_PATTERN, $sentence, $match) === 1) {
                return [trim($match[0]), $sentence];
            }
        }

        return null;
    }

    private function email(string $text): ?string
    {
        if (preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $matches) < 1) {
            return null;
        }

        foreach ($matches[0] as $email) {
            if (preg_match('/^(no-?reply|donotreply)@|@(example|sentry|wixpress)\./i', $email) !== 1) {
                return strtolower($email);
            }
        }

        return null;
    }

    /** The first real sentence of the snippet (the provider's most relevant extract), else of the page. */
    private function leadSentence(ExtractionSource $source): ?string
    {
        foreach ([$source->snippet, $source->content] as $text) {
            foreach ($this->sentences($this->normalise((string) $text)) as $sentence) {
                if ($this->isProperSentence($sentence)) {
                    return Str::limit($sentence, 240);
                }
            }
        }

        return null;
    }

    /**
     * Prefers a real sentence over a heading or menu fragment that happens to match.
     *
     * @param  list<string>  $sentences
     */
    private function firstMatching(array $sentences, string $pattern): ?string
    {
        $matching = array_values(array_filter($sentences, fn (string $s): bool => preg_match($pattern, $s) === 1));
        $best = array_values(array_filter($matching, fn (string $s): bool => $this->isProperSentence($s)))[0] ?? $matching[0] ?? null;

        return $best === null ? null : Str::limit($best, 500);
    }

    /** At least six words, not an all-caps heading, and ending like a sentence. */
    private function isProperSentence(string $sentence): bool
    {
        return str_word_count($sentence) >= 6
            && mb_strtoupper($sentence) !== $sentence
            && preg_match('/[.!?]["\'”’)]*$/u', $sentence) === 1;
    }

    /**
     * Splits on sentence ends, but not after titles, abbreviations or initials ("Dr. Amel", "J. K.", "e.g.").
     *
     * @return list<string>
     */
    private function sentences(string $text): array
    {
        $guard = "\u{E000}";
        $protected = preg_replace_callback(
            '/\b(?:'.self::ABBREVIATIONS.'|[A-Z])\.(?=\s)|\b(?:e\.g|i\.e|a\.m|p\.m|U\.S|U\.K)\./u',
            fn (array $m): string => str_replace('.', $guard, $m[0]),
            $text,
        ) ?? $text;

        $parts = preg_split('/(?:(?<=[.!?])|(?<=[.!?]["\'”’)]))\s+(?=[A-Z0-9"“])|\n+/u', $protected) ?: [];

        return array_values(array_filter(
            array_map(fn (string $s): string => trim(str_replace($guard, '.', $s)), $parts),
            fn (string $s): bool => mb_strlen($s) >= 3,
        ));
    }

    private function normalise(string $text): string
    {
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\n\s*\n+/', "\n", $text) ?? $text);
    }
}
