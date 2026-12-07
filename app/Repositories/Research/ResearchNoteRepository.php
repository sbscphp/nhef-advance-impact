<?php

namespace App\Repositories\Research;

use App\Models\Research;
use App\Models\ResearchNote;
use App\Repositories\Contracts\Research\ResearchNoteRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ResearchNoteRepository implements ResearchNoteRepositoryInterface
{
    public function paginateForResearch(Research $research, array $filters, int $perPage): LengthAwarePaginator
    {
        return $research->notes()
            ->with(['owner', 'createdBy'])
            ->when(filled($filters['filters']['entry_type'] ?? null), fn ($query) => $query->where('entry_type', $filters['filters']['entry_type']))
            ->when(
                array_key_exists('open', $filters['filters'] ?? []) && $filters['filters']['open'] !== null,
                fn ($query) => filter_var($filters['filters']['open'], FILTER_VALIDATE_BOOLEAN)
                    ? $query->whereNull('completed_at')
                    : $query->whereNotNull('completed_at')
            )
            ->latest()
            ->paginate($perPage);
    }

    public function findForResearch(Research $research, string $noteUuid): ?ResearchNote
    {
        return $research->notes()->with(['owner', 'createdBy'])->where('uuid', $noteUuid)->first();
    }

    public function create(Research $research, array $data): ResearchNote
    {
        return $research->notes()->create($data)->load(['owner', 'createdBy']);
    }

    public function update(ResearchNote $note, array $data): ResearchNote
    {
        $note->forceFill($data)->save();

        return $note->refresh()->load(['owner', 'createdBy']);
    }
}
