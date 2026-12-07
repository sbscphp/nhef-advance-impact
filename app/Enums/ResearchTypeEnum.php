<?php

namespace App\Enums;

enum ResearchTypeEnum: string
{
    case FUNDER_DONOR = 'funder_donor';
    case FUNDING_OPPORTUNITY = 'funding_opportunity';
    case POTENTIAL_GRANTEE_PARTNER = 'potential_grantee_partner';

    public function label(): string
    {
        return match ($this) {
            self::FUNDER_DONOR => 'Funder / Donor',
            self::FUNDING_OPPORTUNITY => 'Funding Opportunity',
            self::POTENTIAL_GRANTEE_PARTNER => 'Potential Grantee / Partner',
        };
    }

    /** Added to the outgoing search query so results lean towards the kind of record being researched. */
    public function searchHint(): string
    {
        return match ($this) {
            self::FUNDER_DONOR => 'foundation grants funding priorities',
            self::FUNDING_OPPORTUNITY => 'grant call application deadline eligibility',
            self::POTENTIAL_GRANTEE_PARTNER => 'nonprofit mission programs',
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
