<?php

use App\Http\Controllers\Api\Admin\AppointmentReportController;
use App\Http\Controllers\Api\Admin\CensusCampaignController;
use App\Http\Controllers\Api\Admin\CensusInsightController;
use App\Http\Controllers\Api\Admin\CensusReportController;
use App\Http\Controllers\Api\Admin\DemographicsReportController;
use App\Http\Controllers\Api\Admin\DocumentAnalysisController;
use App\Http\Controllers\Api\Admin\HouseholdAdminController;
use App\Http\Controllers\Api\Admin\HouseholdStatisticsController;
use App\Http\Controllers\HouseholdController;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\Admin\AppointmentAdminController;
use App\Http\Controllers\Api\Admin\BarangaySettingController;
use App\Http\Controllers\Api\Admin\DocumentRequestAdminController;
use App\Http\Controllers\Api\Admin\DocumentTypeAdminController;
use App\Http\Controllers\Api\Admin\ReportsAdminController;
use App\Http\Controllers\Api\Admin\ResidentAdminController;
use App\Http\Controllers\Api\Admin\ResidentLookupController;
use App\Http\Controllers\Api\Admin\UserAccountController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentRequestController;
use App\Http\Controllers\Api\DocumentTypeController;
use App\Http\Controllers\Api\HouseholdSurveyController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProfilePhotoController;
use App\Http\Controllers\Api\SetupController;
use App\Http\Controllers\Api\VerifyController;
use App\Http\Controllers\Api\Admin\PurokController;
use App\Http\Middleware\EnsurePermission as Can;
use App\Models\Barangay;
use App\Support\Permissions;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public auth routes
|--------------------------------------------------------------------------
*/
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/verify/{trackingNumber}', [VerifyController::class, 'show']);

// First-run setup (POST requires SETUP_TOKEN)
Route::get('/setup', [SetupController::class, 'status']);
Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:5,1');

// Active barangays, for the registration dropdown
Route::get('/barangays', fn() => response()->json(
    Barangay::where('is_active', true)->orderBy('name')->get(['id', 'name', 'municipality', 'province'])
));

