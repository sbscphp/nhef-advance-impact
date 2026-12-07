<?php

namespace App\Repositories\Research;

use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\Research;
use App\Models\ResearchAssessment;
use App\Repositories\Contracts\Research\ResearchAssessmentRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ResearchAssessmentRepository implements ResearchAssessmentRepositoryInterface
{
    public function paginateForResearch(Research $research, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $research->assessments()->with('assessedBy')
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $term = '%'.trim((string) $filters['search']).'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('concerns', 'like', $term)
                        ->orWhere('recommendation', 'like', $term)
                        ->orWhereHas('assessedBy', fn (Builder $admin) => $admin->where('name', 'like', $term)->orWhere('email', 'like', $term));
                });
            });

        foreach (['eligibility', 'mission_alignment', 'capacity', 'financial_suitability'] as $field) {
            $query->when(filled($filters['filters'][$field] ?? null), fn (Builder $query) => $query->where($field, $filters['filters'][$field]));
        }

        $query
            ->when(filled($filters['filters']['assessed_by_uuid'] ?? null), fn (Builder $query) => $query->whereHas('assessedBy', fn (Builder $admin) => $admin->where('uuid', $filters['filters']['assessed_by_uuid'])))
            ->when(filled($filters['filters']['last_verified_from'] ?? null), fn (Builder $query) => $query->whereDate('last_verified_at', '>=', $filters['filters']['last_verified_from']))
            ->when(filled($filters['filters']['last_verified_to'] ?? null), fn (Builder $query) => $query->whereDate('last_verified_at', '<=', $filters['filters']['last_verified_to']));

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'research_assessments.created_at');

        ListingFilterRules::applySort($query, $filters, [
            'created_at' => fn ($query, string $direction) => $query->orderBy('created_at', $direction),
            'updated_at' => fn ($query, string $direction) => $query->orderBy('updated_at', $direction),
            'last_verified_at' => fn ($query, string $direction) => $query->orderBy('last_verified_at', $direction),
            'assessed_by' => fn ($query, string $direction) => $query->orderBy(
                DB::table('admins')->select('name')->whereColumn('admins.id', 'research_assessments.assessed_by_admin_id')->limit(1),
                $direction,
            ),
        ], 'created_at');

        return $query->paginate($perPage);
    }

    public function findForResearch(Research $research, string $assessmentUuid): ?ResearchAssessment
    {
        return $research->assessments()->with('assessedBy')->where('uuid', $assessmentUuid)->first();
    }

    public function create(Research $research, array $data): ResearchAssessment
    {
        return $research->assessments()->create($data)->load('assessedBy');
    }

    public function update(ResearchAssessment $assessment, array $data): ResearchAssessment
    {
        $assessment->forceFill($data)->save();

        return $assessment->refresh()->load('assessedBy');
    }

    public function countForResearch(Research $research): int
    {
        return $research->assessments()->count();
    }
}
