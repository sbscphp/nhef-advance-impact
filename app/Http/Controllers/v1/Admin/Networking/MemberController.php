<?php

namespace App\Http\Controllers\v1\Admin\Networking;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Networking\NetworkingMemberProfileResource;
use App\Http\Resources\Networking\NetworkingMemberSummaryResource;
use App\Responser\JsonResponser;
use App\Services\Networking\NetworkingService;
use Illuminate\Http\Request;

/** Backs the Networking "View Member" screen and its Mentees / Mentors "See all" links. */
class MemberController extends Controller
{
    public function __construct(private readonly NetworkingService $networkingService) {}

    public function show(string $uuid)
    {
        try {
            $member = $this->networkingService->getMemberProfileForAdmin($uuid);

            return JsonResponser::send(false, 'Member retrieved.', NetworkingMemberProfileResource::make($member)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Networking\MemberController@show');
        }
    }

    public function mentees(Request $request, string $uuid)
    {
        return $this->mentorships($request, $uuid, 'mentee', 'Mentees retrieved.');
    }

    public function mentors(Request $request, string $uuid)
    {
        return $this->mentorships($request, $uuid, 'mentor', 'Mentors retrieved.');
    }

    private function mentorships(Request $request, string $uuid, string $side, string $message)
    {
        try {
            $paginator = $this->networkingService->paginateMemberMentorshipsForAdmin($uuid, $side, $request->query());

            $payload = $paginator->toArray();
            $payload['data'] = $paginator->getCollection()
                ->map(fn ($match) => (new NetworkingMemberSummaryResource($match, $side))->resolve())
                ->all();

            return JsonResponser::send(false, $message, $payload);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Networking\MemberController@'.$side.'s');
        }
    }
}
