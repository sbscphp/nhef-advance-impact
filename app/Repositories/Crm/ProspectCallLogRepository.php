<?php

namespace App\Repositories\Crm;

use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\ProspectCallLog;
use App\Repositories\Contracts\Crm\ProspectCallLogRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ProspectCallLogRepository implements ProspectCallLogRepositoryInterface
{
    public function create(array $data): ProspectCallLog
    {
        return ProspectCallLog::create($data);
    }

    public function findByUuidForProspect(int $prospectId, string $uuid): ?ProspectCallLog
    {
        return ProspectCallLog::query()
            ->with(['logger'])
            ->where('prospect_id', $prospectId)
            ->where('uuid', $uuid)
            ->first();
    }

    public function paginateForProspect(int $prospectId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = ProspectCallLog::query()
            ->with(['logger'])
            ->where('prospect_id', $prospectId)
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    foreach (['purpose', 'description', 'priority'] as $column) {
                        $query->orWhere($column, 'like', '%'.$filters['search'].'%');
                    }
                })
            );

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'call_date');
        ListingFilterRules::applySort($query, $filters, [
            'created_at' => fn ($query, string $direction) => $query->orderBy('call_date', $direction),
        ], 'call_date');

        return $query->paginate($perPage);
    }
}
