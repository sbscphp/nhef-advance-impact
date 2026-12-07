<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchActivity;
use Illuminate\Pagination\LengthAwarePaginator;

interface ResearchActivityRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Research $research, array $data): ResearchActivity;

    public function paginateForResearch(Research $research, int $perPage): LengthAwarePaginator;
}
