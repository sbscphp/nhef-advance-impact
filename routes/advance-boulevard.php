<?php

use App\Http\Controllers\v1\AdvanceBoulevard\ContactController;
use App\Http\Controllers\v1\AdvanceBoulevard\NewsletterController;
use App\Http\Controllers\v1\AdvanceBoulevard\TrainingBookingController;
use Illuminate\Support\Facades\Route;

/**
 * Advance Boulevard's own public marketing website - a separate site from Advance Impact's own
 * marketing website, and from the Advance Impact SaaS application and its Institution/Workspace
 * tenants entirely. Kept in its own route file rather than mixed into routes/public.php (which
 * is genuinely platform/tenant-related: campaigns, events, institutions directory, platform stats).
 */
Route::prefix('v1/advance-boulevard')->group(function () {
    Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:advance-boulevard-contact-create');
    Route::get('training-options', [TrainingBookingController::class, 'options']);
    Route::post('training-bookings', [TrainingBookingController::class, 'store'])->middleware('throttle:advance-boulevard-training-booking-create');
    Route::post('newsletter/subscribe', [NewsletterController::class, 'subscribe'])->middleware('throttle:advance-boulevard-newsletter-subscribe');
    // Opened straight from the welcome email, so it bypasses request encryption (see RequestResponseEncryptionMiddleware).
    Route::get('newsletter/unsubscribe/{subscriberUuid}', [NewsletterController::class, 'unsubscribe'])
        ->middleware('signed')
        ->name('advance-boulevard.newsletter.unsubscribe');
});
