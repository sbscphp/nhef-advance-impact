<?php

namespace App\Http\Controllers\v1\Admin\Research;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Research\RerunResearchRequest;
use App\Http\Requests\Admin\Research\ReviewResearchResultsRequest;
use App\Http\Requests\Admin\Research\SaveResearchFindingsRequest;
use App\Http\Resources\Admin\Research\ResearchFindingResource;
use App\Http\Resources\Admin\Research\ResearchResultResource;
use App\Http\Resources\Admin\Research\ResearchRunResource;
use App\Models\Admin;
use App\Models\ResearchFinding;
use App\Models\ResearchResult;
use App\Responser\JsonResponser;
use App\Services\Research\ResearchRunService;
use App\Services\Research\ResearchService;
use Illuminate\Http\Request;

class ResearchRunController extends Controller
{
    public function __construct(
        private readonly ResearchService $researchService,
        private readonly ResearchRunService $runService,
    ) {}

    public function store(RerunResearchRequest $request, string $uuid)
    {
        try {
            $run = $this->researchService->rerun($uuid, $request->validated(), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Research started.', ResearchRunResource::make($run)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@store');
        }
    }

    public function show(string $uuid, string $runUuid)
    {
        try {
            return JsonResponser::send(false, 'Research run retrieved.', ResearchRunResource::make($this->runService->findRun($uuid, $runUuid))->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@show');
        }
    }

    public function showResult(string $uuid, string $runUuid, string $resultUuid)
    {
        try {
            $result = $this->runService->findResult($uuid, $runUuid, $resultUuid);

            return JsonResponser::send(false, 'Research source retrieved.', ResearchResultResource::make($result)->withContent()->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@showResult');
        }
    }

    public function review(ReviewResearchResultsRequest $request, string $uuid, string $runUuid)
    {
        try {
            $payload = $this->runService->review($uuid, $runUuid, $request->validated('result_uuids'));

            return JsonResponser::send(false, 'Suggested findings prepared.', $this->reviewResponse($payload));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@review');
        }
    }

    public function findings(string $uuid, string $runUuid)
    {
        try {
            return JsonResponser::send(false, 'Suggested findings retrieved.', $this->reviewResponse($this->runService->reviewPayload($uuid, $runUuid)));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@findings');
        }
    }

    public function saveFindings(SaveResearchFindingsRequest $request, string $uuid)
    {
        try {
            $kept = $this->runService->saveFindings($uuid, $request->validated('findings'), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Findings saved.', ResearchFindingResource::collection($kept)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@saveFindings');
        }
    }

    public function keptFindings(string $uuid)
    {
        try {
            return JsonResponser::send(false, 'Findings retrieved.', ResearchFindingResource::collection($this->runService->keptFindings($uuid))->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchRunController@keptFindings');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function reviewResponse(array $payload): array
    {
        $run = $payload['run'];
        $research = $payload['research'];
        $match = $run->identity_match ?? ['confirmed' => false, 'matched_on' => []];
        $matchedOn = $match['matched_on'] ?? [];

        return [
            'research' => [
                'uuid' => $research->uuid,
                'title' => $research->title,
                'constituent_name' => $research->constituent?->displayName(),
            ],
            'run_uuid' => $run->uuid,
            'identity_match' => [
                'confirmed' => (bool) ($match['confirmed'] ?? false),
                'matched_on' => $matchedOn,
                'label' => ($match['confirmed'] ?? false)
                    ? 'Match confirmed by '.$this->humanList($matchedOn)
                    : 'Match not confirmed. Check the name, location and website before saving findings.',
            ],
            'findings' => $payload['findings']
                ->map(fn (ResearchFinding $finding) => ResearchFindingResource::make($finding)->withSourceNumbers($payload['source_numbers'])->resolve())
                ->values()
                ->all(),
            'summary' => $run->summary ?? [],
            // One entry per Figma card; finding_uuids lets the FE list each source's findings inside its card.
            'sources' => $payload['selected_results']
                ->map(fn (ResearchResult $result, int $index): array => [
                    'number' => $index + 1,
                    'uuid' => $result->uuid,
                    'title' => $result->title,
                    'url' => $result->url,
                    'domain' => $result->domain,
                    'snippet' => $result->snippet,
                    'potential_fields' => $result->potential_fields ?? [],
                    'is_retrieved' => $result->retrieved_at !== null,
                    'retrieved_at' => $result->retrieved_at?->toIso8601String(),
                    'finding_uuids' => $payload['findings']
                        ->where('research_result_id', $result->id)
                        ->pluck('uuid')
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  list<string>  $items
     */
    private function humanList(array $items): string
    {
        return count($items) <= 1
            ? ($items[0] ?? '')
            : implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }

    private function requireAdmin(Request $request): Admin
    {
        $admin = $request->user();
        if (! $admin instanceof Admin) {
            abort(403, 'Forbidden.');
        }

        return $admin;
    }
}
