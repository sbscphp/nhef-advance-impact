<?php

namespace App\Enums;

enum ProspectArchiveReasonEnum: string
{
    case CONSTITUENT_DELETED = 'constituent_deleted';

    public function label(): string
    {
        return match ($this) {
            self::CONSTITUENT_DELETED => 'Account deleted',
        };
    }
}
