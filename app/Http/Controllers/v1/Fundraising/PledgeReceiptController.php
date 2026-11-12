<?php

namespace App\Http\Controllers\v1\Fundraising;

use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Models\PledgePayment;
use App\Services\Fundraising\PledgeReceiptService;
use Illuminate\Http\Request;

/**
 * Streams a pledge payment receipt PDF from a signed URL - the pledge equivalent of
 * {@see DonationReceiptController}. No Bearer token needed: it's opened directly from an
 * emailed link (or a freshly fetched one, see PledgePaymentResource::receipt_url), and the
 * `signed` middleware validates the URL's signature instead.
 */
class PledgeReceiptController extends Controller
{
    public function __construct(private readonly PledgeReceiptService $receiptService) {}

    public function download(Request $request, string $uuid)
    {
        try {
            $payment = PledgePayment::query()->with(['pledge.campaign'])->where('uuid', $uuid)->first();

            if (! $payment instanceof PledgePayment) {
                throw new ApiException('Payment not found.', 404);
            }

            return $this->receiptService->render($payment);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Fundraising\PledgeReceiptController@download');
        }
    }
}
