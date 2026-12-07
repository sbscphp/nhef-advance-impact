<?php

namespace App\Repositories\Research;

use App\Models\Research;
use App\Models\ResearchActivity;
use App\Repositories\Contracts\Research\ResearchActivityRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ResearchActivityRepository implements ResearchActivityRepositoryInterface
{
    public function create(Research $research, array $data): ResearchActivity
    {
        return $research->activities()->create($data);
    }

    public function paginateForResearch(Research $research, int $perPage): LengthAwarePaginator
    {
        return $research->activities()->with('actor')->latest('id')->paginate($perPage);
    }
}
