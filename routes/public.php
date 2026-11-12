<?php

use App\Http\Controllers\v1\Communications\MailTrackingController;
use App\Http\Controllers\v1\Communications\MailUnsubscribeController;
use App\Http\Controllers\v1\ConstituentManagement\InstitutionController;
use App\Http\Controllers\v1\Events\EventController;
use App\Http\Controllers\v1\Events\EventRegistrationPaymentController;
use App\Http\Controllers\v1\Fundraising\CampaignController;
use App\Http\Controllers\v1\Fundraising\DonationPaymentController;
use App\Http\Controllers\v1\Fundraising\DonationReceiptController;
use App\Http\Controllers\v1\Fundraising\PaymentController;
use App\Http\Controllers\v1\Fundraising\PledgeReceiptController;
use App\Http\Controllers\v1\Recognition\LeaderboardController;
use App\Http\Controllers\v1\Stats\PlatformStatsController;
use App\Http\Controllers\v1\Webhooks\PaystackWebhookController;
use App\Http\Controllers\v1\Webhooks\StripeWebhookController;
use App\Http\Controllers\v1\Workspace\WorkspaceLookupController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name', 'nhef-nexus'),
            'timestamp' => now()->toISOString(),
        ]);
    });

    Route::get('workspaces/{slug}', [WorkspaceLookupController::class, 'show'])->middleware('throttle:30,1');

    Route::post('webhooks/paystack', [PaystackWebhookController::class, 'handle']);
    Route::post('webhooks/stripe', [StripeWebhookController::class, 'handle']);

    // Shared by the authenticated customer flow and the guest donor flow; no account needed.
    // auth.attempt resolves the viewer when present, so a signed-in donor's own institution
    // can scope the listing below.
    Route::prefix('campaigns')->middleware('auth.attempt')->group(function () {
        Route::get('/', [CampaignController::class, 'index']);
        Route::get('/{uuid}', [CampaignController::class, 'show']);
        Route::get('/{uuid}/donors', [CampaignController::class, 'donors']);
    });

    Route::post('pledges/payments/{reference}/verify', [PaymentController::class, 'verify']);
    Route::post('donations/payments/{reference}/verify', [DonationPaymentController::class, 'verify']);

    // Shared by the authenticated customer flow and the guest registration flow; no account
    // needed. auth.attempt resolves the viewer when present, same as campaigns above.
    Route::prefix('events')->middleware('auth.attempt')->group(function () {
        Route::get('/', [EventController::class, 'index']);
        Route::get('/{uuid}', [EventController::class, 'show']);
    });

    Route::post('events/registrations/payments/{reference}/verify', [EventRegistrationPaymentController::class, 'verify']);

    // Landing page's "Join Your University Community" directory; no account needed.
    Route::get('institutions', [InstitutionController::class, 'index']);

    // Landing page's top banner stat cards; no account needed.
    Route::get('platform-stats', [PlatformStatsController::class, 'overview']);

    // Matches RequestResponseEncryptionMiddleware::BYPASS_REGEX: opened from an emailed link
    // with no X-ClientKey header, so the `signed` middleware's signature is the credential.
    Route::get('public/receipts/{uuid}/download', [DonationReceiptController::class, 'download'])
        ->middleware('signed')
        ->name('receipts.download');

    // Pledge equivalent of the donation receipt route above - same signed-URL reasoning.
    Route::get('public/pledge-receipts/{uuid}/download', [PledgeReceiptController::class, 'download'])
        ->middleware('signed')
        ->name('pledge-receipts.download');

    Route::get('public/recognition/leaderboard', [LeaderboardController::class, 'index']);

    // Matches RequestResponseEncryptionMiddleware::BYPASS_REGEX: opened directly from an emailed
    // link/image with no X-ClientKey header, so the `signed` middleware's signature is the credential.
    Route::get('public/mails/{mailUuid}/track/{recipientUuid}', [MailTrackingController::class, 'track'])
        ->middleware('signed')
        ->name('mails.track');
    Route::get('public/mails/unsubscribe/{recipientUuid}', [MailUnsubscribeController::class, 'unsubscribe'])
        ->middleware('signed')
        ->name('mails.unsubscribe');
});
