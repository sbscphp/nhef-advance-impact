<?php

namespace App\Repositories\Crm;

use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\ProspectProposal;
use App\Repositories\Contracts\Crm\ProspectProposalRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ProspectProposalRepository implements ProspectProposalRepositoryInterface
{
    public function create(array $data): ProspectProposal
    {
        return ProspectProposal::create($data);
    }

    public function findByUuidForProspect(int $prospectId, string $uuid): ?ProspectProposal
    {
        return ProspectProposal::query()
            ->with(['creator', 'sender', 'collaborators.admin', 'recipients'])
            ->where('prospect_id', $prospectId)
            ->where('uuid', $uuid)
            ->first();
    }

    public function update(ProspectProposal $proposal, array $data): ProspectProposal
    {
        $proposal->forceFill($data)->save();

        return $proposal;
    }

    public function delete(ProspectProposal $proposal): void
    {
        $proposal->delete();
    }

    public function countByTitlePrefix(int $prospectId, string $prefix): int
    {
        return ProspectProposal::query()
            ->where('prospect_id', $prospectId)
            ->where('title', 'like', $prefix.'%')
            ->count();
    }

    public function paginateForProspect(int $prospectId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = ProspectProposal::query()
            ->with(['creator'])
            ->where('prospect_id', $prospectId)
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    foreach (['title', 'status'] as $column) {
                        $query->orWhere($column, 'like', '%'.$filters['search'].'%');
                    }
                })
            );

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'created_at');
        ListingFilterRules::applySort($query, $filters, [
            'created_at' => fn ($query, string $direction) => $query->orderBy('created_at', $direction),
        ], 'created_at');

        return $query->paginate($perPage);
    }
}
