<?php

namespace App\Http\Controllers\v1\AdvanceBoulevard;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdvanceBoulevard\ContactUsRequest;
use App\Responser\JsonResponser;
use App\Services\AdvanceBoulevard\ContactMessageService;

/**
 * Advance Boulevard's own public marketing website "Contact Us" form - a separate site from
 * Advance Impact's own marketing website, and from the Advance Impact SaaS application's
 * Institution/Workspace tenants entirely. See routes/advance-boulevard.php.
 */
class ContactController extends Controller
{
    public function __construct(private readonly ContactMessageService $contactMessageService) {}

    public function store(ContactUsRequest $request)
    {
        try {
            $this->contactMessageService->submit($request->validated(), $request);

            return JsonResponser::send(false, 'Message sent. We respond within 24-48 business hours.', null, 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\ContactController@store');
        }
    }
}
