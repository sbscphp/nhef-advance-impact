<?php

namespace App\Support;

class InstitutionAcronym
{
    public const MAX_LENGTH = 20;

    /** At least two letters or numbers, since the shared training code is built from it. */
    public const PATTERN = '/^(?=(?:.*[A-Za-z0-9]){2})[A-Za-z0-9 .&\-]+$/';

    private const SKIPPED_WORDS = ['of', 'and', 'the', 'for', 'in', 'at', 'de'];

    /** Some stored abbreviations carry a full address ("ADCE Bankole Estate Ijako-Ota"), so unusable ones are ignored. */
    public static function forInstitution(string $name, ?string $abbreviation): string
    {
        $usable = filled($abbreviation) && mb_strlen($abbreviation) <= self::MAX_LENGTH && preg_match(self::PATTERN, $abbreviation) === 1;

        return $usable ? $abbreviation : self::suggest($name);
    }

    /** "University of Benin, Benin City" gives "UB"; an acronym already in brackets is used as is. */
    public static function suggest(string $name): string
    {
        if (preg_match('/\(([A-Z]{2,10})\)/', $name, $matches) === 1) {
            return $matches[1];
        }

        $mainName = explode(',', $name)[0];
        $words = preg_split('/[^\pL\pN]+/u', str_replace(["'", '’'], '', $mainName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter($words, fn (string $word): bool => ! in_array(mb_strtolower($word), self::SKIPPED_WORDS, true)));

        if (count($words) === 1) {
            return mb_strtoupper(mb_substr($words[0], 0, 4));
        }

        return mb_substr(mb_strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), $words))), 0, 10);
    }
}
