<?php

namespace App\Services\Research;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\ResearchActivityTypeEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Models\Admin;
use App\Models\ResearchAssessment;
use App\Repositories\Contracts\Research\ResearchAssessmentRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ResearchAssessmentService
{
    private const FIELDS = ['eligibility', 'mission_alignment', 'capacity', 'financial_suitability', 'concerns', 'recommendation', 'last_verified_at'];

    public function __construct(
        private readonly ResearchService $researchService,
        private readonly ResearchAssessmentRepositoryInterface $assessmentRepository,
        private readonly ResearchActivityLogger $activityLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(string $researchUuid, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->assessmentRepository->paginateForResearch($this->researchService->findForAdmin($researchUuid), $filters, $perPage);
    }

    public function find(string $researchUuid, string $assessmentUuid): ResearchAssessment
    {
        $assessment = $this->assessmentRepository->findForResearch($this->researchService->findForAdmin($researchUuid), $assessmentUuid);

        if (! $assessment instanceof ResearchAssessment) {
            throw new ApiException('Assessment not found.', 404);
        }

        return $assessment;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function create(string $researchUuid, array $validated, Admin $actor, Request $request): ResearchAssessment
    {
        $research = $this->researchService->findForAdmin($researchUuid);

        $assessment = $this->assessmentRepository->create($research, [
            ...array_intersect_key($validated, array_flip(self::FIELDS)),
            'assessed_by_admin_id' => $actor->id,
        ]);

        $this->activityLogger->log($research, ResearchActivityTypeEnum::ASSESSMENT_SAVED, $actor->displayName().' saved an assessment.', $actor);
        $this->activityLogger->markInReview($research);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_ASSESSMENT_CREATED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'assessment_uuid' => $assessment->uuid],
            $actor->displayName().' saved an assessment on research: '.$research->title.'.',
            ResearchAssessment::class,
            $assessment->uuid,
            ModuleEnums::research_management,
            200,
        );

        return $assessment;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function update(string $researchUuid, string $assessmentUuid, array $validated, Admin $actor, Request $request): ResearchAssessment
    {
        $research = $this->researchService->findForAdmin($researchUuid);
        $assessment = $this->find($researchUuid, $assessmentUuid);

        $assessment = $this->assessmentRepository->update($assessment, array_intersect_key($validated, array_flip(self::FIELDS)));

        $this->activityLogger->log($research, ResearchActivityTypeEnum::ASSESSMENT_SAVED, $actor->displayName().' updated an assessment.', $actor);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_ASSESSMENT_UPDATED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'assessment_uuid' => $assessment->uuid],
            $actor->displayName().' updated an assessment on research: '.$research->title.'.',
            ResearchAssessment::class,
            $assessment->uuid,
            ModuleEnums::research_management,
            200,
        );

        return $assessment;
    }
}
