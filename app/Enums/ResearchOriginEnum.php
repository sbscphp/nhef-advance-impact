<?php

namespace App\Enums;

enum ResearchOriginEnum: string
{
    case CONDUCT_RESEARCH = 'conduct_research';
    case MANUAL = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::CONDUCT_RESEARCH => 'Conduct Research',
            self::MANUAL => 'Manual record',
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
