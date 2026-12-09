<?php

namespace App\Enums;

enum AdvanceBoulevardTrainingOptionEnum: string
{
    case VIRTUAL = 'virtual';
    case IN_PERSON = 'in_person';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::VIRTUAL => 'Virtual',
            self::IN_PERSON => 'In-Person',
        };
    }
}
