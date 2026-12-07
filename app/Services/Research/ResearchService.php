<?php

namespace App\Services\Research;

use App\Enums\AuditActionEnum;
use App\Enums\CurrencyEnum;
use App\Enums\ModuleEnums;
use App\Enums\ResearchActivityTypeEnum;
use App\Enums\ResearchAssessmentResponseEnum;
use App\Enums\ResearchDecisionEnum;
use App\Enums\ResearchEntryTypeEnum;
use App\Enums\ResearchFindingFieldEnum;
use App\Enums\ResearchFindingStatusEnum;
use App\Enums\ResearchOriginEnum;
use App\Enums\ResearchStatusEnum;
use App\Enums\ResearchTypeEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Models\Admin;
use App\Models\Research;
use App\Models\ResearchDecision;
use App\Models\ResearchRun;
use App\Models\User;
use App\Repositories\Contracts\Admin\AdminRepositoryInterface;
use App\Repositories\Contracts\Country\CountryRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchAssessmentRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchDecisionRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchNoteRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchSourceRepositoryInterface;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use App\Services\Research\Findings\ResearchFindingExtractorInterface;
use App\Services\ThirdParty\ResearchSearch\ResearchSearchProviderResolver;
use App\Support\UrlDomain;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResearchService
{
    /** Focus area choices shown on the Conduct Research screen; officers can still type their own. */
    private const FOCUS_AREA_SUGGESTIONS = [
        'Education', 'Work Experience', 'Skills', 'Certifications', 'Languages', 'Projects', 'Awards',
    ];

    public function __construct(
        private readonly ResearchRepositoryInterface $researchRepository,
        private readonly ResearchAssessmentRepositoryInterface $assessmentRepository,
        private readonly ResearchDecisionRepositoryInterface $decisionRepository,
        private readonly ResearchSourceRepositoryInterface $sourceRepository,
        private readonly ResearchNoteRepositoryInterface $noteRepository,
        private readonly AdminRepositoryInterface $adminRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly CountryRepositoryInterface $countryRepository,
        private readonly ResearchActivityLogger $activityLogger,
        private readonly ResearchRunService $runService,
        private readonly ResearchSearchProviderResolver $searchProviderResolver,
        private readonly ResearchFindingExtractorInterface $findingExtractor,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        $options = fn (array $cases): array => array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);

        $searchConfigured = false;
        $searchProvider = (string) config('services.research.search_provider');
        try {
            $provider = $this->searchProviderResolver->resolve();
            $searchProvider = $provider->name();
            $searchConfigured = $provider->isConfigured();
        } catch (\Throwable) {
        }

        return [
            'research_types' => $options(ResearchTypeEnum::cases()),
            'origins' => $options(ResearchOriginEnum::cases()),
            'statuses' => $options(ResearchStatusEnum::cases()),
            'overview_cards' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'qualified', 'label' => 'Qualified'],
                ['value' => 'overdue_follow_ups', 'label' => 'Overdue Follow-Ups'],
                ['value' => 'deadlines_in_30_days', 'label' => 'Deadline in 30 days'],
            ],
            'assessment' => [
                'eligibility' => $options(ResearchAssessmentResponseEnum::eligibilityOptions()),
                'mission_alignment' => $options(ResearchAssessmentResponseEnum::suitabilityOptions()),
                'capacity' => $options(ResearchAssessmentResponseEnum::suitabilityOptions()),
                'financial_suitability' => $options(ResearchAssessmentResponseEnum::suitabilityOptions()),
            ],
            'decisions' => $options(ResearchDecisionEnum::cases()),
            'entry_types' => $options(ResearchEntryTypeEnum::cases()),
            'finding_statuses' => $options(ResearchFindingStatusEnum::cases()),
            'finding_fields' => array_map(fn (ResearchFindingFieldEnum $field): array => [
                'value' => $field->value,
                'label' => $field->label(),
                'supported' => in_array($field, $this->findingExtractor->supportedFields(), true),
            ], ResearchFindingFieldEnum::cases()),
            'currencies' => CurrencyEnum::values(),
            'focus_area_suggestions' => self::FOCUS_AREA_SUGGESTIONS,
            'countries' => $this->countryRepository->listActive()
                ->map(fn ($country): array => ['uuid' => $country->uuid, 'name' => $country->name, 'iso2' => $country->iso2])
                ->values()->all(),
            'owners' => $this->adminRepository->listActive()
                ->map(fn (Admin $admin): array => ['uuid' => $admin->uuid, 'name' => $admin->displayName(), 'email' => $admin->email])
                ->values()->all(),
            'search' => [
                'provider' => $searchProvider,
                'configured' => $searchConfigured,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function constituentOptions(?string $search): array
    {
        return $this->userRepository->searchConstituentOptions($search, 20)
            ->map(function (User $user): array {
                $country = $user->countryOfOperation ?? $user->countryOfResidence;

                return [
                    'uuid' => $user->uuid,
                    'name' => $user->displayName(),
                    'constituent_type' => $user->constituent_type,
                    'email' => $user->email,
                    'website' => $user->website,
                    'address' => $user->address,
                    'country' => $country === null ? null : ['uuid' => $country->uuid, 'name' => $country->name],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->researchRepository->paginateAdmin($filters, $perPage);
    }

    /**
     * @return array{active: int, qualified: int, overdue_follow_ups: int, deadlines_in_30_days: int}
     */
    public function overview(): array
    {
        return $this->researchRepository->overviewCounts();
    }

    public function findForAdmin(string $uuid): Research
    {
        $research = $this->researchRepository->findByUuid($uuid);

        if (! $research instanceof Research) {
            throw new ApiException('Research not found.', 404);
        }

        return $research;
    }

    /**
     * Conduct Research workspace: "Save as Draft" stores the criteria, "Run Research" also starts a search.
     *
     * @param  array<string, mixed>  $validated
     */
    public function createFromWorkspace(array $validated, Admin $actor, Request $request): Research
    {
        $runResearch = (bool) ($validated['run_research'] ?? false);
        if ($runResearch) {
            $this->runService->assertCanStart($actor);
        }

        $constituent = $this->resolveConstituent($validated['constituent_uuid'] ?? null);
        $attributes = $this->criteriaAttributes($validated);

        $research = DB::transaction(function () use ($attributes, $constituent, $actor, $request): Research {
            $research = $this->researchRepository->create([
                ...$attributes,
                'title' => $this->deriveTitle($constituent, (string) $attributes['research_question']),
                'origin' => ResearchOriginEnum::CONDUCT_RESEARCH->value,
                'user_id' => $constituent?->id,
                'owner_admin_id' => $actor->id,
                'status' => ResearchStatusEnum::NEW->value,
                'created_by' => $actor->uuid,
            ]);

            $this->recordCreation($research, $actor, $request);

            return $research;
        });

        if ($runResearch) {
            $this->runService->start($research, $actor, $request);
        }

        return $this->findForAdmin($research->uuid);
    }

    /**
     * "+ Manual Record": a saved record without a search; its website becomes the first saved source.
     *
     * @param  array<string, mixed>  $validated
     */
    public function createManual(array $validated, Admin $actor, Request $request): Research
    {
        $constituent = $this->resolveConstituent($validated['constituent_uuid'] ?? null);
        $owner = $this->resolveOwner((string) $validated['owner_uuid']);

        $research = DB::transaction(function () use ($validated, $constituent, $owner, $actor, $request): Research {
            $research = $this->researchRepository->create([
                'title' => $validated['title'],
                'research_type' => $validated['research_type'],
                'origin' => ResearchOriginEnum::MANUAL->value,
                'user_id' => $constituent?->id,
                'owner_admin_id' => $owner->id,
                'website_url' => $validated['website_url'] ?? null,
                'summary' => $validated['summary'] ?? null,
                'status' => ResearchStatusEnum::NEW->value,
                'created_by' => $actor->uuid,
            ]);

            if (filled($validated['website_url'] ?? null)) {
                $this->sourceRepository->create($research, [
                    'title' => UrlDomain::of((string) $validated['website_url']) ?? (string) $validated['website_url'],
                    'url' => $validated['website_url'],
                    'domain' => UrlDomain::of((string) $validated['website_url']),
                    'checked_at' => today(),
                    'added_by_admin_id' => $actor->id,
                ]);
            }

            $this->recordCreation($research, $actor, $request);

            return $research;
        });

        return $this->findForAdmin($research->uuid);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function update(string $uuid, array $validated, Admin $actor, Request $request): Research
    {
        $research = $this->findForAdmin($uuid);
        $attributes = $this->criteriaAttributes($validated);

        foreach (['title', 'research_type', 'summary'] as $key) {
            if (array_key_exists($key, $validated)) {
                $attributes[$key] = $validated[$key];
            }
        }

        if (array_key_exists('constituent_uuid', $validated)) {
            $attributes['user_id'] = $this->resolveConstituent($validated['constituent_uuid'])?->id;
        }

        if (filled($validated['owner_uuid'] ?? null)) {
            $attributes['owner_admin_id'] = $this->resolveOwner((string) $validated['owner_uuid'])->id;
        }

        $research = $this->researchRepository->update($research, $attributes);

        $this->activityLogger->log($research, ResearchActivityTypeEnum::RESEARCH_UPDATED, $actor->displayName().' updated the research details.', $actor);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_UPDATED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'fields' => array_keys($attributes)],
            $actor->displayName().' updated a research record: '.$research->title.'.',
            Research::class,
            $research->uuid,
            ModuleEnums::research_management,
            200,
        );

        return $this->findForAdmin($research->uuid);
    }

    /**
     * "Refine Search" and "Continue Research": saves any changed criteria, then starts a new run.
     * Earlier runs and reviewed findings are kept, so a rerun only proposes new findings.
     *
     * @param  array<string, mixed>  $validated
     */
    public function rerun(string $uuid, array $validated, Admin $actor, Request $request): ResearchRun
    {
        $research = $this->findForAdmin($uuid);
        $this->runService->assertCanStart($actor);

        $attributes = $this->criteriaAttributes($validated);
        if (array_key_exists('constituent_uuid', $validated)) {
            $attributes['user_id'] = $this->resolveConstituent($validated['constituent_uuid'])?->id;
        }

        if ($attributes !== []) {
            $research = $this->researchRepository->update($research, $attributes);
        }

        return $this->runService->start($research, $actor, $request);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function recordDecision(string $uuid, array $validated, Admin $actor, Request $request): Research
    {
        $research = $this->findForAdmin($uuid);
        $decision = ResearchDecisionEnum::from((string) $validated['decision']);

        if ($decision === ResearchDecisionEnum::PURSUE) {
            $this->assertQualifiable($research);
        }

        DB::transaction(function () use ($research, $decision, $validated, $actor, $request): void {
            $this->decisionRepository->create($research, [
                'decision' => $decision->value,
                'reason' => $validated['reason'],
                'follow_up_at' => $validated['follow_up_at'] ?? null,
                'decided_by_admin_id' => $actor->id,
            ]);

            $this->researchRepository->update($research, ['status' => $decision->resultingStatus()->value]);

            if ($decision === ResearchDecisionEnum::REVISIT_LATER) {
                $this->noteRepository->create($research, [
                    'entry_type' => ResearchEntryTypeEnum::FOLLOW_UP->value,
                    'body' => 'Revisit research: '.$validated['reason'],
                    'owner_admin_id' => $research->owner_admin_id ?? $actor->id,
                    'due_at' => $validated['follow_up_at'],
                    'created_by_admin_id' => $actor->id,
                ]);
            }

            $this->activityLogger->log(
                $research,
                ResearchActivityTypeEnum::DECISION_RECORDED,
                $actor->displayName().' recorded a decision: '.$decision->label().'. Status is now '.$decision->resultingStatus()->label().'.',
                $actor,
            );

            GeneralHelper::storeAuditLog(
                UserTypeEnum::ADMIN,
                AuditActionEnum::RESEARCH_DECISION_LOGGED,
                $request,
                $actor->uuid,
                ['research_uuid' => $research->uuid, 'decision' => $decision->value],
                $actor->displayName().' recorded "'.$decision->label().'" on research: '.$research->title.'.',
                ResearchDecision::class,
                $research->uuid,
                ModuleEnums::research_management,
                200,
            );
        });

        return $this->findForAdmin($research->uuid);
    }

    /**
     * @return Collection<int, ResearchDecision>
     */
    public function decisions(string $uuid): Collection
    {
        return $this->decisionRepository->listForResearch($this->findForAdmin($uuid));
    }

    public function resolveOwner(string $adminUuid): Admin
    {
        $owner = $this->adminRepository->listActive()->firstWhere('uuid', $adminUuid);

        if (! $owner instanceof Admin) {
            throw new ApiException('The selected owner is not an active admin you can assign.', 422);
        }

        return $owner;
    }

    /**
     * Qualification needs a linked constituent, an owner, a saved assessment and at least one saved source.
     */
    private function assertQualifiable(Research $research): void
    {
        $missing = [];

        if ($research->user_id === null) {
            $missing[] = 'a linked constituent';
        }
        if ($research->owner_admin_id === null) {
            $missing[] = 'an assigned owner';
        }
        if ($this->assessmentRepository->countForResearch($research) === 0) {
            $missing[] = 'a saved assessment';
        }
        if ($this->sourceRepository->countForResearch($research) === 0) {
            $missing[] = 'at least one saved source';
        }

        if ($missing !== []) {
            throw new ApiException('This research cannot be qualified yet. It still needs '.$this->humanList($missing).'.', 422, ['missing' => $missing]);
        }
    }

    /**
     * Only the keys present in the request are returned, so a PATCH never blanks fields it did not send.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function criteriaAttributes(array $validated): array
    {
        $attributes = [];

        foreach (['research_type', 'research_question', 'state', 'website_url', 'currency', 'funding_amount'] as $key) {
            if (array_key_exists($key, $validated)) {
                $attributes[$key] = $validated[$key];
            }
        }

        if (array_key_exists('focus_areas', $validated)) {
            $attributes['focus_areas'] = $validated['focus_areas'] === null
                ? null
                : array_values(array_unique(array_filter(array_map('trim', (array) $validated['focus_areas']))));
        }

        if (array_key_exists('country_uuid', $validated)) {
            $attributes['country_id'] = filled($validated['country_uuid'])
                ? $this->countryRepository->findByUuid((string) $validated['country_uuid'])?->id
                : null;
        }

        return $attributes;
    }

    private function resolveConstituent(?string $uuid): ?User
    {
        if (blank($uuid)) {
            return null;
        }

        $user = $this->userRepository->findByUuid((string) $uuid);
        if (! $user instanceof User) {
            throw new ApiException('Constituent not found.', 404);
        }

        return $user;
    }

    private function deriveTitle(?User $constituent, string $researchQuestion): string
    {
        $firstKeyword = trim((string) Str::of($researchQuestion)->explode(';')->first());
        $parts = array_filter([$constituent?->displayName(), $firstKeyword !== '' ? Str::ucfirst($firstKeyword) : null]);

        return Str::limit(implode(' - ', $parts) ?: 'Untitled research', 250, '');
    }

    private function recordCreation(Research $research, Admin $actor, Request $request): void
    {
        $this->activityLogger->log($research, ResearchActivityTypeEnum::RESEARCH_CREATED, $actor->displayName().' created this research record.', $actor);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_CREATED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'title' => $research->title],
            $actor->displayName().' created a research record: '.$research->title.'.',
            Research::class,
            $research->uuid,
            ModuleEnums::research_management,
            200,
        );
    }

    /**
     * @param  list<string>  $items
     */
    private function humanList(array $items): string
    {
        if (count($items) <= 1) {
            return $items[0] ?? '';
        }

        return implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }
}
