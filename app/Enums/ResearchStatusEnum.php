<?php

namespace App\Enums;

enum ResearchStatusEnum: string
{
    case NEW = 'new';
    case IN_REVIEW = 'in_review';
    case QUALIFIED = 'qualified';
    case ON_HOLD = 'on_hold';
    case ARCHIVED = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'New',
            self::IN_REVIEW => 'In Review',
            self::QUALIFIED => 'Qualified',
            self::ON_HOLD => 'On Hold',
            self::ARCHIVED => 'Archived',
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
