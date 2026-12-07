<?php

namespace App\Services\Reporting\Datasets;

use App\Enums\ResearchOriginEnum;
use App\Enums\ResearchStatusEnum;
use App\Enums\ResearchTypeEnum;
use App\Models\Research;
use App\Services\Reporting\Datasets\Concerns\BuildsSimpleAggregateQuery;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ResearchReportDataset implements ReportDatasetInterface
{
    use BuildsSimpleAggregateQuery;

    public function label(): string
    {
        return 'Research';
    }

    public function nativeFields(): array
    {
        return [
            'Research' => [
                ['key' => 'title', 'label' => 'Title', 'type' => 'string'],
                ['key' => 'research_type', 'label' => 'Research Type', 'type' => 'string'],
                ['key' => 'origin', 'label' => 'Created Via', 'type' => 'string'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'string'],
                ['key' => 'constituent', 'label' => 'Constituent', 'type' => 'string'],
                ['key' => 'owner', 'label' => 'Owner', 'type' => 'string'],
                ['key' => 'research_question', 'label' => 'Research Question / Keywords', 'type' => 'string'],
                ['key' => 'focus_areas', 'label' => 'Focus Areas', 'type' => 'string'],
            ],
            'Location and Funding' => [
                ['key' => 'country', 'label' => 'Country', 'type' => 'string'],
                ['key' => 'state', 'label' => 'State / County / LGA', 'type' => 'string'],
                ['key' => 'currency', 'label' => 'Currency', 'type' => 'string'],
                ['key' => 'funding_amount', 'label' => 'Funding Amount', 'type' => 'number'],
            ],
            'Schedule' => [
                ['key' => 'deadline_at', 'label' => 'Deadline', 'type' => 'date'],
                ['key' => 'created_at', 'label' => 'Created At', 'type' => 'date'],
                ['key' => 'updated_at', 'label' => 'Last Updated', 'type' => 'date'],
            ],
        ];
    }

    public function query(?CarbonInterface $start, ?CarbonInterface $end, ?string $search): Builder
    {
        return Research::query()
            ->with(['constituent', 'owner', 'country'])
            ->when($start !== null, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('created_at', '<=', $end))
            ->when(filled($search), fn ($query) => $query->where('title', 'like', '%'.$search.'%'));
    }

    /**
     * @param  Research  $record
     */
    public function mapRow(Model $record, array $nativeFieldKeys): array
    {
        $all = [
            'title' => $record->title,
            'research_type' => ResearchTypeEnum::tryFrom((string) $record->research_type)?->label(),
            'origin' => ResearchOriginEnum::tryFrom((string) $record->origin)?->label(),
            'status' => ResearchStatusEnum::tryFrom((string) $record->status)?->label(),
            'constituent' => $record->constituent?->displayName(),
            'owner' => $record->owner?->displayName(),
            'research_question' => $record->research_question,
            'focus_areas' => implode(', ', (array) ($record->focus_areas ?? [])),
            'country' => $record->country?->name,
            'state' => $record->state,
            'currency' => $record->currency,
            'funding_amount' => $record->funding_amount,
            'deadline_at' => $record->deadline_at?->toDateString() ?? ($record->deadline_status === 'unconfirmed' ? 'Unconfirmed' : null),
            'created_at' => $record->created_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
        ];

        return array_intersect_key($all, array_flip($nativeFieldKeys));
    }

    public function fieldableMorphClass(): string
    {
        return (new Research)->getMorphClass();
    }

    public function fieldableId(Model $record): int
    {
        return $record->getKey();
    }

    public function groupableFields(): array
    {
        return [
            ['key' => 'status', 'label' => 'Status', 'type' => 'string'],
            ['key' => 'research_type', 'label' => 'Research Type', 'type' => 'string'],
            ['key' => 'origin', 'label' => 'Created Via', 'type' => 'string'],
        ];
    }

    public function groupableColumn(string $key): string
    {
        return $this->resolveGroupableColumn([
            'status' => 'status',
            'research_type' => 'research_type',
            'origin' => 'origin',
        ], $key);
    }

    public function aggregateQuery(?CarbonInterface $start, ?CarbonInterface $end): Builder
    {
        return $this->simpleAggregateQuery(Research::class, 'created_at', $start, $end);
    }
}
