<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchSource;
use Illuminate\Database\Eloquent\Collection;

interface ResearchSourceRepositoryInterface
{
    /**
     * @return Collection<int, ResearchSource>
     */
    public function listForResearch(Research $research): Collection;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Research $research, array $data): ResearchSource;

    public function findForResult(Research $research, int $resultId): ?ResearchSource;

    public function countForResearch(Research $research): int;
}
