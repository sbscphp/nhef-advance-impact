<?php

use App\Http\Controllers\v1\Admin\AuditTrail\AuditTrailController;
use App\Http\Controllers\v1\Admin\Auth\AdminLoginController;
use App\Http\Controllers\v1\Admin\Auth\PasswordController as AdminPasswordController;
use App\Http\Controllers\v1\Admin\Communications\CallLogController;
use App\Http\Controllers\v1\Admin\Communications\ConstituentPickerController;
use App\Http\Controllers\v1\Admin\Communications\MailController;
use App\Http\Controllers\v1\Admin\Communications\SegmentOptionsController;
use App\Http\Controllers\v1\Admin\Communications\TaskController as CommunicationTaskController;
use App\Http\Controllers\v1\Admin\ConstituentManagement\ConstituentController;
use App\Http\Controllers\v1\Admin\ConstituentManagement\InstitutionController as ConstituentInstitutionController;
use App\Http\Controllers\v1\Admin\Crm\ProposalCollaboratorController;
use App\Http\Controllers\v1\Admin\Crm\ProspectCallLogController;
use App\Http\Controllers\v1\Admin\Crm\ProspectController;
use App\Http\Controllers\v1\Admin\Crm\ProspectInviteController;
use App\Http\Controllers\v1\Admin\Crm\ProspectMessageController;
use App\Http\Controllers\v1\Admin\Crm\ProspectProposalController;
use App\Http\Controllers\v1\Admin\CustomFields\CustomFieldDefinitionController;
use App\Http\Controllers\v1\Admin\Dashboard\AdminDashboardController;
use App\Http\Controllers\v1\Admin\Donation\DonationController as AdminDonationController;
use App\Http\Controllers\v1\Admin\Events\EventController as AdminEventController;
use App\Http\Controllers\v1\Admin\Fundraising\BankController;
use App\Http\Controllers\v1\Admin\Fundraising\CampaignController as AdminCampaignController;
use App\Http\Controllers\v1\Admin\Fundraising\InstitutionController;
use App\Http\Controllers\v1\Admin\Fundraising\PledgeController;
use App\Http\Controllers\v1\Admin\Mentorship\MatchingController as AdminMentorshipMatchingController;
use App\Http\Controllers\v1\Admin\Mentorship\MenteeController as AdminMentorshipMenteeController;
use App\Http\Controllers\v1\Admin\Mentorship\MentorController as AdminMentorshipMentorController;
use App\Http\Controllers\v1\Admin\Networking\AlumniSearchController;
use App\Http\Controllers\v1\Admin\Networking\ChannelController as AdminNetworkingChannelController;
use App\Http\Controllers\v1\Admin\Networking\MemberController as AdminNetworkingMemberController;
use App\Http\Controllers\v1\Admin\Notification\NotificationController;
use App\Http\Controllers\v1\Admin\Reporting\ReportController;
use App\Http\Controllers\v1\Admin\Settings\InstitutionLogoController;
use App\Http\Controllers\v1\Admin\Settings\SettingsController;
use App\Http\Controllers\v1\Admin\Settings\WelcomeMessageController;
use App\Http\Controllers\v1\Admin\SystemConfiguration\ConstituencyTypeController;
use App\Http\Controllers\v1\Admin\SystemConfiguration\DepartmentController as AdminDepartmentController;
use App\Http\Controllers\v1\Admin\SystemConfiguration\DonorTierController;
use App\Http\Controllers\v1\Admin\SystemConfiguration\TertiaryInstitutionController as AdminTertiaryInstitutionController;
use App\Http\Controllers\v1\Admin\UserManagement\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/admin')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('login', [AdminLoginController::class, 'login'])->middleware('throttle:admin-login');
        Route::post('login/verify-otp', [AdminLoginController::class, 'verifyOtp'])->middleware('throttle:admin-otp-verify');
        Route::post('login/resend-otp', [AdminLoginController::class, 'resendOtp'])->middleware('throttle:admin-otp-send');
        Route::post('forgot-password', [AdminPasswordController::class, 'forgotPassword'])->middleware('throttle:admin-otp-send');
        Route::post('forgot-password/link', [AdminPasswordController::class, 'forgotPasswordLink'])->middleware('throttle:admin-otp-send');
        Route::post('forgot-password/resend', [AdminPasswordController::class, 'forgotPasswordResend'])->middleware('throttle:admin-otp-send');
        Route::post('forgot-password/verify', [AdminPasswordController::class, 'forgotPasswordVerify'])->middleware('throttle:admin-otp-verify');
        Route::post('reset-password/context', [AdminPasswordController::class, 'resetPasswordContext'])->middleware('throttle:admin-reset-token-context');
        Route::post('reset-password', [AdminPasswordController::class, 'resetPassword'])->middleware('throttle:admin-otp-verify');
        Route::post('refresh', [AdminLoginController::class, 'refresh'])->middleware('throttle:admin-token-refresh');
        Route::middleware('auth:sanctum')->post('logout', [AdminLoginController::class, 'logout']);
    });

    Route::middleware(['auth:sanctum', 'permission:audit_trail.read'])->group(function () {
        Route::get('audit-trails', [AuditTrailController::class, 'index']);
        Route::get('audit-trails/timeline', [AuditTrailController::class, 'timeline']);
    });

    Route::middleware('auth:sanctum')->prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/summary', [NotificationController::class, 'summary']);
        Route::post('/read-all', [NotificationController::class, 'markAllRead']);
        Route::get('/{id}', [NotificationController::class, 'show']);
        Route::patch('/{id}/read', [NotificationController::class, 'markRead']);
        Route::patch('/{id}/unread', [NotificationController::class, 'markUnread']);
        Route::delete('/{id}/dismiss', [NotificationController::class, 'dismiss']);
    });

    Route::middleware('auth:sanctum')->prefix('settings')->group(function () {
        Route::get('/profile', [SettingsController::class, 'profile']);
        Route::patch('/profile', [SettingsController::class, 'updateProfile']);
        Route::match(['patch', 'post'], '/2fa', [SettingsController::class, 'toggleTwoFactor']);
        Route::match(['patch', 'post'], '/password', [SettingsController::class, 'changePassword']);
        Route::match(['patch', 'post'], '/notifications', [SettingsController::class, 'updateNotificationPreferences']);

        Route::get('/welcome-message', [WelcomeMessageController::class, 'show'])
            ->middleware(['permission:dashboard.read']);
        Route::patch('/welcome-message', [WelcomeMessageController::class, 'update'])
            ->middleware(['permission:dashboard.update']);

        // Institution-level, not personal - kept separate from /profile on purpose, same split
        // as the welcome message above. Writes to the shared tertiary_institutions row (see
        // InstitutionLogoService); match(patch/post) since multipart needs POST, same as 2fa/
        // password/notifications above.
        Route::match(['patch', 'post'], '/institution-logo', [InstitutionLogoController::class, 'update'])
            ->middleware(['permission:dashboard.update']);
    });

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('permissions', [UserManagementController::class, 'permissionList'])
            ->middleware(['permission:roles.read']);

        Route::prefix('roles')->group(function () {
            Route::get('/dropdown/{status?}', [UserManagementController::class, 'roleDropdown'])
                ->where('status', 'active|inactive|all')
                ->middleware(['permission:roles.read|admins.create']);
            Route::get('/with-permissions', [UserManagementController::class, 'rolesWithPermissions'])
                ->middleware(['permission:roles.read']);
            Route::get('/stats', [UserManagementController::class, 'roleStats'])
                ->middleware(['permission:roles.read']);
            Route::post('/', [UserManagementController::class, 'createRole'])
                ->middleware(['permission:roles.create']);
            Route::get('/', [UserManagementController::class, 'roleList'])
                ->middleware(['permission:roles.read']);
            Route::get('/{roleId}', [UserManagementController::class, 'viewRole'])
                ->middleware(['permission:roles.read']);
            Route::patch('/{roleId}', [UserManagementController::class, 'updateRole'])
                ->middleware(['permission:roles.update']);
            Route::patch('/{roleId}/toggle-status', [UserManagementController::class, 'setRoleActiveStatus'])
                ->middleware(['permission:roles.update']);
            Route::delete('/{roleId}', [UserManagementController::class, 'deleteRole'])
                ->middleware(['permission:roles.delete']);
        });

        Route::prefix('admin-users')->group(function () {
            Route::get('/dropdown/{status?}', [UserManagementController::class, 'adminDropdown'])
                ->where('status', 'active|inactive|all')
                ->middleware(['permission:admins.read']);
            Route::get('/stats', [UserManagementController::class, 'adminStats'])
                ->middleware(['permission:admins.read']);
            Route::post('/', [UserManagementController::class, 'createAdmin'])
                ->middleware(['permission:admins.create']);
            Route::get('/', [UserManagementController::class, 'adminList'])
                ->middleware(['permission:admins.read']);
            Route::get('/{adminId}', [UserManagementController::class, 'viewAdmin'])
                ->middleware(['permission:admins.read']);
            Route::patch('/{adminId}', [UserManagementController::class, 'updateAdmin'])
                ->middleware(['permission:admins.update']);
            Route::patch('/{adminId}/toggle-status', [UserManagementController::class, 'setAdminActiveStatus'])
                ->middleware(['permission:admins.update']);
            Route::post('/{adminId}/resend-invite-link', [UserManagementController::class, 'resendAdminInviteLink'])
                ->middleware(['permission:admins.update']);
            Route::delete('/{adminId}', [UserManagementController::class, 'deleteAdmin'])
                ->middleware(['permission:admins.delete']);
        });

        Route::prefix('banks')->group(function () {
            Route::get('/dropdown', [BankController::class, 'dropdown'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/accounts', [BankController::class, 'accountList'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/resolve-account', [BankController::class, 'resolveAccount'])
                ->middleware(['permission:campaigns.create']);
            Route::post('/accounts', [BankController::class, 'createAccount'])
                ->middleware(['permission:campaigns.create']);
        });

        Route::prefix('institutions')->group(function () {
            Route::get('/', [InstitutionController::class, 'index'])
                ->middleware(['permission:campaigns.read']);
            Route::post('/', [InstitutionController::class, 'store'])
                ->middleware(['permission:campaigns.create']);
        });

        // Moderation of the platform-wide tertiary-institution/department reference lists;
        // NHEF-only (tertiary_institutions.*/departments.* are never granted to Institution Admin).
        Route::prefix('tertiary-institutions')->group(function () {
            Route::get('/pending', [AdminTertiaryInstitutionController::class, 'pending'])
                ->middleware(['permission:tertiary_institutions.read']);
            Route::patch('/{uuid}', [AdminTertiaryInstitutionController::class, 'update'])
                ->middleware(['permission:tertiary_institutions.update']);
            Route::patch('/{uuid}/approve', [AdminTertiaryInstitutionController::class, 'approve'])
                ->middleware(['permission:tertiary_institutions.update']);
            Route::delete('/{uuid}/reject', [AdminTertiaryInstitutionController::class, 'reject'])
                ->middleware(['permission:tertiary_institutions.update']);
        });

        Route::prefix('departments')->group(function () {
            Route::get('/pending', [AdminDepartmentController::class, 'pending'])
                ->middleware(['permission:departments.read']);
            Route::patch('/{uuid}', [AdminDepartmentController::class, 'update'])
                ->middleware(['permission:departments.update']);
            Route::patch('/{uuid}/approve', [AdminDepartmentController::class, 'approve'])
                ->middleware(['permission:departments.update']);
            Route::delete('/{uuid}/reject', [AdminDepartmentController::class, 'reject'])
                ->middleware(['permission:departments.update']);
        });

        Route::prefix('campaigns')->group(function () {
            Route::post('/', [AdminCampaignController::class, 'store'])
                ->middleware(['permission:campaigns.create']);
            Route::post('/national-giving-day', [AdminCampaignController::class, 'storeNationalGivingDay'])
                ->middleware(['permission:campaigns.create']);
            // Route-level check is the broad campaigns.create; the narrower
            // campaigns.announce_national_giving_day is enforced inside createOpening() itself.
            Route::post('/national-giving-day/openings', [AdminCampaignController::class, 'storeOpening'])
                ->middleware(['permission:campaigns.create']);
            Route::get('/national-giving-day/openings', [AdminCampaignController::class, 'indexOpenings'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/national-giving-day/openings/{uuid}', [AdminCampaignController::class, 'showOpening'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/national-giving-day/openings/{uuid}/institutions', [AdminCampaignController::class, 'openingInstitutions'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/', [AdminCampaignController::class, 'index'])
                ->middleware(['permission:campaigns.read']);
            // Must be registered before /{uuid}; otherwise "overview" would be swallowed as a
            // wildcard campaign uuid by the route below (same caution as events/overview).
            Route::get('/overview', [AdminCampaignController::class, 'overview'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/{uuid}', [AdminCampaignController::class, 'show'])
                ->middleware(['permission:campaigns.read']);
            Route::patch('/{uuid}', [AdminCampaignController::class, 'update'])
                ->middleware(['permission:campaigns.update']);
            Route::patch('/{uuid}/pause', [AdminCampaignController::class, 'pause'])
                ->middleware(['permission:campaigns.update']);
            Route::patch('/{uuid}/resume', [AdminCampaignController::class, 'resume'])
                ->middleware(['permission:campaigns.update']);
            Route::get('/{uuid}/institutions', [AdminCampaignController::class, 'institutions'])
                ->middleware(['permission:campaigns.read']);
            Route::post('/{uuid}/institutions', [AdminCampaignController::class, 'addInstitution'])
                ->middleware(['permission:campaigns.create']);
            Route::put('/{uuid}/institutions', [AdminCampaignController::class, 'syncInstitutions'])
                ->middleware(['permission:campaigns.update']);
            Route::patch('/{uuid}/institutions/{institutionUuid}', [AdminCampaignController::class, 'updateInstitution'])
                ->middleware(['permission:campaigns.update']);
            Route::delete('/{uuid}/institutions/{institutionUuid}', [AdminCampaignController::class, 'removeInstitution'])
                ->middleware(['permission:campaigns.delete']);
            Route::get('/{uuid}/donations', [AdminCampaignController::class, 'donations'])
                ->middleware(['permission:campaigns.read', 'individual.records']);
            Route::get('/{uuid}/donations/overview', [AdminCampaignController::class, 'donationsOverview'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/{uuid}/pledges', [AdminCampaignController::class, 'pledges'])
                ->middleware(['permission:campaigns.read', 'individual.records']);
            Route::get('/{uuid}/donor-breakdown', [AdminCampaignController::class, 'donorBreakdown'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/{uuid}/giving-velocity', [AdminCampaignController::class, 'givingVelocity'])
                ->middleware(['permission:campaigns.read']);
            Route::get('/{uuid}/geography-distribution', [AdminCampaignController::class, 'geographyDistribution'])
                ->middleware(['permission:campaigns.read']);
            // Named donor rows, same visibility rule as donations/pledges above.
            Route::get('/{uuid}/leaderboard', [AdminCampaignController::class, 'leaderboard'])
                ->middleware(['permission:campaigns.read', 'individual.records']);
        });

        Route::prefix('events')->group(function () {
            Route::post('/', [AdminEventController::class, 'store'])
                ->middleware(['permission:events.create']);
            Route::get('/', [AdminEventController::class, 'index'])
                ->middleware(['permission:events.read']);
            // Must be registered before /{uuid}; otherwise "overview" would be swallowed as
            // a wildcard event uuid by the route below (same caution as networking/channels).
            Route::get('/overview', [AdminEventController::class, 'overview'])
                ->middleware(['permission:events.read']);
            Route::get('/{uuid}', [AdminEventController::class, 'show'])
                ->middleware(['permission:events.read']);
            Route::patch('/{uuid}', [AdminEventController::class, 'update'])
                ->middleware(['permission:events.update']);
            Route::patch('/{uuid}/deactivate', [AdminEventController::class, 'deactivate'])
                ->middleware(['permission:events.update']);
            Route::patch('/{uuid}/reactivate', [AdminEventController::class, 'reactivate'])
                ->middleware(['permission:events.update']);
            Route::patch('/{uuid}/archive', [AdminEventController::class, 'archive'])
                ->middleware(['permission:events.update']);
            Route::post('/{uuid}/reminder', [AdminEventController::class, 'sendReminder'])
                ->middleware(['permission:events.update']);
            Route::get('/{uuid}/report', [AdminEventController::class, 'downloadReport'])
                ->middleware(['permission:events.read']);
            Route::get('/{uuid}/analytics', [AdminEventController::class, 'analytics'])
                ->middleware(['permission:events.read']);
            Route::get('/{uuid}/ticket-sales', [AdminEventController::class, 'ticketSales'])
                ->middleware(['permission:events.read', 'individual.records']);
            Route::get('/{uuid}/ticket-sales/{saleUuid}', [AdminEventController::class, 'ticketSale'])
                ->middleware(['permission:events.read', 'individual.records']);
            Route::get('/{uuid}/waitlist', [AdminEventController::class, 'waitlist'])
                ->middleware(['permission:events.read', 'individual.records']);
            Route::get('/{uuid}/waitlist/{entryUuid}', [AdminEventController::class, 'waitlistEntry'])
                ->middleware(['permission:events.read', 'individual.records']);
        });

        // Own permission set (alumni.*), split from constituents.*: Super Admin needs Institution
        // Management but must never see this module, so they need to be independently revocable.
        Route::prefix('constituents/individuals')->middleware('individual.records')->group(function () {
            Route::post('/', [ConstituentController::class, 'store'])
                ->middleware(['permission:alumni.create']);
            Route::get('/', [ConstituentController::class, 'index'])
                ->middleware(['permission:alumni.read']);
            // Must be registered before /{uuid}; otherwise "overview" would be swallowed as
            // a wildcard constituent uuid by the route below (same caution as events/overview).
            Route::get('/overview', [ConstituentController::class, 'overview'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}', [ConstituentController::class, 'show'])
                ->middleware(['permission:alumni.read']);
            Route::patch('/{uuid}', [ConstituentController::class, 'update'])
                ->middleware(['permission:alumni.update']);
            Route::delete('/{uuid}', [ConstituentController::class, 'destroy'])
                ->middleware(['permission:alumni.delete']);
            Route::patch('/{uuid}/revoke', [ConstituentController::class, 'revoke'])
                ->middleware(['permission:alumni.update']);
            Route::patch('/{uuid}/reactivate', [ConstituentController::class, 'reactivate'])
                ->middleware(['permission:alumni.update']);
            Route::post('/{uuid}/resend-invite', [ConstituentController::class, 'resendInvite'])
                ->middleware(['permission:alumni.update']);
            Route::get('/{uuid}/donations', [ConstituentController::class, 'donations'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}/events', [ConstituentController::class, 'events'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}/events/overview', [ConstituentController::class, 'eventsOverview'])
                ->middleware(['permission:alumni.read']);

            // Payment-level donations (Alumni Management's "Donations" tab); separate from
            // /{uuid}/donations above, which stays donation/subscription-level for its own consumers.
            Route::get('/{uuid}/payments/overview', [ConstituentController::class, 'paymentsOverview'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}/payments', [ConstituentController::class, 'payments'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}/payments/{paymentUuid}', [ConstituentController::class, 'showPayment'])
                ->middleware(['permission:alumni.read']);

            Route::get('/{uuid}/pledges/overview', [ConstituentController::class, 'pledgesOverview'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}/pledges', [ConstituentController::class, 'pledges'])
                ->middleware(['permission:alumni.read']);
            Route::get('/{uuid}/pledges/{pledgeUuid}', [ConstituentController::class, 'showPledge'])
                ->middleware(['permission:alumni.read']);
            Route::post('/{uuid}/pledges/{pledgeUuid}/send-reminder', [ConstituentController::class, 'sendPledgeReminder'])
                ->middleware(['permission:alumni.update']);

            // Institution-admin-only. ConstituencyTypeService::confer()/revoke() also assert
            // constituency_types.update internally as a second, independent check.
            Route::post('/{uuid}/constituency-types', [ConstituentController::class, 'conferConstituencyTypes'])
                ->middleware(['permission:alumni.update']);
            Route::delete('/{uuid}/constituency-types/{typeUuid}', [ConstituentController::class, 'revokeConstituencyType'])
                ->middleware(['permission:alumni.update']);
        });

        Route::prefix('donation')->group(function () {
            // Must be registered before /{uuid}; otherwise "overview"/"leaderboard" would be
            // swallowed as a wildcard payment uuid by the route below (same caution as events/overview).
            Route::get('/overview', [AdminDonationController::class, 'overview'])
                ->middleware(['permission:donations.read']);
            Route::get('/leaderboard', [AdminDonationController::class, 'leaderboard'])
                ->middleware(['permission:donations.read', 'individual.records']);
            Route::get('/', [AdminDonationController::class, 'index'])
                ->middleware(['permission:donations.read', 'individual.records']);
            Route::post('/', [AdminDonationController::class, 'store'])
                ->middleware(['permission:donations.create']);
            Route::get('/{uuid}', [AdminDonationController::class, 'show'])
                ->middleware(['permission:donations.read', 'individual.records']);
        });

        Route::prefix('pledges')->group(function () {
            Route::get('/', [PledgeController::class, 'index'])
                ->middleware(['permission:pledges.read', 'individual.records']);
        });

        // Own permission set (donor_tiers.*): both NHEF and an institution's own admin can
        // hold this; DonorTierService enforces per-row institution ownership internally.
        Route::prefix('donation-tiers')->group(function () {
            Route::post('/', [DonorTierController::class, 'store'])
                ->middleware(['permission:donor_tiers.create']);
            Route::get('/', [DonorTierController::class, 'index'])
                ->middleware(['permission:donor_tiers.read']);
            Route::get('/{uuid}', [DonorTierController::class, 'show'])
                ->middleware(['permission:donor_tiers.read']);
            Route::patch('/{uuid}', [DonorTierController::class, 'update'])
                ->middleware(['permission:donor_tiers.update']);
            Route::patch('/{uuid}/toggle-status', [DonorTierController::class, 'toggleStatus'])
                ->middleware(['permission:donor_tiers.update']);
            Route::delete('/{uuid}', [DonorTierController::class, 'destroy'])
                ->middleware(['permission:donor_tiers.delete']);
            Route::get('/{uuid}/alumni', [DonorTierController::class, 'alumni'])
                ->middleware(['permission:donor_tiers.read', 'individual.records']);
        });

        // Own permission set (constituency_types.*), institution-admin only, excluded from
        // NHEF's blanket permission grant.
        Route::prefix('constituency-types')->group(function () {
            Route::post('/', [ConstituencyTypeController::class, 'store'])
                ->middleware(['permission:constituency_types.create']);
            Route::get('/', [ConstituencyTypeController::class, 'index'])
                ->middleware(['permission:constituency_types.read']);
            Route::get('/{uuid}', [ConstituencyTypeController::class, 'show'])
                ->middleware(['permission:constituency_types.read']);
            Route::patch('/{uuid}', [ConstituencyTypeController::class, 'update'])
                ->middleware(['permission:constituency_types.update']);
            Route::patch('/{uuid}/toggle-status', [ConstituencyTypeController::class, 'toggleStatus'])
                ->middleware(['permission:constituency_types.update']);
            Route::delete('/{uuid}', [ConstituencyTypeController::class, 'destroy'])
                ->middleware(['permission:constituency_types.delete']);
        });

        Route::prefix('custom-fields')->group(function () {
            // Must come before /{uuid} or "metadata" gets swallowed as a wildcard uuid.
            Route::get('/metadata', [CustomFieldDefinitionController::class, 'metadata'])
                ->middleware(['permission:custom_fields.read']);
            Route::post('/', [CustomFieldDefinitionController::class, 'store'])
                ->middleware(['permission:custom_fields.create']);
            Route::get('/', [CustomFieldDefinitionController::class, 'index'])
                ->middleware(['permission:custom_fields.read']);
            Route::get('/{uuid}', [CustomFieldDefinitionController::class, 'show'])
                ->middleware(['permission:custom_fields.read']);
            Route::patch('/{uuid}', [CustomFieldDefinitionController::class, 'update'])
                ->middleware(['permission:custom_fields.update']);
            Route::patch('/{uuid}/archive', [CustomFieldDefinitionController::class, 'archive'])
                ->middleware(['permission:custom_fields.delete']);
        });

        // Every route below is shared by both scopes (DashboardService branches internally on
        // AdminScopeEnum::current(), or relies on tenant scoping for campaign-tracking), except
        // donation-intelligence and engagement-score (Institution-only).
        Route::prefix('dashboard')->group(function () {
            Route::get('/national-snapshot', [AdminDashboardController::class, 'nationalSnapshot'])
                ->middleware(['permission:dashboard.read']);
            Route::get('/campaign-tracking', [AdminDashboardController::class, 'campaignTracking'])
                ->middleware(['permission:dashboard.read']);
            Route::get('/event-tracking', [AdminDashboardController::class, 'eventTracking'])
                ->middleware(['permission:dashboard.read']);
            Route::get('/institution-ranking', [AdminDashboardController::class, 'institutionRanking'])
                ->middleware(['permission:dashboard.read']);
            Route::get('/donation-intelligence', [AdminDashboardController::class, 'donationIntelligence'])
                ->middleware(['permission:dashboard.read']);
            Route::get('/engagement-score', [AdminDashboardController::class, 'engagementScore'])
                ->middleware(['permission:dashboard.read']);
            Route::get('/live-activity', [AdminDashboardController::class, 'liveActivity'])
                ->middleware(['permission:dashboard.read', 'permission:audit_trail.read']);
        });

        Route::prefix('reports')->group(function () {
            // Must come before /{uuid}; otherwise "metadata"/"preview" would be swallowed as a
            // wildcard uuid by the routes below (same caution as custom-fields/metadata above).
            Route::get('/metadata', [ReportController::class, 'metadata'])
                ->middleware(['permission:reports.read']);
            Route::get('/datasets/{dataset}/fields', [ReportController::class, 'fields'])
                ->middleware(['permission:reports.read']);
            Route::get('/datasets/{dataset}/distribution', [ReportController::class, 'distribution'])
                ->middleware(['permission:reports.read']);
            Route::post('/preview', [ReportController::class, 'preview'])
                ->middleware(['permission:reports.read']);
            Route::post('/', [ReportController::class, 'store'])
                ->middleware(['permission:reports.create']);
            Route::get('/', [ReportController::class, 'index'])
                ->middleware(['permission:reports.read']);
            Route::get('/{uuid}/preview', [ReportController::class, 'showPreview'])
                ->middleware(['permission:reports.read']);
            Route::get('/{uuid}/download', [ReportController::class, 'download'])
                ->middleware(['permission:reports.read']);
        });

        Route::prefix('mentorship')->group(function () {
            Route::get('/mentors', [AdminMentorshipMentorController::class, 'index'])
                ->middleware(['permission:mentorship.read']);
            Route::get('/mentors/{uuid}', [AdminMentorshipMentorController::class, 'show'])
                ->middleware(['permission:mentorship.read']);
            Route::patch('/mentors/{uuid}/approve', [AdminMentorshipMentorController::class, 'approve'])
                ->middleware(['permission:mentorship.update']);
            Route::patch('/mentors/{uuid}/reject', [AdminMentorshipMentorController::class, 'reject'])
                ->middleware(['permission:mentorship.update']);
            Route::patch('/mentors/{uuid}/suspend', [AdminMentorshipMentorController::class, 'suspend'])
                ->middleware(['permission:mentorship.update']);
            Route::patch('/mentors/{uuid}/reactivate', [AdminMentorshipMentorController::class, 'reactivate'])
                ->middleware(['permission:mentorship.update']);
            Route::get('/mentors/{uuid}/reviews', [AdminMentorshipMentorController::class, 'reviews'])
                ->middleware(['permission:mentorship.read']);

            Route::get('/mentees', [AdminMentorshipMenteeController::class, 'index'])
                ->middleware(['permission:mentorship.read']);
            Route::get('/mentees/{uuid}', [AdminMentorshipMenteeController::class, 'show'])
                ->middleware(['permission:mentorship.read']);

            // The Matching Engine: unmatched mentees, ranked mentor recommendations, and manual matching.
            Route::get('/matching/unmatched-mentees', [AdminMentorshipMatchingController::class, 'unmatchedMentees'])
                ->middleware(['permission:mentorship.read']);
            Route::get('/matching/mentees/{uuid}/recommendations', [AdminMentorshipMatchingController::class, 'recommendations'])
                ->middleware(['permission:mentorship.read']);
            Route::post('/matching/matches', [AdminMentorshipMatchingController::class, 'store'])
                ->middleware(['permission:mentorship.update']);
            Route::get('/matching/matches/{uuid}/chat', [AdminMentorshipMatchingController::class, 'chat'])
                ->middleware(['permission:mentorship.read']);
        });

        Route::prefix('crm')->group(function () {
            Route::get('/prospects', [ProspectController::class, 'index'])
                ->middleware(['permission:crm.read']);
            Route::post('/prospects', [ProspectController::class, 'store'])
                ->middleware(['permission:crm.create']);
            // Must be registered before /prospects/{uuid}; otherwise "list" would be swallowed
            // as a wildcard prospect uuid by the route below (same caution as events/overview).
            Route::get('/prospects/list', [ProspectController::class, 'list'])
                ->middleware(['permission:crm.read']);
            Route::get('/prospects/{uuid}', [ProspectController::class, 'show'])
                ->middleware(['permission:crm.read']);
            Route::patch('/prospects/{uuid}', [ProspectController::class, 'update'])
                ->middleware(['permission:crm.update']);
            Route::patch('/prospects/{uuid}/stage', [ProspectController::class, 'changeStage'])
                ->middleware(['permission:crm.update']);

            Route::get('/prospects/{uuid}/calls', [ProspectCallLogController::class, 'index'])
                ->middleware(['permission:crm.read']);
            Route::post('/prospects/{uuid}/calls', [ProspectCallLogController::class, 'store'])
                ->middleware(['permission:crm.create']);
            Route::get('/prospects/{uuid}/calls/{callUuid}', [ProspectCallLogController::class, 'show'])
                ->middleware(['permission:crm.read']);

            Route::get('/prospects/{uuid}/invites', [ProspectInviteController::class, 'index'])
                ->middleware(['permission:crm.read']);
            Route::post('/prospects/{uuid}/invites', [ProspectInviteController::class, 'store'])
                ->middleware(['permission:crm.create']);
            Route::get('/prospects/{uuid}/invites/{inviteUuid}', [ProspectInviteController::class, 'show'])
                ->middleware(['permission:crm.read']);

            Route::get('/prospects/{uuid}/proposals', [ProspectProposalController::class, 'index'])
                ->middleware(['permission:crm.read']);
            Route::post('/prospects/{uuid}/proposals', [ProspectProposalController::class, 'store'])
                ->middleware(['permission:crm.create']);
            Route::get('/prospects/{uuid}/proposals/{proposalUuid}', [ProspectProposalController::class, 'show'])
                ->middleware(['permission:crm.read']);
            Route::patch('/prospects/{uuid}/proposals/{proposalUuid}', [ProspectProposalController::class, 'update'])
                ->middleware(['permission:crm.update']);
            Route::delete('/prospects/{uuid}/proposals/{proposalUuid}', [ProspectProposalController::class, 'destroy'])
                ->middleware(['permission:crm.delete']);
            Route::post('/prospects/{uuid}/proposals/{proposalUuid}/duplicate', [ProspectProposalController::class, 'duplicate'])
                ->middleware(['permission:crm.create']);
            Route::get('/prospects/{uuid}/proposals/{proposalUuid}/download/pdf', [ProspectProposalController::class, 'downloadPdf'])
                ->middleware(['permission:crm.read']);
            Route::get('/prospects/{uuid}/proposals/{proposalUuid}/download/word', [ProspectProposalController::class, 'downloadWord'])
                ->middleware(['permission:crm.read']);
            Route::post('/prospects/{uuid}/proposals/{proposalUuid}/send', [ProspectProposalController::class, 'sendToClient'])
                ->middleware(['permission:crm.update']);
            Route::post('/prospects/{uuid}/proposals/{proposalUuid}/resend', [ProspectProposalController::class, 'resend'])
                ->middleware(['permission:crm.update']);

            Route::get('/prospects/{uuid}/proposals/{proposalUuid}/collaborators', [ProposalCollaboratorController::class, 'index'])
                ->middleware(['permission:crm.read']);
            Route::post('/prospects/{uuid}/proposals/{proposalUuid}/collaborators', [ProposalCollaboratorController::class, 'store'])
                ->middleware(['permission:crm.create']);

            Route::get('/prospects/{uuid}/messages', [ProspectMessageController::class, 'index'])
                ->middleware(['permission:communications.read']);
            Route::post('/prospects/{uuid}/messages', [ProspectMessageController::class, 'store'])
                ->middleware(['permission:communications.create']);
            Route::get('/prospects/{uuid}/messages/{messageUuid}', [ProspectMessageController::class, 'show'])
                ->middleware(['permission:communications.read']);
        });

        Route::prefix('communications')->group(function () {
            // Everything the "Send To" segmentation form needs for its dropdowns, in one call.
            Route::get('/segment-options', [SegmentOptionsController::class, 'index'])
                ->middleware(['permission:communications.read']);

            // Must be registered before /mails/{uuid}; otherwise these would be swallowed as a
            // wildcard mail uuid by the route below (same caution as events/overview).
            Route::get('/mails/dashboard', [MailController::class, 'dashboard'])
                ->middleware(['permission:communications.read']);
            Route::get('/mails/unsubscribers', [MailController::class, 'unsubscribers'])
                ->middleware(['permission:communications.read', 'individual.records']);

            Route::get('/mails', [MailController::class, 'index'])
                ->middleware(['permission:communications.read']);
            Route::post('/mails', [MailController::class, 'store'])
                ->middleware(['permission:communications.create']);
            Route::get('/mails/{uuid}', [MailController::class, 'show'])
                ->middleware(['permission:communications.read']);
            Route::patch('/mails/{uuid}', [MailController::class, 'update'])
                ->middleware(['permission:communications.update']);
            Route::delete('/mails/{uuid}', [MailController::class, 'destroy'])
                ->middleware(['permission:communications.delete']);
            Route::post('/mails/{uuid}/send', [MailController::class, 'send'])
                ->middleware(['permission:communications.update']);
            Route::post('/mails/{uuid}/resend', [MailController::class, 'resend'])
                ->middleware(['permission:communications.update']);
            Route::get('/mails/{uuid}/recipients', [MailController::class, 'recipients'])
                ->middleware(['permission:communications.read', 'individual.records']);
            Route::get('/mails/{uuid}/analytics', [MailController::class, 'analytics'])
                ->middleware(['permission:communications.read']);

            Route::get('/constituents', [ConstituentPickerController::class, 'index'])
                ->middleware(['permission:communications.read', 'individual.records']);
            Route::get('/assignable-admins', [CommunicationTaskController::class, 'assignableAdmins'])
                ->middleware(['permission:communications.read']);

            Route::get('/call-logs/overview', [CallLogController::class, 'overview'])
                ->middleware(['permission:communications.read']);
            Route::get('/call-logs', [CallLogController::class, 'index'])
                ->middleware(['permission:communications.read']);
            Route::post('/call-logs', [CallLogController::class, 'store'])
                ->middleware(['permission:communications.create']);
            Route::get('/call-logs/{uuid}', [CallLogController::class, 'show'])
                ->middleware(['permission:communications.read']);
            Route::post('/call-logs/{uuid}/tasks', [CallLogController::class, 'addTask'])
                ->middleware(['permission:communications.create']);

            Route::get('/tasks/overview', [CommunicationTaskController::class, 'overview'])
                ->middleware(['permission:communications.read']);
            Route::get('/tasks', [CommunicationTaskController::class, 'index'])
                ->middleware(['permission:communications.read']);
            Route::post('/tasks', [CommunicationTaskController::class, 'store'])
                ->middleware(['permission:communications.create']);
            Route::get('/tasks/{uuid}', [CommunicationTaskController::class, 'show'])
                ->middleware(['permission:communications.read']);
            Route::patch('/tasks/{uuid}', [CommunicationTaskController::class, 'update'])
                ->middleware(['permission:communications.update']);
            Route::delete('/tasks/{uuid}', [CommunicationTaskController::class, 'destroy'])
                ->middleware(['permission:communications.delete']);
            Route::patch('/tasks/{uuid}/mark-done', [CommunicationTaskController::class, 'markDone'])
                ->middleware(['permission:communications.update']);
            Route::patch('/tasks/{uuid}/recurrence/pause', [CommunicationTaskController::class, 'pauseRecurrence'])
                ->middleware(['permission:communications.update']);
            Route::patch('/tasks/{uuid}/recurrence/resume', [CommunicationTaskController::class, 'resumeRecurrence'])
                ->middleware(['permission:communications.update']);
            Route::patch('/tasks/{uuid}/recurrence/disable', [CommunicationTaskController::class, 'disableRecurrence'])
                ->middleware(['permission:communications.update']);
            Route::get('/tasks/{uuid}/instances', [CommunicationTaskController::class, 'instances'])
                ->middleware(['permission:communications.read']);
            Route::post('/tasks/{uuid}/notes', [CommunicationTaskController::class, 'addNote'])
                ->middleware(['permission:communications.create']);
        });

        Route::prefix('constituents/institutions')->middleware('landlord')->group(function () {
            Route::post('/', [ConstituentInstitutionController::class, 'store'])
                ->middleware(['permission:constituents.create']);
            Route::get('/', [ConstituentInstitutionController::class, 'index'])
                ->middleware(['permission:constituents.read']);
            // Must be registered before /{uuid}; otherwise "overview" would be swallowed as
            // a wildcard institution uuid by the route below (same caution as events/overview).
            Route::get('/overview', [ConstituentInstitutionController::class, 'overview'])
                ->middleware(['permission:constituents.read']);
            Route::get('/tertiary-options', [ConstituentInstitutionController::class, 'tertiaryOptions'])
                ->middleware(['permission:constituents.create']);
            Route::get('/{uuid}', [ConstituentInstitutionController::class, 'show'])
                ->middleware(['permission:constituents.read']);
            Route::patch('/{uuid}', [ConstituentInstitutionController::class, 'update'])
                ->middleware(['permission:constituents.update']);
            Route::patch('/{uuid}/revoke', [ConstituentInstitutionController::class, 'revoke'])
                ->middleware(['permission:constituents.update']);
            Route::patch('/{uuid}/reactivate', [ConstituentInstitutionController::class, 'reactivate'])
                ->middleware(['permission:constituents.update']);
            Route::post('/{uuid}/resend-invite', [ConstituentInstitutionController::class, 'resendInvite'])
                ->middleware(['permission:constituents.update']);
            // Still an alumni list, just reached by drilling into one institution rather than the
            // main Alumni menu - alumni.read, not constituents.read, for the same reason as above.
            Route::get('/{uuid}/alumni', [ConstituentInstitutionController::class, 'alumni'])
                ->middleware(['permission:alumni.read', 'individual.records']);
            Route::get('/{uuid}/campaigns', [ConstituentInstitutionController::class, 'campaigns'])
                ->middleware(['permission:constituents.read']);
            // Custom key-contact officers beyond the three fixed ones on the institution itself
            // (2026-10-26, client requirement) - free-typed role per entry.
            Route::post('/{uuid}/officers', [ConstituentInstitutionController::class, 'addOfficer'])
                ->middleware(['permission:constituents.update']);
            Route::patch('/{uuid}/officers/{officerUuid}', [ConstituentInstitutionController::class, 'updateOfficer'])
                ->middleware(['permission:constituents.update']);
            Route::delete('/{uuid}/officers/{officerUuid}', [ConstituentInstitutionController::class, 'removeOfficer'])
                ->middleware(['permission:constituents.update']);
            // Same gate as the institution detail page itself, not admins.read - this is "View
            // Institution" drilling into its admins, not the separate NHEF-wide User Management
            // screen (client feedback, 2026-10-16: no screen anywhere showed this before).
            Route::get('/{uuid}/admins', [ConstituentInstitutionController::class, 'admins'])
                ->middleware(['permission:constituents.read']);
        });

        Route::prefix('networking')->group(function () {
            Route::get('/alumni/search', [AlumniSearchController::class, 'index'])
                ->middleware(['permission:networking.read']);
            Route::get('/constituents', [AdminNetworkingChannelController::class, 'constituents'])
                ->middleware(['permission:networking.read']);
            Route::get('/members/{uuid}', [AdminNetworkingMemberController::class, 'show'])
                ->middleware(['permission:networking.read']);
            Route::get('/members/{uuid}/mentees', [AdminNetworkingMemberController::class, 'mentees'])
                ->middleware(['permission:networking.read']);
            Route::get('/members/{uuid}/mentors', [AdminNetworkingMemberController::class, 'mentors'])
                ->middleware(['permission:networking.read']);

            // Must be registered before /channels/{uuid}; otherwise "browse" would be swallowed
            // as a channel uuid by the wildcard route below.
            Route::get('/channels', [AdminNetworkingChannelController::class, 'index'])
                ->middleware(['permission:networking.read']);
            Route::post('/channels', [AdminNetworkingChannelController::class, 'store'])
                ->middleware(['permission:networking.create']);
            Route::get('/channels/{uuid}', [AdminNetworkingChannelController::class, 'show'])
                ->middleware(['permission:networking.read']);
            Route::patch('/channels/{uuid}', [AdminNetworkingChannelController::class, 'update'])
                ->middleware(['permission:networking.update']);
            Route::delete('/channels/{uuid}', [AdminNetworkingChannelController::class, 'destroy'])
                ->middleware(['permission:networking.delete']);
            Route::patch('/channels/{uuid}/lock', [AdminNetworkingChannelController::class, 'lock'])
                ->middleware(['permission:networking.update']);
            Route::patch('/channels/{uuid}/unlock', [AdminNetworkingChannelController::class, 'unlock'])
                ->middleware(['permission:networking.update']);

            Route::get('/channels/{uuid}/members', [AdminNetworkingChannelController::class, 'members'])
                ->middleware(['permission:networking.read']);
            Route::post('/channels/{uuid}/members', [AdminNetworkingChannelController::class, 'addMembers'])
                ->middleware(['permission:networking.update']);
            Route::delete('/channels/{uuid}/members/{memberUuid}', [AdminNetworkingChannelController::class, 'removeMember'])
                ->middleware(['permission:networking.update']);

            Route::get('/channels/{uuid}/messages', [AdminNetworkingChannelController::class, 'messages'])
                ->middleware(['permission:networking.read']);
        });
    });
});
