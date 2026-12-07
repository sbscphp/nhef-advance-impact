<?php

namespace App\Http\Controllers\v1\Admin\Research;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Research\CreateResearchNoteRequest;
use App\Http\Requests\Admin\Research\CreateResearchSourceRequest;
use App\Http\Requests\Admin\Research\ResearchNoteListRequest;
use App\Http\Resources\Admin\Research\ResearchActivityResource;
use App\Http\Resources\Admin\Research\ResearchNoteResource;
use App\Http\Resources\Admin\Research\ResearchSourceResource;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\Research\ResearchEvidenceService;
use Illuminate\Http\Request;

/** Sources & Activity tab. */
class ResearchActivityController extends Controller
{
    public function __construct(
        private readonly ResearchEvidenceService $evidenceService,
    ) {}

    public function sources(string $uuid)
    {
        try {
            return JsonResponser::send(false, 'Sources retrieved.', ResearchSourceResource::collection($this->evidenceService->sources($uuid))->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchActivityController@sources');
        }
    }

    public function storeSource(CreateResearchSourceRequest $request, string $uuid)
    {
        try {
            $validated = $request->validated();
            if ($request->hasFile('file')) {
                $validated['file'] = $request->file('file');
            }

            $source = $this->evidenceService->addSource($uuid, $validated, $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Source saved.', ResearchSourceResource::make($source)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchActivityController@storeSource');
        }
    }

    public function notes(ResearchNoteListRequest $request, string $uuid)
    {
        try {
            $paginator = $this->evidenceService->notes($uuid, $request->validated());

            $payload = $paginator->toArray();
            $payload['data'] = ResearchNoteResource::collection($paginator)->resolve();

            return JsonResponser::send(false, 'Notes and follow-ups retrieved.', $payload);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchActivityController@notes');
        }
    }

    public function storeNote(CreateResearchNoteRequest $request, string $uuid)
    {
        try {
            $note = $this->evidenceService->addNote($uuid, $request->validated(), $this->requireAdmin($request), $request);
            $message = $note->entry_type === 'follow_up' ? 'Follow-up saved.' : 'Note saved.';

            return JsonResponser::send(false, $message, ResearchNoteResource::make($note)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchActivityController@storeNote');
        }
    }

    public function completeFollowUp(Request $request, string $uuid, string $noteUuid)
    {
        try {
            $note = $this->evidenceService->completeFollowUp($uuid, $noteUuid, $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Follow-up marked as done.', ResearchNoteResource::make($note)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchActivityController@completeFollowUp');
        }
    }

    public function activities(Request $request, string $uuid)
    {
        try {
            $paginator = $this->evidenceService->activities($uuid, (int) $request->query('per_page', 20));

            $payload = $paginator->toArray();
            $payload['data'] = ResearchActivityResource::collection($paginator)->resolve();

            return JsonResponser::send(false, 'Activity retrieved.', $payload);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchActivityController@activities');
        }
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
