<?php

namespace App\Http\Controllers\v1\Admin\Communications;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\Communications\SegmentOptionsService;
use Illuminate\Http\Request;

class SegmentOptionsController extends Controller
{
    public function __construct(private readonly SegmentOptionsService $segmentOptionsService) {}

    public function index(Request $request)
    {
        try {
            $admin = $this->requireAdmin($request);

            return JsonResponser::send(false, 'Segment options retrieved.', $this->segmentOptionsService->forAdmin($admin));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Communications\SegmentOptionsController@index');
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
