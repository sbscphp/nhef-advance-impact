<?php

namespace App\Enums;

enum ResearchActivityTypeEnum: string
{
    case RESEARCH_CREATED = 'research_created';
    case RESEARCH_UPDATED = 'research_updated';
    case RUN_STARTED = 'run_started';
    case RUN_COMPLETED = 'run_completed';
    case RUN_FAILED = 'run_failed';
    case FINDING_REVIEWED = 'finding_reviewed';
    case SOURCE_ADDED = 'source_added';
    case NOTE_ADDED = 'note_added';
    case FOLLOW_UP_ADDED = 'follow_up_added';
    case FOLLOW_UP_COMPLETED = 'follow_up_completed';
    case ASSESSMENT_SAVED = 'assessment_saved';
    case DECISION_RECORDED = 'decision_recorded';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
