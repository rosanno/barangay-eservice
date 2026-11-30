<?php

use App\Http\Controllers\Api\Admin\AppointmentReportController;
use App\Http\Controllers\Api\Admin\CensusCampaignController;
use App\Http\Controllers\Api\Admin\DemographicsReportController;
use App\Http\Controllers\Api\Admin\HouseholdAdminController;
use App\Http\Controllers\Api\Admin\HouseholdStatisticsController;
use App\Http\Controllers\HouseholdController;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\Admin\AppointmentAdminController;
use App\Http\Controllers\Api\Admin\BarangaySettingController;
use App\Http\Controllers\Api\Admin\CensusReportController;
use App\Http\Controllers\Api\Admin\DocumentRequestAdminController;
use App\Http\Controllers\Api\Admin\DocumentTypeAdminController;
use App\Http\Controllers\Api\Admin\ReportsAdminController;
use App\Http\Controllers\Api\Admin\ResidentAdminController;
use App\Http\Controllers\Api\Admin\ResidentLookupController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentRequestController;
use App\Http\Controllers\Api\DocumentTypeController;
use App\Http\Controllers\Api\HouseholdSurveyController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\VerifyController;
use App\Http\Controllers\Api\Admin\PurokController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public auth routes
|--------------------------------------------------------------------------
*/
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/verify/{trackingNumber}', [VerifyController::class, 'show']);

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

    Route::post('/ai/chat', [AiController::class, 'chat'])->middleware('throttle:20,1');

    // Reference data
    Route::get('/document-types', [DocumentTypeController::class, 'index']);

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

    // Notifications — belongs here, not under /admin, since residents,
    // staff, and admin all need to read their own notifications.
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
    });

    // Profile and preferences — personal to whoever is logged in, so they
    // live here in the shared group, never under /admin.
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::patch('/', [ProfileController::class, 'update']);
        Route::put('/password', [ProfileController::class, 'updatePassword']);
    });

    Route::prefix('preferences')->group(function () {
        Route::get('/', [PreferenceController::class, 'show']);
        Route::patch('/', [PreferenceController::class, 'update']);
        Route::post('/sign-out-others', [PreferenceController::class, 'signOutOthers']);
    });

    Route::prefix('household')->group(function () {
        Route::get('/', [HouseholdController::class, 'show']);
        Route::post('/', [HouseholdController::class, 'store']);
        Route::put('/', [HouseholdController::class, 'update']);
    });

    // Household Survey (census data collection) — used by enumerators (staff)
    // and verifiers (admin). Role access is enforced inside the controller
    // via HasMiddleware, so residents get a 403.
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
    | Office routes — admin AND staff (day-to-day barangay work)
    | Uses the middleware class directly, so no alias is needed in bootstrap/app.php.
    |----------------------------------------------------------------------
    */
    Route::middleware(EnsureRole::class . ':admin,staff')->prefix('admin')->group(function () {
        Route::prefix('document-requests')->group(function () {
            Route::get('/', [DocumentRequestAdminController::class, 'index']);
            Route::post('/', [DocumentRequestAdminController::class, 'store']);
            Route::get('/{documentRequest}', [DocumentRequestAdminController::class, 'show']);
            Route::patch('/{documentRequest}/status', [DocumentRequestAdminController::class, 'updateStatus']);
        });

        Route::get('residents', [ResidentAdminController::class, 'index']);
        Route::get('residents/lookup', [ResidentLookupController::class, 'index']);
        Route::post('residents', [ResidentAdminController::class, 'store']);

        Route::prefix('appointments')->group(function () {
            Route::get('/', [AppointmentAdminController::class, 'index']);
            Route::patch('/{appointment}/status', [AppointmentAdminController::class, 'updateStatus']);
        });

        Route::get('document-types', [DocumentTypeAdminController::class, 'index']);

        Route::prefix('households')->group(function () {
            Route::get('/stats', [HouseholdAdminController::class, 'stats']);
            Route::get('/export', [HouseholdAdminController::class, 'export']);
            Route::get('/', [HouseholdAdminController::class, 'index']);
            Route::get('/{household}', [HouseholdAdminController::class, 'show'])->whereNumber('household');
            Route::patch('/{household}/status', [HouseholdAdminController::class, 'updateStatus'])->whereNumber('household');
        });

        // Puroks are reference data staff need for forms; only admins may change them (below)
        Route::apiResource('puroks', PurokController::class)->only(['index', 'show'])
            ->parameters(['puroks' => 'purok:uuid']);

        Route::get('reports', [ReportsAdminController::class, 'index']);
        Route::get('reports/demographics', DemographicsReportController::class);
        Route::get('reports/households/export', [HouseholdStatisticsController::class, 'export']);
        Route::get('reports/households', [HouseholdStatisticsController::class, 'index']);
        Route::get('reports/census/export', [CensusReportController::class, 'export']);
        Route::get('reports/census', [CensusReportController::class, 'index']);
        Route::prefix('reports/appointments')->group(function () {
            Route::get('/summary', [AppointmentReportController::class, 'summary']);
            Route::get('/export', [AppointmentReportController::class, 'export']);
            Route::get('/', [AppointmentReportController::class, 'index']);
        });
    });

    /*
    |----------------------------------------------------------------------
    | Admin-only routes
    |----------------------------------------------------------------------
    */
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::post('/ai/translate', [AiController::class, 'translate'])->middleware('throttle:30,1');

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users', [AdminUserController::class, 'store']);
        Route::get('/users/{user}', [AdminUserController::class, 'show']);
        Route::put('/users/{user}', [AdminUserController::class, 'update']);
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus']);
        Route::post('/users/{user}/reset-password', [AdminUserController::class, 'resetPassword']);
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy']);

        Route::get('settings', [BarangaySettingController::class, 'show']);
        Route::put('settings', [BarangaySettingController::class, 'update']);

        Route::post('document-types', [DocumentTypeAdminController::class, 'store']);
        Route::patch('document-types/{documentType}', [DocumentTypeAdminController::class, 'update']);

        Route::delete('households/{household}', [HouseholdAdminController::class, 'destroy'])->whereNumber('household');

        Route::apiResource('puroks', PurokController::class)->except(['index', 'show'])
            ->parameters(['puroks' => 'purok:uuid']);

        // Survey verification queue (review/approve/return reuse the shared /household-surveys endpoints)
        Route::get('household-surveys/verification', [HouseholdSurveyController::class, 'queue']);

        Route::get('census-campaigns/options', [CensusCampaignController::class, 'options']);
        Route::apiResource('census-campaigns', CensusCampaignController::class)
            ->parameters(['census-campaigns' => 'campaign']);
        Route::patch('census-campaigns/{campaign}/status', [CensusCampaignController::class, 'updateStatus']);
    });
});