<?php

namespace App\Repositories\Research;

use App\Enums\ResearchFindingStatusEnum;
use App\Models\Research;
use App\Models\ResearchFinding;
use App\Models\ResearchRun;
use App\Repositories\Contracts\Research\ResearchFindingRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class ResearchFindingRepository implements ResearchFindingRepositoryInterface
{
    public function syncSuggestedForRun(ResearchRun $run, array $rows): void
    {
        $existing = $run->findings()->get()->keyBy(fn (ResearchFinding $finding): string => $this->matchKey($finding->toArray()));
        $matched = [];

        foreach ($rows as $row) {
            $key = $this->matchKey($row);
            $finding = $existing->get($key);
            $matched[$key] = true;

            if ($finding === null) {
                $run->findings()->create([...$row, 'research_id' => $run->research_id]);
            } elseif ($finding->status === ResearchFindingStatusEnum::SUGGESTED->value) {
                $finding->forceFill(['evidence' => $row['evidence'] ?? null, 'has_conflict' => $row['has_conflict'] ?? false])->save();
            }
        }

        $stale = $existing->filter(fn (ResearchFinding $finding, string $key): bool => ! isset($matched[$key])
            && $finding->status === ResearchFindingStatusEnum::SUGGESTED->value);

        if ($stale->isNotEmpty()) {
            $run->findings()->whereIn('id', $stale->pluck('id'))->delete();
        }
    }

    public function listForRun(ResearchRun $run): Collection
    {
        return $run->findings()->with(['result', 'reviewedBy'])->orderBy('id')->get();
    }

    public function findManyForResearch(Research $research, array $uuids): Collection
    {
        return $research->findings()->with('result')->whereIn('uuid', $uuids)->get();
    }

    public function listKeptForResearch(Research $research): Collection
    {
        return $research->findings()
            ->with(['source', 'result', 'reviewedBy'])
            ->whereIn('status', [ResearchFindingStatusEnum::ACCEPTED->value, ResearchFindingStatusEnum::EDITED->value])
            ->latest('reviewed_at')
            ->get();
    }

    public function update(ResearchFinding $finding, array $data): ResearchFinding
    {
        $finding->forceFill($data)->save();

        return $finding->refresh();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function matchKey(array $row): string
    {
        return implode('|', [$row['field'], $row['research_result_id'] ?? '', mb_strtolower(trim((string) ($row['suggested_value'] ?? '')))]);
    }
}
