<?php

namespace App\Repositories\Research;

use App\Models\Research;
use App\Models\ResearchResult;
use App\Models\ResearchRun;
use App\Repositories\Contracts\Research\ResearchRunRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class ResearchRunRepository implements ResearchRunRepositoryInterface
{
    public function create(Research $research, array $data): ResearchRun
    {
        return $research->runs()->create($data);
    }

    public function update(ResearchRun $run, array $data): ResearchRun
    {
        $run->forceFill($data)->save();

        return $run->refresh();
    }

    public function findByUuid(string $uuid): ?ResearchRun
    {
        return ResearchRun::query()->with('research.country')->where('uuid', $uuid)->first();
    }

    public function findForResearch(Research $research, string $runUuid): ?ResearchRun
    {
        return $research->runs()->with(['results', 'triggeredBy'])->where('uuid', $runUuid)->first();
    }

    public function countStartedByAdminSince(int $adminId, CarbonInterface $since): int
    {
        return ResearchRun::query()
            ->where('triggered_by_admin_id', $adminId)
            ->where('created_at', '>=', $since)
            ->count();
    }

    public function createResults(ResearchRun $run, array $rows): void
    {
        $now = now();

        ResearchResult::query()->insert(array_map(fn (array $row): array => [
            ...$row,
            'uuid' => (string) Str::uuid(),
            'research_run_id' => $run->id,
            'potential_fields' => json_encode($row['potential_fields'] ?? []),
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    public function findResult(ResearchRun $run, string $resultUuid): ?ResearchResult
    {
        return $run->results()->where('uuid', $resultUuid)->first();
    }

    public function selectResults(ResearchRun $run, array $resultUuids): Collection
    {
        $run->results()->update(['is_selected' => false]);
        $run->results()->whereIn('uuid', $resultUuids)->update(['is_selected' => true]);

        return $run->results()->where('is_selected', true)->get();
    }
}
