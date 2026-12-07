<?php

namespace App\Services\Research;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\ResearchActivityTypeEnum;
use App\Enums\ResearchFindingFieldEnum;
use App\Enums\ResearchFindingStatusEnum;
use App\Enums\ResearchRunStatusEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Jobs\RunResearchJob;
use App\Models\Admin;
use App\Models\Research;
use App\Models\ResearchFinding;
use App\Models\ResearchResult;
use App\Models\ResearchRun;
use App\Models\ResearchSource;
use App\Repositories\Contracts\Research\ResearchFindingRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchRunRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchSourceRepositoryInterface;
use App\Services\Research\Findings\ExtractionSource;
use App\Services\Research\Findings\ResearchFindingExtractorInterface;
use App\Services\ThirdParty\ResearchSearch\ResearchSearchHit;
use App\Services\ThirdParty\ResearchSearch\ResearchSearchProviderInterface;
use App\Services\ThirdParty\ResearchSearch\ResearchSearchProviderResolver;
use App\Support\UrlDomain;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ResearchRunService
{
    public function __construct(
        private readonly ResearchRepositoryInterface $researchRepository,
        private readonly ResearchRunRepositoryInterface $runRepository,
        private readonly ResearchFindingRepositoryInterface $findingRepository,
        private readonly ResearchSourceRepositoryInterface $sourceRepository,
        private readonly ResearchSearchProviderResolver $searchProviderResolver,
        private readonly ResearchFindingExtractorInterface $findingExtractor,
        private readonly ResearchActivityLogger $activityLogger,
    ) {}

    public function assertCanStart(Admin $actor): void
    {
        $provider = $this->searchProviderResolver->resolve();
        if (! $provider->isConfigured()) {
            throw new ApiException('Web search is not set up yet. Save the research as a draft and run it once search is configured.', 503);
        }

        $limit = (int) config('services.research.daily_run_limit_per_admin');
        if ($limit > 0 && $this->runRepository->countStartedByAdminSince($actor->id, today()) >= $limit) {
            throw new ApiException('You have reached today\'s limit of '.$limit.' research runs. Your saved work is kept; try again tomorrow.', 429);
        }
    }

    public function start(Research $research, Admin $actor, Request $request): ResearchRun
    {
        $this->assertCanStart($actor);

        $research->loadMissing(['constituent', 'country']);
        $query = $this->buildQuery($research);

        if ($query === '' && blank($research->website_url)) {
            throw new ApiException('Add a research question, keywords or a website before running research.', 422);
        }

        $run = $this->runRepository->create($research, [
            'provider' => $this->searchProviderResolver->resolve()->name(),
            'query' => $query,
            'status' => ResearchRunStatusEnum::READY->value,
            'triggered_by_admin_id' => $actor->id,
        ]);

        $this->activityLogger->log($research, ResearchActivityTypeEnum::RUN_STARTED, $actor->displayName().' started a research run.', $actor);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::RESEARCH_RUN_INITIATED,
            $request,
            $actor->uuid,
            ['research_uuid' => $research->uuid, 'run_uuid' => $run->uuid, 'provider' => $run->provider],
            $actor->displayName().' ran research for: '.$research->title.'.',
            ResearchRun::class,
            $run->uuid,
            ModuleEnums::research_management,
            200,
        );

        RunResearchJob::dispatch($run->uuid)->afterCommit();

        return $run;
    }

    /** Called by {@see RunResearchJob}; a failure is stored on the run so the officer sees it and can retry. */
    public function execute(string $runUuid): void
    {
        $run = $this->runRepository->findByUuid($runUuid);
        if (! $run instanceof ResearchRun || $run->status !== ResearchRunStatusEnum::READY->value) {
            return;
        }

        $research = $run->research;
        $this->runRepository->update($run, ['status' => ResearchRunStatusEnum::SEARCHING->value, 'started_at' => now()]);

        $provider = $this->searchProviderResolver->resolve();
        $websiteHit = filled($research->website_url) ? $this->fetchWebsite($provider, (string) $research->website_url, $run) : null;
        $searchFailed = false;
        $hits = [];

        if ($run->query !== '') {
            try {
                $hits = $provider->search($run->query, (int) config('services.research.max_results'));
            } catch (\Throwable $th) {
                Log::warning('Research run failed.', ['run_uuid' => $run->uuid, 'provider' => $run->provider, 'message' => $th->getMessage()]);
                $searchFailed = true;
            }
        }

        if ($searchFailed && $websiteHit === null) {
            $this->runRepository->update($run, [
                'status' => ResearchRunStatusEnum::FAILED->value,
                'error' => 'The search service could not complete this run. Refine the search or try again.',
                'completed_at' => now(),
            ]);
            $this->activityLogger->log($research, ResearchActivityTypeEnum::RUN_FAILED, 'Research run failed. Existing work was kept; the search can be run again.');

            return;
        }

        if ($websiteHit !== null) {
            $websiteKey = $this->comparableUrl($websiteHit->url);
            $hits = [$websiteHit, ...array_values(array_filter($hits, fn (ResearchSearchHit $hit): bool => $this->comparableUrl($hit->url) !== $websiteKey))];
        }

        $maxCharacters = (int) config('services.research.max_content_characters');
        $now = now();
        $rows = array_map(fn (ResearchSearchHit $hit, int $index): array => [
            'position' => $index + 1,
            'title' => Str::limit($hit->title, 1000, ''),
            'url' => Str::limit($hit->url, 2000, ''),
            'domain' => UrlDomain::of($hit->url) ?? '',
            'snippet' => $hit->snippet,
            'content' => $hit->content === null ? null : Str::limit($hit->content, $maxCharacters, ''),
            'potential_fields' => $this->findingExtractor->potentialFields($research, $hit->content ?? $hit->snippet),
            'published_at' => $this->dateOrNull($hit->publishedAt),
            'retrieved_at' => $hit->content === null ? null : $now,
            'is_selected' => false,
        ], $hits, array_keys($hits));

        $notRetrieved = count(array_filter($rows, fn (array $row): bool => $row['retrieved_at'] === null));

        DB::transaction(function () use ($run, $rows, $notRetrieved, $research, $searchFailed): void {
            if ($rows !== []) {
                $this->runRepository->createResults($run, $rows);
            }

            $this->runRepository->update($run, [
                'status' => ($searchFailed || ($rows !== [] && $notRetrieved === count($rows)))
                    ? ResearchRunStatusEnum::PARTIAL->value
                    : ResearchRunStatusEnum::COMPLETED->value,
                'error' => $searchFailed ? 'The web search could not complete; only the supplied website is shown. Refine the search or try again.' : null,
                'results_count' => count($rows),
                'completed_at' => now(),
            ]);

            $description = $rows === []
                ? 'Research run completed. No results were found; refine the criteria or add sources manually.'
                : 'Research run completed. '.count($rows).' '.Str::plural('result', count($rows)).' found'
                    .($notRetrieved > 0 ? '; '.$notRetrieved.' could not be retrieved and remain available as links.' : '.')
                    .($searchFailed ? ' The web search failed, so only the supplied website is shown.' : '');
            $this->activityLogger->log($research, ResearchActivityTypeEnum::RUN_COMPLETED, $description);
            $this->activityLogger->markInReview($research);
        });
    }

    /** An unreadable or failed website still comes back as a link, shown as "Source not retrieved". */
    private function fetchWebsite(ResearchSearchProviderInterface $provider, string $url, ResearchRun $run): ResearchSearchHit
    {
        try {
            return $provider->fetch($url);
        } catch (\Throwable $th) {
            Log::warning('Research website retrieval failed.', ['run_uuid' => $run->uuid, 'provider' => $run->provider, 'message' => $th->getMessage()]);

            return new ResearchSearchHit(UrlDomain::of($url) ?? $url, $url, null, null);
        }
    }

    private function comparableUrl(string $url): string
    {
        return rtrim((UrlDomain::of($url) ?? '').(string) parse_url($url, PHP_URL_PATH), '/');
    }

    public function findRun(string $researchUuid, string $runUuid): ResearchRun
    {
        $research = $this->findResearch($researchUuid);
        $run = $this->runRepository->findForResearch($research, $runUuid);

        if (! $run instanceof ResearchRun) {
            throw new ApiException('Research run not found.', 404);
        }

        return $run->setRelation('research', $research);
    }

    public function findResult(string $researchUuid, string $runUuid, string $resultUuid): ResearchResult
    {
        $result = $this->runRepository->findResult($this->findRun($researchUuid, $runUuid), $resultUuid);

        if (! $result instanceof ResearchResult) {
            throw new ApiException('Research result not found.', 404);
        }

        return $result;
    }

    /**
     * "Review Selected": extracts suggested findings from the chosen results, numbered as Source 1..N in selection order.
     *
     * @param  list<string>  $resultUuids
     * @return array<string, mixed>
     */
    public function review(string $researchUuid, string $runUuid, array $resultUuids): array
    {
        $run = $this->findRun($researchUuid, $runUuid);
        $research = $run->research->loadMissing(['constituent', 'country']);

        if (! ResearchRunStatusEnum::from($run->status)->isFinished() || $run->status === ResearchRunStatusEnum::FAILED->value) {
            throw new ApiException('This research run has no results to review yet.', 422);
        }

        $known = $run->results->pluck('uuid')->all();
        $unknown = array_diff($resultUuids, $known);
        if ($unknown !== []) {
            throw new ApiException('Some selected results do not belong to this research run.', 422, ['result_uuids' => array_values($unknown)]);
        }

        $selected = $this->runRepository->selectResults($run, $resultUuids)
            ->sortBy(fn (ResearchResult $result): int => (int) array_search($result->uuid, $resultUuids, true))
            ->values();

        $sources = $selected->map(fn (ResearchResult $result, int $index): ExtractionSource => new ExtractionSource(
            $index + 1,
            $result->uuid,
            $result->title,
            $result->snippet,
            $result->content,
        ))->all();

        $outcome = $this->findingExtractor->extract($research, $sources);
        $supported = $this->findingExtractor->supportedFields();
        $findings = array_values(array_filter($outcome->findings, fn ($finding): bool => in_array($finding->field, $supported, true)));
        $resultIds = $selected->pluck('id', 'uuid');

        DB::transaction(function () use ($run, $outcome, $findings, $resultIds, $research, $selected): void {
            $this->findingRepository->syncSuggestedForRun($run, array_map(fn ($finding): array => [
                'research_result_id' => $resultIds[$finding->resultUuid] ?? null,
                'field' => $finding->field->value,
                'suggested_value' => $finding->value,
                'evidence' => $finding->evidence,
                'has_conflict' => $finding->hasConflict,
                'status' => ResearchFindingStatusEnum::SUGGESTED->value,
            ], $findings));

            $this->runRepository->update($run, [
                'summary' => $outcome->summary,
                'identity_match' => $this->identityMatch($research, $selected),
                'reviewed_at' => now(),
            ]);
        });

        return $this->reviewPayload($researchUuid, $runUuid);
    }

    /**
     * @return array<string, mixed>
     */
    public function reviewPayload(string $researchUuid, string $runUuid): array
    {
        $run = $this->findRun($researchUuid, $runUuid);
        $research = $run->research->loadMissing('constituent');
        $sourceNumbers = $run->results->where('is_selected', true)->values()
            ->mapWithKeys(fn (ResearchResult $result, int $index): array => [$result->id => $index + 1]);

        return [
            'run' => $run,
            'research' => $research,
            'findings' => $this->findingRepository->listForRun($run),
            'source_numbers' => $sourceNumbers->all(),
            'selected_results' => $run->results->where('is_selected', true)->values(),
        ];
    }

    /**
     * "Save Accepted Findings": applies each officer decision; kept findings get their result saved as a source.
     *
     * @param  list<array{uuid: string, action: string, value?: string|null}>  $decisions
     * @return Collection<int, ResearchFinding>
     */
    public function saveFindings(string $researchUuid, array $decisions, Admin $actor, Request $request): Collection
    {
        $research = $this->findResearch($researchUuid);
        $findings = $this->findingRepository->findManyForResearch($research, array_column($decisions, 'uuid'))->keyBy('uuid');

        $missing = array_values(array_diff(array_column($decisions, 'uuid'), $findings->keys()->all()));
        if ($missing !== []) {
            throw new ApiException('Some findings do not belong to this research.', 422, ['finding_uuids' => $missing]);
        }

        DB::transaction(function () use ($decisions, $findings, $research, $actor, $request): void {
            $counts = ['accepted' => 0, 'edited' => 0, 'dismissed' => 0];

            foreach ($decisions as $decision) {
                /** @var ResearchFinding $finding */
                $finding = $findings[$decision['uuid']];
                $status = ResearchFindingStatusEnum::from(match ($decision['action']) {
                    'accept' => ResearchFindingStatusEnum::ACCEPTED->value,
                    'edit' => ResearchFindingStatusEnum::EDITED->value,
                    default => ResearchFindingStatusEnum::DISMISSED->value,
                });

                $value = match ($status) {
                    ResearchFindingStatusEnum::ACCEPTED => $finding->suggested_value,
                    ResearchFindingStatusEnum::EDITED => $decision['value'] ?? null,
                    default => null,
                };

                $sourceId = $status === ResearchFindingStatusEnum::DISMISSED ? null : $this->retainSource($research, $finding, $actor)?->id;

                $this->findingRepository->update($finding, [
                    'status' => $status->value,
                    'value' => $value,
                    'research_source_id' => $sourceId ?? $finding->research_source_id,
                    'reviewed_by_admin_id' => $actor->id,
                    'reviewed_at' => now(),
                ]);

                if ($finding->field === ResearchFindingFieldEnum::APPLICATION_DEADLINE->value && $status !== ResearchFindingStatusEnum::DISMISSED) {
                    $this->applyDeadline($research, $value);
                }

                $counts[$status->value]++;

                $label = strtolower(ResearchFindingFieldEnum::tryFrom($finding->field)?->label() ?? $finding->field);
                $this->activityLogger->log(
                    $research,
                    ResearchActivityTypeEnum::FINDING_REVIEWED,
                    $actor->displayName().' '.$status->value.' the '.$label.' finding.'.($sourceId !== null ? ' Source retained.' : ''),
                    $actor,
                );
            }

            $this->activityLogger->markInReview($research);

            GeneralHelper::storeAuditLog(
                UserTypeEnum::ADMIN,
                AuditActionEnum::RESEARCH_FINDINGS_UPDATED,
                $request,
                $actor->uuid,
                ['research_uuid' => $research->uuid, ...$counts],
                $actor->displayName().' saved reviewed findings on research: '.$research->title.'.',
                Research::class,
                $research->uuid,
                ModuleEnums::research_management,
                200,
            );
        });

        return $this->findingRepository->listKeptForResearch($research);
    }

    /**
     * @return Collection<int, ResearchFinding>
     */
    public function keptFindings(string $researchUuid): Collection
    {
        return $this->findingRepository->listKeptForResearch($this->findResearch($researchUuid));
    }

    /** Only the search terms leave the system: constituent name, research question and location, never notes or profile data. */
    private function buildQuery(Research $research): string
    {
        $name = $research->constituent?->displayName();
        $keywords = trim((string) preg_replace('/\s*;\s*/', ' ', (string) $research->research_question));

        $parts = array_filter([
            filled($name) ? '"'.$name.'"' : null,
            $keywords !== '' ? $keywords : null,
            $research->state,
            $research->country?->name,
        ]);

        return Str::limit(trim(implode(' ', $parts)), 380, '');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ResearchResult>  $selected
     * @return array{confirmed: bool, matched_on: list<string>}
     */
    private function identityMatch(Research $research, \Illuminate\Support\Collection $selected): array
    {
        $haystack = mb_strtolower($selected->map(fn (ResearchResult $r): string => $r->title.' '.($r->content ?? $r->snippet ?? ''))->implode(' '));
        $contains = fn (?string $needle): bool => filled($needle) && str_contains($haystack, mb_strtolower(trim((string) $needle)));

        $matched = [];
        if ($contains($research->constituent?->displayName())) {
            $matched[] = 'name';
        }
        if ($contains($research->state) || $contains($research->country?->name)) {
            $matched[] = 'location';
        }

        $domains = array_filter([UrlDomain::of($research->website_url), UrlDomain::of($research->constituent?->website)]);
        if ($domains !== [] && $selected->contains(fn (ResearchResult $r): bool => in_array($r->domain, $domains, true))) {
            $matched[] = 'website';
        }

        return [
            'confirmed' => in_array('name', $matched, true) && count($matched) >= 2,
            'matched_on' => $matched,
        ];
    }

    private function retainSource(Research $research, ResearchFinding $finding, Admin $actor): ?ResearchSource
    {
        $result = $finding->result;
        if (! $result instanceof ResearchResult) {
            return null;
        }

        return $this->sourceRepository->findForResult($research, $result->id)
            ?? $this->sourceRepository->create($research, [
                'research_result_id' => $result->id,
                'title' => $result->title,
                'url' => $result->url,
                'domain' => $result->domain,
                'evidence_note' => $finding->evidence,
                'retrieved_at' => $result->retrieved_at,
                'checked_at' => today(),
                'added_by_admin_id' => $actor->id,
            ]);
    }

    /** A deadline the officer kept but that is not a real date stays "Unconfirmed" rather than being guessed. */
    private function applyDeadline(Research $research, ?string $value): void
    {
        $date = $this->dateOrNull($value);

        $this->researchRepository->update($research, [
            'deadline_at' => $date,
            'deadline_status' => $date === null ? 'unconfirmed' : 'confirmed',
        ]);
    }

    private function dateOrNull(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function findResearch(string $uuid): Research
    {
        $research = $this->researchRepository->findByUuid($uuid);

        if (! $research instanceof Research) {
            throw new ApiException('Research not found.', 404);
        }

        return $research;
    }
}
