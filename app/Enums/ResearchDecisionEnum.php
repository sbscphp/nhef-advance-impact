<?php

namespace App\Enums;

enum ResearchDecisionEnum: string
{
    case PURSUE = 'pursue';
    case REVISIT_LATER = 'revisit_later';
    case DO_NOT_PURSUE = 'do_not_pursue';

    public function label(): string
    {
        return match ($this) {
            self::PURSUE => 'Pursue',
            self::REVISIT_LATER => 'Revisit later',
            self::DO_NOT_PURSUE => 'Do not pursue',
        };
    }

    public function resultingStatus(): ResearchStatusEnum
    {
        return match ($this) {
            self::PURSUE => ResearchStatusEnum::QUALIFIED,
            self::REVISIT_LATER => ResearchStatusEnum::ON_HOLD,
            self::DO_NOT_PURSUE => ResearchStatusEnum::ARCHIVED,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
