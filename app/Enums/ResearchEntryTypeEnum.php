<?php

namespace App\Enums;

enum ResearchEntryTypeEnum: string
{
    case FOLLOW_UP = 'follow_up';
    case NOTE = 'note';

    public function label(): string
    {
        return match ($this) {
            self::FOLLOW_UP => 'Follow-up',
            self::NOTE => 'Note',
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
