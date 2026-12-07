<?php

namespace App\Enums;

enum ResearchRunStatusEnum: string
{
    case READY = 'ready';
    case SEARCHING = 'searching';
    case COMPLETED = 'completed';
    case PARTIAL = 'partial';
    case FAILED = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::READY => 'Ready',
            self::SEARCHING => 'Searching',
            self::COMPLETED => 'Completed',
            self::PARTIAL => 'Partial results',
            self::FAILED => 'Failed',
        };
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::COMPLETED, self::PARTIAL, self::FAILED], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
