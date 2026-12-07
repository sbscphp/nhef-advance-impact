<?php

namespace App\Repositories\Research;

use App\Models\Research;
use App\Models\ResearchSource;
use App\Repositories\Contracts\Research\ResearchSourceRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class ResearchSourceRepository implements ResearchSourceRepositoryInterface
{
    public function listForResearch(Research $research): Collection
    {
        return $research->sources()->with('addedBy')->latest()->get();
    }

    public function create(Research $research, array $data): ResearchSource
    {
        return $research->sources()->create($data)->load('addedBy');
    }

    public function findForResult(Research $research, int $resultId): ?ResearchSource
    {
        return $research->sources()->where('research_result_id', $resultId)->first();
    }

    public function countForResearch(Research $research): int
    {
        return $research->sources()->count();
    }
}
