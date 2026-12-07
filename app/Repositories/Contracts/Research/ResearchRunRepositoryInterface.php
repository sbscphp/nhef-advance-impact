<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchResult;
use App\Models\ResearchRun;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

interface ResearchRunRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Research $research, array $data): ResearchRun;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ResearchRun $run, array $data): ResearchRun;

    /** Not tenant-scoped: the queued job resolves the run outside any tenant context. */
    public function findByUuid(string $uuid): ?ResearchRun;

    public function findForResearch(Research $research, string $runUuid): ?ResearchRun;

    public function countStartedByAdminSince(int $adminId, CarbonInterface $since): int;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function createResults(ResearchRun $run, array $rows): void;

    public function findResult(ResearchRun $run, string $resultUuid): ?ResearchResult;

    /**
     * Marks exactly these results as selected (and the rest of the run as not), returning the selected ones in order.
     *
     * @param  list<string>  $resultUuids
     * @return Collection<int, ResearchResult>
     */
    public function selectResults(ResearchRun $run, array $resultUuids): Collection;
}
