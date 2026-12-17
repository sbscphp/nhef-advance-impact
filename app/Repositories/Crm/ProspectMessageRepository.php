<?php

namespace App\Repositories\Crm;

use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\ProspectMessage;
use App\Repositories\Contracts\Crm\ProspectMessageRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ProspectMessageRepository implements ProspectMessageRepositoryInterface
{
    public function create(array $data): ProspectMessage
    {
        return ProspectMessage::create($data);
    }

    public function findByUuid(string $uuid): ?ProspectMessage
    {
        return ProspectMessage::query()
            ->with(['sender', 'prospect'])
            ->where('uuid', $uuid)
            ->first();
    }

    public function findByUuidForProspect(int $prospectId, string $uuid): ?ProspectMessage
    {
        return ProspectMessage::query()
            ->with(['sender', 'prospect'])
            ->where('prospect_id', $prospectId)
            ->where('uuid', $uuid)
            ->first();
    }

    public function update(ProspectMessage $message, array $data): ProspectMessage
    {
        $message->forceFill($data)->save();

        return $message;
    }

    public function paginateForProspect(int $prospectId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = ProspectMessage::query()
            ->with(['sender', 'prospect'])
            ->where('prospect_id', $prospectId)
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where('subject', 'like', '%'.$filters['search'].'%')
            );

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'created_at');
        ListingFilterRules::applySort($query, $filters, [
            'created_at' => fn ($query, string $direction) => $query->orderBy('created_at', $direction),
        ], 'created_at');

        return $query->paginate($perPage);
    }
}
