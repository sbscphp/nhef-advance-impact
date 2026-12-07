<?php

namespace App\Repositories\Research;

use App\Models\Research;
use App\Models\ResearchDecision;
use App\Repositories\Contracts\Research\ResearchDecisionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class ResearchDecisionRepository implements ResearchDecisionRepositoryInterface
{
    public function create(Research $research, array $data): ResearchDecision
    {
        return $research->decisions()->create($data)->load('decidedBy');
    }

    public function listForResearch(Research $research): Collection
    {
        return $research->decisions()->with('decidedBy')->latest()->get();
    }
}
