<?php

namespace App\Http\Controllers\v1\AdvanceBoulevard;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdvanceBoulevard\NewsletterSubscribeRequest;
use App\Responser\JsonResponser;
use App\Services\AdvanceBoulevard\NewsletterService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function __construct(private readonly NewsletterService $newsletterService) {}

    public function subscribe(NewsletterSubscribeRequest $request)
    {
        try {
            $this->newsletterService->subscribe($request->validated('email'), $request);

            return JsonResponser::send(false, 'Thanks for subscribing. You will get our updates by email.', null, 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\NewsletterController@subscribe');
        }
    }

    /** Opened from the emailed link; the `signed` middleware's signature is the credential. */
    public function unsubscribe(Request $request, string $subscriberUuid): View
    {
        $this->newsletterService->unsubscribe($subscriberUuid, $request);

        return view('advance-boulevard.newsletter-unsubscribed');
    }
}
