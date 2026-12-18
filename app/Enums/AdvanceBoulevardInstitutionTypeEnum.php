<?php

namespace App\Enums;

/** Includes every TertiaryInstitutionTypeEnum value, so a listed institution's own type can prefill the form. */
enum AdvanceBoulevardInstitutionTypeEnum: string
{
    case UNIVERSITY = 'university';
    case POLYTECHNIC = 'polytechnic';
    case COLLEGE = 'college';
    case COLLEGE_OF_EDUCATION = 'college_of_education';
    case COLLEGE_OF_HEALTH = 'college_of_health';
    case COLLEGE_OF_AGRICULTURE = 'college_of_agriculture';
    case MONOTECHNIC = 'monotechnic';
    case BUSINESS_SCHOOL = 'business_school';
    case SEMINARY = 'seminary';
    case VOCATIONAL_INSTITUTE = 'vocational_institute';
    case SECONDARY_SCHOOL = 'secondary_school';
    case PRIMARY_SCHOOL = 'primary_school';
    case RESEARCH_INSTITUTE = 'research_institute';
    case TEACHING_HOSPITAL = 'teaching_hospital';
    case HOSPITAL = 'hospital';
    case NON_PROFIT = 'non_profit';
    case FOUNDATION = 'foundation';
    case CHARITY = 'charity';
    case FAITH_BASED_ORGANISATION = 'faith_based_organisation';
    case COMMUNITY_ORGANISATION = 'community_organisation';
    case INTERNATIONAL_ORGANISATION = 'international_organisation';
    case PROFESSIONAL_ASSOCIATION = 'professional_association';
    case ALUMNI_ASSOCIATION = 'alumni_association';
    case GOVERNMENT_AGENCY = 'government_agency';
    case CULTURAL_INSTITUTION = 'cultural_institution';
    case SOCIAL_ENTERPRISE = 'social_enterprise';
    case PRIVATE_COMPANY = 'private_company';
    case OTHER = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::COLLEGE_OF_HEALTH => 'College of Health / Nursing',
            self::COLLEGE_OF_EDUCATION => 'College of Education',
            self::COLLEGE_OF_AGRICULTURE => 'College of Agriculture',
            self::SEMINARY => 'Seminary / Theological College',
            self::VOCATIONAL_INSTITUTE => 'Vocational / Technical Institute',
            self::NON_PROFIT => 'Non-Profit / NGO',
            self::FAITH_BASED_ORGANISATION => 'Faith-Based Organisation',
            self::COMMUNITY_ORGANISATION => 'Community-Based Organisation',
            self::GOVERNMENT_AGENCY => 'Government Ministry / Agency',
            self::CULTURAL_INSTITUTION => 'Museum / Library / Cultural Institution',
            default => ucwords(str_replace('_', ' ', $this->value)),
        };
    }
}
