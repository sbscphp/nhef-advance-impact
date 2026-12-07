<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchDecision;
use Illuminate\Database\Eloquent\Collection;

interface ResearchDecisionRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Research $research, array $data): ResearchDecision;

    /**
     * @return Collection<int, ResearchDecision>
     */
    public function listForResearch(Research $research): Collection;
}
