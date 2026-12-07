<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchFinding;
use App\Models\ResearchRun;
use Illuminate\Database\Eloquent\Collection;

interface ResearchFindingRepositoryInterface
{
    /**
     * Matches by field, result and suggested value so re-reviews keep UUIDs stable and never re-suggest a reviewed fact.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function syncSuggestedForRun(ResearchRun $run, array $rows): void;

    /**
     * @return Collection<int, ResearchFinding>
     */
    public function listForRun(ResearchRun $run): Collection;

    /**
     * @param  list<string>  $uuids
     * @return Collection<int, ResearchFinding>
     */
    public function findManyForResearch(Research $research, array $uuids): Collection;

    /**
     * @return Collection<int, ResearchFinding>
     */
    public function listKeptForResearch(Research $research): Collection;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ResearchFinding $finding, array $data): ResearchFinding;
}
