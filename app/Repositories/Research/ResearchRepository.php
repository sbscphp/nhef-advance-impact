<?php

namespace App\Repositories\Research;

use App\Enums\ResearchStatusEnum;
use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\Research;
use App\Repositories\Contracts\Research\ResearchRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ResearchRepository implements ResearchRepositoryInterface
{
    public function paginateAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Research::query()
            ->with(['constituent', 'owner'])
            ->withMin('openFollowUps as next_action_at', 'due_at')
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $term = '%'.trim((string) $filters['search']).'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('title', 'like', $term)
                        ->orWhereHas('constituent', fn (Builder $user) => $user
                            ->where('organisation_name', 'like', $term)
                            ->orWhere('email', 'like', $term)
                            ->orWhereRaw("CONCAT_WS(' ', firstname, lastname) LIKE ?", [$term]));
                });
            })
            ->when(filled($filters['filters']['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['filters']['status']))
            ->when(filled($filters['filters']['research_type'] ?? null), fn (Builder $query) => $query->where('research_type', $filters['filters']['research_type']))
            ->when(filled($filters['filters']['origin'] ?? null), fn (Builder $query) => $query->where('origin', $filters['filters']['origin']))
            ->when(filled($filters['filters']['owner_uuid'] ?? null), fn (Builder $query) => $query->whereHas('owner', fn (Builder $owner) => $owner->where('uuid', $filters['filters']['owner_uuid'])))
            ->when(filled($filters['filters']['card'] ?? null), fn (Builder $query) => $this->applyCard($query, (string) $filters['filters']['card']));

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'created_at');

        ListingFilterRules::applySort($query, $filters, [
            'title' => fn ($query, string $direction) => $query->orderBy('title', $direction),
            'status' => fn ($query, string $direction) => $query->orderBy('status', $direction),
            'next_action_at' => fn ($query, string $direction) => $query->orderBy('next_action_at', $direction),
            'deadline_at' => fn ($query, string $direction) => $query->orderBy('deadline_at', $direction),
            'created_at' => fn ($query, string $direction) => $query->orderBy('created_at', $direction),
        ], 'updated_at');

        return $query->paginate($perPage);
    }

    public function findByUuid(string $uuid): ?Research
    {
        return Research::query()
            ->with(['constituent.countryOfResidence', 'constituent.countryOfOperation', 'owner', 'country', 'creator', 'latestRun', 'latestDecision.decidedBy'])
            ->withMin('openFollowUps as next_action_at', 'due_at')
            ->where('uuid', $uuid)
            ->first();
    }

    public function create(array $data): Research
    {
        return Research::create($data);
    }

    public function update(Research $research, array $data): Research
    {
        $research->forceFill($data)->save();

        return $research->refresh();
    }

    public function overviewCounts(): array
    {
        return [
            'active' => $this->applyCard(Research::query(), 'active')->count(),
            'qualified' => $this->applyCard(Research::query(), 'qualified')->count(),
            'overdue_follow_ups' => $this->applyCard(Research::query(), 'overdue_follow_ups')->count(),
            'deadlines_in_30_days' => $this->applyCard(Research::query(), 'deadlines_in_30_days')->count(),
        ];
    }

    /** The overview's stat cards double as list filters, so both share these definitions. */
    private function applyCard(Builder $query, string $card): Builder
    {
        $notArchived = fn (Builder $q) => $q->where('status', '!=', ResearchStatusEnum::ARCHIVED->value);

        return match ($card) {
            'active' => $notArchived($query),
            'qualified' => $query->where('status', ResearchStatusEnum::QUALIFIED->value),
            'overdue_follow_ups' => $notArchived($query)->whereHas('openFollowUps', fn (Builder $q) => $q->whereDate('due_at', '<', today())),
            'deadlines_in_30_days' => $notArchived($query)->whereNotNull('deadline_at')->whereBetween('deadline_at', [today()->toDateString(), today()->addDays(30)->toDateString()]),
            default => $query,
        };
    }
}
