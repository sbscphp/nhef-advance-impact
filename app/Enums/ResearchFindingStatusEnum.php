<?php

namespace App\Enums;

enum ResearchFindingStatusEnum: string
{
    case SUGGESTED = 'suggested';
    case ACCEPTED = 'accepted';
    case EDITED = 'edited';
    case DISMISSED = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::SUGGESTED => 'Suggested',
            self::ACCEPTED => 'Accepted',
            self::EDITED => 'Edited',
            self::DISMISSED => 'Dismissed',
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
