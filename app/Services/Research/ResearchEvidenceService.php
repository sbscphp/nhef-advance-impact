<?php

namespace App\Services\Research;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\ResearchActivityTypeEnum;
use App\Enums\ResearchEntryTypeEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\FileUploadHelper;
use App\Helpers\GeneralHelper;
use App\Models\Admin;
use App\Models\ResearchNote;
use App\Models\ResearchSource;
use App\Repositories\Contracts\Research\ResearchActivityRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchNoteRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchSourceRepositoryInterface;
use App\Support\UrlDomain;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** Sources & Activity tab: saved sources, notes, follow-ups and the activity history. */
class ResearchEvidenceService
{
    public function __construct(
        private readonly ResearchService $researchService,
        private readonly ResearchSourceRepositoryInterface $sourceRepository,
        private readonly ResearchNoteRepositoryInterface $noteRepository,
        private readonly ResearchActivityRepositoryInterface $activityRepository,
        private readonly ResearchActivityLogger $activityLogger,
    ) {}

    /**
     * @return Collection<int, ResearchSource>
     */
    public function sources(string $researchUuid): Collection
    {
        return $this->sourceRepository->listForResearch($this->researchService->findForAdmin($researchUuid));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function addSource(string $researchUuid, array $validated, Admin $actor, Request $request): ResearchSource
    {
        $research = $this->researchService->findForAdmin($researchUuid);
        $fileUrl = isset($validated['file']) ? FileUploadHelper::smartSingleFileUpload($validated['file'], 'research/sources') : null;

        if (isset($validated['file']) && $fileUrl === null) {
            throw new ApiException('The file could not be uploaded. Please try again.', 422);
        }

        $url = $validated['url'] ?? null;
        $source = $this->sourceRepository->create($research, [
            'title' => $validated['title'],
            'url' => $url,
            'file_url' => $fileUrl,
            'domain' => UrlDomain::of($url),
            'evidence_note' => $validated['evidence_note'] ?? null,
            'checked_at' => $validated['checked_at'] ?? today(),
            'added_by_admin_id' => $actor->id,
        ]);

        $this->activityLogger->log($research, ResearchActivityTypeEnum::SOURCE_ADDED, $actor->displayName().' added a source: '.$source->title.'.', $actor);
        $this->activityLogger->markInReview($research);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_SOURCE_ADDED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'source_uuid' => $source->uuid],
            $actor->displayName().' added a source to research: '.$research->title.'.',
            ResearchSource::class,
            $source->uuid,
            ModuleEnums::research_management,
            200,
        );

        return $source;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function notes(string $researchUuid, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->noteRepository->paginateForResearch($this->researchService->findForAdmin($researchUuid), $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function addNote(string $researchUuid, array $validated, Admin $actor, Request $request): ResearchNote
    {
        $research = $this->researchService->findForAdmin($researchUuid);
        $type = ResearchEntryTypeEnum::from((string) $validated['entry_type']);
        $isFollowUp = $type === ResearchEntryTypeEnum::FOLLOW_UP;

        $note = $this->noteRepository->create($research, [
            'entry_type' => $type->value,
            'body' => $validated['body'],
            'owner_admin_id' => $isFollowUp ? $this->researchService->resolveOwner((string) $validated['owner_uuid'])->id : null,
            'due_at' => $isFollowUp ? $validated['due_at'] : null,
            'created_by_admin_id' => $actor->id,
        ]);

        $description = $isFollowUp
            ? $actor->displayName().' added a follow-up for '.$note->owner?->displayName().' due '.$note->due_at?->format('j M Y').': '.Str::limit($note->body, 200)
            : $actor->displayName().' added a note: '.Str::limit($note->body, 200);

        $this->activityLogger->log(
            $research,
            $isFollowUp ? ResearchActivityTypeEnum::FOLLOW_UP_ADDED : ResearchActivityTypeEnum::NOTE_ADDED,
            $description,
            $actor,
        );

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            $isFollowUp ? AuditActionEnum::RESEARCH_FOLLOW_UP_ADDED : AuditActionEnum::RESEARCH_NOTE_ADDED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'note_uuid' => $note->uuid],
            $actor->displayName().' added a '.strtolower($type->label()).' to research: '.$research->title.'.',
            ResearchNote::class,
            $note->uuid,
            ModuleEnums::research_management,
            200,
        );

        return $note;
    }

    public function completeFollowUp(string $researchUuid, string $noteUuid, Admin $actor, Request $request): ResearchNote
    {
        $research = $this->researchService->findForAdmin($researchUuid);
        $note = $this->noteRepository->findForResearch($research, $noteUuid);

        if (! $note instanceof ResearchNote) {
            throw new ApiException('Follow-up not found.', 404);
        }
        if ($note->entry_type !== ResearchEntryTypeEnum::FOLLOW_UP->value) {
            throw new ApiException('Only follow-ups can be marked as done.', 422);
        }
        if ($note->completed_at !== null) {
            return $note;
        }

        $note = $this->noteRepository->update($note, ['completed_at' => now()]);

        $this->activityLogger->log($research, ResearchActivityTypeEnum::FOLLOW_UP_COMPLETED, $actor->displayName().' completed a follow-up: '.Str::limit($note->body, 200), $actor);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_FOLLOW_UP_COMPLETED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'note_uuid' => $note->uuid],
            $actor->displayName().' completed a follow-up on research: '.$research->title.'.',
            ResearchNote::class,
            $note->uuid,
            ModuleEnums::research_management,
            200,
        );

        return $note;
    }

    public function activities(string $researchUuid, int $perPage): LengthAwarePaginator
    {
        return $this->activityRepository->paginateForResearch($this->researchService->findForAdmin($researchUuid), max(1, min($perPage, 100)));
    }
}
