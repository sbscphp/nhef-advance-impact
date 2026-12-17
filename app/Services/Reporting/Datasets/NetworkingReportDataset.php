<?php

namespace App\Services\Reporting\Datasets;

use App\Enums\ConstituentTypeEnum;
use App\Enums\NetworkingChannelTypeEnum;
use App\Models\NetworkingChannel;
use App\Services\Reporting\Datasets\Concerns\BuildsSimpleAggregateQuery;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class NetworkingReportDataset implements ReportDatasetInterface
{
    use BuildsSimpleAggregateQuery;

    public function label(): string
    {
        return 'Networking';
    }

    public function nativeFields(): array
    {
        return [
            'Community' => [
                ['key' => 'community_id', 'label' => 'Community ID', 'type' => 'string'],
                ['key' => 'name', 'label' => 'Community Name', 'type' => 'string'],
                ['key' => 'members_count', 'label' => 'Total Members', 'type' => 'number'],
                ['key' => 'constituent', 'label' => 'Constituents', 'type' => 'string'],
                ['key' => 'type', 'label' => 'Type', 'type' => 'string'],
                ['key' => 'description', 'label' => 'Description', 'type' => 'string'],
                ['key' => 'messages_count', 'label' => 'Messages', 'type' => 'number'],
                ['key' => 'is_locked', 'label' => 'Locked', 'type' => 'boolean'],
                ['key' => 'is_archived', 'label' => 'Archived', 'type' => 'boolean'],
                ['key' => 'created_by', 'label' => 'Created By', 'type' => 'string'],
            ],
            'Dates' => [
                ['key' => 'created_at', 'label' => 'Created At', 'type' => 'date'],
            ],
        ];
    }

    public function query(?CarbonInterface $start, ?CarbonInterface $end, ?string $search): Builder
    {
        return NetworkingChannel::query()
            ->whereIn('type', NetworkingChannelTypeEnum::browsableValues())
            ->with('createdByAdmin')
            ->withCount(['members', 'messages'])
            ->when($start !== null, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('created_at', '<=', $end))
            ->when(filled($search), fn ($query) => $query->where('name', 'like', '%'.$search.'%'));
    }

    /**
     * @param  NetworkingChannel  $record
     */
    public function mapRow(Model $record, array $nativeFieldKeys): array
    {
        $all = [
            'community_id' => 'NHEF-CM-'.strtoupper(substr((string) $record->uuid, 0, 6)),
            'name' => $record->name,
            'members_count' => $record->members_count,
            'constituent' => $record->constituent_type === null ? 'All Constituents' : ConstituentTypeEnum::from($record->constituent_type)->label(),
            'type' => ucfirst((string) $record->type),
            'description' => $record->description,
            'messages_count' => $record->messages_count,
            'is_locked' => (bool) $record->is_locked,
            'is_archived' => (bool) $record->is_archived,
            'created_by' => $record->createdByAdmin?->displayName(),
            'created_at' => $record->created_at?->toIso8601String(),
        ];

        return array_intersect_key($all, array_flip($nativeFieldKeys));
    }

    public function fieldableMorphClass(): string
    {
        return (new NetworkingChannel)->getMorphClass();
    }

    public function fieldableId(Model $record): int
    {
        return $record->getKey();
    }

    public function groupableFields(): array
    {
        return [
            ['key' => 'type', 'label' => 'Type', 'type' => 'string'],
            ['key' => 'is_archived', 'label' => 'Archived', 'type' => 'boolean'],
            ['key' => 'is_locked', 'label' => 'Locked', 'type' => 'boolean'],
        ];
    }

    public function groupableColumn(string $key): string
    {
        return $this->resolveGroupableColumn([
            'type' => 'type',
            'is_archived' => 'is_archived',
            'is_locked' => 'is_locked',
        ], $key);
    }

    public function aggregateQuery(?CarbonInterface $start, ?CarbonInterface $end): Builder
    {
        return $this->simpleAggregateQuery(NetworkingChannel::class, 'created_at', $start, $end)
            ->whereIn('type', NetworkingChannelTypeEnum::browsableValues());
    }
}
