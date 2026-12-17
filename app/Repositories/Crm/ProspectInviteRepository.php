<?php

namespace App\Repositories\Crm;

use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\ProspectInvite;
use App\Repositories\Contracts\Crm\ProspectInviteRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ProspectInviteRepository implements ProspectInviteRepositoryInterface
{
    public function create(array $data): ProspectInvite
    {
        return ProspectInvite::create($data);
    }

    public function findByUuidForProspect(int $prospectId, string $uuid): ?ProspectInvite
    {
        return ProspectInvite::query()
            ->with(['sender'])
            ->where('prospect_id', $prospectId)
            ->where('uuid', $uuid)
            ->first();
    }

    public function paginateForProspect(int $prospectId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = ProspectInvite::query()
            ->with(['sender'])
            ->where('prospect_id', $prospectId)
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    foreach (['title', 'description', 'venue', 'invite_type'] as $column) {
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
