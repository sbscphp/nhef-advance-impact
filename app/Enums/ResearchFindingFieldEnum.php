<?php

namespace App\Enums;

/**
 * Every finding a research run can suggest. An extractor fills only the fields it declares in
 * supportedFields(); the rest stay unused until a capable extractor (e.g. AI) is plugged in.
 */
enum ResearchFindingFieldEnum: string
{
    case GEOGRAPHIC_FOCUS = 'geographic_focus';
    case FOCUS_AREAS = 'focus_areas';
    case APPLICATION_DEADLINE = 'application_deadline';
    case FUNDING_AMOUNT = 'funding_amount';
    case ELIGIBILITY = 'eligibility';
    case CONTACT_EMAIL = 'contact_email';
    case REQUIRED_DOCUMENTS = 'required_documents';
    case ORGANISATION_PROFILE = 'organisation_profile';
    case APPROACH_ROUTE = 'approach_route';
    case DEADLINE_TYPE = 'deadline_type';
    case FUNDING_DURATION = 'funding_duration';
    case FUNDING_EXCLUSIONS = 'funding_exclusions';
    case MATCHING_CONTRIBUTION = 'matching_contribution';
    case COMMUNITIES_SERVED = 'communities_served';
    case SUPPORT_INTERESTS = 'support_interests';

    public function label(): string
    {
        return match ($this) {
            self::GEOGRAPHIC_FOCUS => 'Geographic focus',
            self::FOCUS_AREAS => 'Focus areas',
            self::APPLICATION_DEADLINE => 'Application deadline',
            self::FUNDING_AMOUNT => 'Funding amount',
            self::ELIGIBILITY => 'Eligibility requirements',
            self::CONTACT_EMAIL => 'Contact email',
            self::REQUIRED_DOCUMENTS => 'Required documents',
            self::ORGANISATION_PROFILE => 'Organisation profile',
            self::APPROACH_ROUTE => 'Contact or approach route',
            self::DEADLINE_TYPE => 'Deadline type',
            self::FUNDING_DURATION => 'Funding duration',
            self::FUNDING_EXCLUSIONS => 'Funding exclusions / restrictions',
            self::MATCHING_CONTRIBUTION => 'Matching contribution',
            self::COMMUNITIES_SERVED => 'Communities / locations served',
            self::SUPPORT_INTERESTS => 'Support interests / priorities',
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
