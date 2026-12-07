<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchAssessment;
use Illuminate\Pagination\LengthAwarePaginator;

interface ResearchAssessmentRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForResearch(Research $research, array $filters, int $perPage): LengthAwarePaginator;

    public function findForResearch(Research $research, string $assessmentUuid): ?ResearchAssessment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Research $research, array $data): ResearchAssessment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ResearchAssessment $assessment, array $data): ResearchAssessment;

    public function countForResearch(Research $research): int;
}