/*
|--------------------------------------------------------------------------
| Authenticated routes (any role)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);

    // Language preference — personal to the logged-in user
    Route::patch('/me/locale', function (Request $request) {
        $data = $request->validate([
            'locale' => 'required|in:en,fil',
        ]);

        $request->user()->update(['locale' => $data['locale']]);

        return response()->noContent();
    });

    // What the signed-in user may do (drives the menu and route guards in the frontend)
    Route::get('/me/permissions', fn(Request $request) => response()->json(['data' => Permissions::forUser($request->user())]));

    // The signed-in user's barangay (name and logo for the layouts)
    Route::get('/my-barangay', function (Request $request) {
        $b = Barangay::findOrFail($request->user()->barangay_id);

        return response()->json([
            'data' => [
                'name' => $b->name,
                'logo_url' => $b->logo_path ? asset('storage/' . $b->logo_path) : null,
            ]
        ]);
    });

    Route::post('/ai/chat', [AiController::class, 'chat'])->middleware('throttle:20,1');

    // Reference data
    Route::get('/document-types', [DocumentTypeController::class, 'index']);

    // Resident services — only accounts holding the Resident role (a resident who is also an official keeps both)
    Route::middleware(Can::for('resident.services'))->group(function () {

        // Resident-facing document requests
        Route::prefix('document-requests')->group(function () {
            Route::get('/', [DocumentRequestController::class, 'index']);
            Route::post('/', [DocumentRequestController::class, 'store']);
            Route::get('/track/{trackingNumber}', [DocumentRequestController::class, 'trackByNumber']);
            Route::get('/{documentRequest}', [DocumentRequestController::class, 'show']);
            Route::post('/{documentRequest}/cancel', [DocumentRequestController::class, 'cancel']);
        });

        Route::prefix('appointments')->group(function () {
            Route::get('/', [AppointmentController::class, 'index']);
            Route::post('/', [AppointmentController::class, 'store']);
            Route::post('/{appointment}/cancel', [AppointmentController::class, 'cancel']);
        });

    }); // end resident services

    // Notifications — belongs here, not under /admin, since residents,
    // staff, and admin all need to read their own notifications.
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
    });

    // Profile and preferences — personal to whoever is logged in, so they
    // live here in the shared group, never under /admin.
    // Used by both the resident and admin "My profile" pages.
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::patch('/', [ProfileController::class, 'update']);
        Route::put('/password', [ProfileController::class, 'updatePassword']);

        // Profile photo (always the signed-in user's own)
        Route::get('/photo', [ProfilePhotoController::class, 'show']);
        Route::post('/photo', [ProfilePhotoController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('/photo', [ProfilePhotoController::class, 'destroy']);
    });

    Route::prefix('preferences')->group(function () {
        Route::get('/', [PreferenceController::class, 'show']);
        Route::patch('/', [PreferenceController::class, 'update']);
        Route::post('/sign-out-others', [PreferenceController::class, 'signOutOthers']);
    });

    Route::prefix('household')->middleware(Can::for('resident.services'))->group(function () {
        Route::get('/', [HouseholdController::class, 'show']);
        Route::post('/', [HouseholdController::class, 'store']);
        Route::put('/', [HouseholdController::class, 'update']);
    });

    // Household Survey (census data collection) — access is enforced inside the controller:
    // census.surveys.collect (enumerators) or census.surveys.verify (verifiers).
    Route::prefix('household-surveys')->group(function () {
        Route::get('/options', [HouseholdSurveyController::class, 'options']);
        Route::get('/residents', [HouseholdSurveyController::class, 'residents']);
        Route::get('/', [HouseholdSurveyController::class, 'index']);
        Route::post('/', [HouseholdSurveyController::class, 'store']);
        Route::get('/{survey}', [HouseholdSurveyController::class, 'show'])->whereNumber('survey');
        Route::put('/{survey}', [HouseholdSurveyController::class, 'update'])->whereNumber('survey');
        Route::post('/{survey}/submit', [HouseholdSurveyController::class, 'submit'])->whereNumber('survey');
        Route::get('/{survey}/comparison', [HouseholdSurveyController::class, 'comparison'])->whereNumber('survey');
        Route::post('/{survey}/verify', [HouseholdSurveyController::class, 'verify'])->whereNumber('survey');
    });

    /*
    |----------------------------------------------------------------------
    | Back-office routes — every route names the permission it needs.
    | Who has which permission: config/permissions.php
    |----------------------------------------------------------------------
    */
    Route::prefix('admin')->group(function () {

        // Document requests
        Route::prefix('document-requests')->group(function () {
            Route::get('/', [DocumentRequestAdminController::class, 'index'])->middleware(Can::for('documents.view'));
            Route::post('/', [DocumentRequestAdminController::class, 'store'])->middleware(Can::for('documents.create'));
            Route::get('/{documentRequest}', [DocumentRequestAdminController::class, 'show'])->middleware(Can::for('documents.view'));
            Route::patch('/{documentRequest}/status', [DocumentRequestAdminController::class, 'updateStatus'])->middleware(Can::for('documents.approve'));

            // AI document processing
            Route::get('/{documentRequest}/analyses', [DocumentAnalysisController::class, 'index'])->middleware(Can::for('documents.view'));
            Route::post('/{documentRequest}/attachments/{attachment}/analyze', [DocumentAnalysisController::class, 'store'])
                ->whereNumber('attachment')
                ->middleware(['throttle:20,1', Can::for('documents.approve')]);
        });

        // AI document processing: staff review
        Route::patch('analyses/{analysis}/review', [DocumentAnalysisController::class, 'review'])
            ->middleware(Can::for('documents.approve'));

        Route::get('document-types', [DocumentTypeAdminController::class, 'index'])->middleware(Can::for('documents.view'));
        Route::post('document-types', [DocumentTypeAdminController::class, 'store'])->middleware(Can::for('settings.manage'));
        Route::patch('document-types/{documentType}', [DocumentTypeAdminController::class, 'update'])->middleware(Can::for('settings.manage'));

        // Residents
        Route::get('residents', [ResidentAdminController::class, 'index'])->middleware(Can::for('residents.view'));
        Route::get('residents/lookup', [ResidentLookupController::class, 'index'])->middleware(Can::for('residents.view'));
        Route::post('residents', [ResidentAdminController::class, 'store'])->middleware(Can::for('residents.create'));

        // Appointments
        Route::prefix('appointments')->group(function () {
            Route::get('/', [AppointmentAdminController::class, 'index'])->middleware(Can::for('appointments.view'));
            Route::patch('/{appointment}/status', [AppointmentAdminController::class, 'updateStatus'])->middleware(Can::for('appointments.manage'));
        });

        // Households and puroks
        Route::prefix('households')->group(function () {
            Route::get('/stats', [HouseholdAdminController::class, 'stats'])->middleware(Can::for('households.view'));
            Route::get('/export', [HouseholdAdminController::class, 'export'])->middleware(Can::for('reports.export'));
            Route::get('/', [HouseholdAdminController::class, 'index'])->middleware(Can::for('households.view'));
            Route::get('/{household}', [HouseholdAdminController::class, 'show'])->whereNumber('household')->middleware(Can::for('households.view'));
            Route::patch('/{household}/status', [HouseholdAdminController::class, 'updateStatus'])->whereNumber('household')->middleware(Can::for('households.manage'));
            Route::delete('/{household}', [HouseholdAdminController::class, 'destroy'])->whereNumber('household')->middleware(Can::for('households.delete'));
        });

        // Resident search for the purok leader picker
        Route::get('resident-options', [PurokController::class, 'residentOptions'])->middleware(Can::for('puroks.manage'));

        Route::apiResource('puroks', PurokController::class)->only(['index', 'show'])
            ->parameters(['puroks' => 'purok:uuid'])->middleware(Can::for('households.view'));
        Route::apiResource('puroks', PurokController::class)->except(['index', 'show'])
            ->parameters(['puroks' => 'purok:uuid'])->middleware(Can::for('puroks.manage'));

        // Reports
        Route::get('reports', [ReportsAdminController::class, 'index'])->middleware(Can::for('reports.view'));
        Route::get('reports/demographics', DemographicsReportController::class)->middleware(Can::for('reports.view'));
        Route::get('reports/households/export', [HouseholdStatisticsController::class, 'export'])->middleware(Can::for('reports.export'));
        Route::get('reports/households', [HouseholdStatisticsController::class, 'index'])->middleware(Can::for('reports.view'));
        Route::get('reports/census/export', [CensusReportController::class, 'export'])->middleware(Can::for('reports.export'));
        Route::get('reports/census', [CensusReportController::class, 'index'])->middleware(Can::for('reports.view'));
        Route::prefix('reports/appointments')->group(function () {
            Route::get('/summary', [AppointmentReportController::class, 'summary'])->middleware(Can::for('reports.view'));
            Route::get('/export', [AppointmentReportController::class, 'export'])->middleware(Can::for('reports.export'));
            Route::get('/', [AppointmentReportController::class, 'index'])->middleware(Can::for('reports.view'));
        });

        // AI census and demographic insights
        Route::get('census-insights', [CensusInsightController::class, 'show'])->middleware(Can::for('reports.view'));
        Route::post('census-insights', [CensusInsightController::class, 'generate'])->middleware(['throttle:5,1', Can::for('reports.view')]);

        // Census
        Route::get('household-surveys/verification', [HouseholdSurveyController::class, 'queue'])->middleware(Can::for('census.surveys.verify'));
        Route::get('census-campaigns/options', [CensusCampaignController::class, 'options'])->middleware(Can::for('census.campaigns.manage'));
        Route::apiResource('census-campaigns', CensusCampaignController::class)
            ->parameters(['census-campaigns' => 'campaign'])->middleware(Can::for('census.campaigns.manage'));
        Route::patch('census-campaigns/{campaign}/status', [CensusCampaignController::class, 'updateStatus'])->middleware(Can::for('census.campaigns.manage'));

        // User accounts
        Route::middleware(Can::for('users.manage'))->group(function () {
            Route::get('users/meta', [UserAccountController::class, 'meta']); // before users/{user}
            Route::get('users/lookup', [UserAccountController::class, 'lookup']);
            Route::get('users', [UserAccountController::class, 'index']);
            Route::post('users', [UserAccountController::class, 'store']);
            Route::get('users/{user}', [UserAccountController::class, 'show']);
            Route::get('users/{user}/photo', [ProfilePhotoController::class, 'showForUser']);
            Route::put('users/{user}', [UserAccountController::class, 'update']);
            Route::patch('users/{user}/status', [UserAccountController::class, 'updateStatus']);
            Route::post('users/{user}/reset-password', [UserAccountController::class, 'resetPassword']);
            Route::delete('users/{user}', [UserAccountController::class, 'destroy']);
        });

        // System
        Route::get('settings', [BarangaySettingController::class, 'show'])->middleware(Can::for('settings.manage'));
        Route::put('settings', [BarangaySettingController::class, 'update'])->middleware(Can::for('settings.manage'));
        Route::post('/ai/translate', [AiController::class, 'translate'])->middleware(['throttle:30,1', Can::for('settings.manage')]);
    });
});