<?php

namespace App\Enums;

enum ResearchAssessmentResponseEnum: string
{
    case YES = 'yes';
    case PARTLY = 'partly';
    case NO = 'no';
    case UNCLEAR = 'unclear';
    case NOT_APPLICABLE = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::YES => 'Yes',
            self::PARTLY => 'Partly',
            self::NO => 'No',
            self::UNCLEAR => 'Unclear',
            self::NOT_APPLICABLE => 'Not applicable',
        };
    }

    /**
     * @return list<self>
     */
    public static function eligibilityOptions(): array
    {
        return [self::YES, self::NO, self::UNCLEAR, self::NOT_APPLICABLE];
    }

    /**
     * Mission alignment, capacity to proceed and financial suitability share this list.
     *
     * @return list<self>
     */
    public static function suitabilityOptions(): array
    {
        return [self::YES, self::PARTLY, self::NO, self::UNCLEAR];
    }

    /**
     * @param  list<self>  $options
     * @return list<string>
     */
    public static function valuesOf(array $options): array
    {
        return array_map(fn (self $option): string => $option->value, $options);
    }
}
