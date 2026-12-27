<?php

use App\Http\Controllers\Api\Agent\AuthController;
use App\Http\Controllers\Api\Agent\CareerController;
use App\Http\Controllers\Api\Agent\CommissionController;
use App\Http\Controllers\Api\Agent\DashboardController;
use App\Http\Controllers\Api\Agent\DepositCollectionController;
use App\Http\Controllers\Api\Agent\DownlineController;
use App\Http\Controllers\Api\Agent\LeadController;
use App\Http\Controllers\Api\Agent\LookupsController;
use App\Http\Controllers\Api\Agent\NotificationController;
use App\Http\Controllers\Api\Agent\PigmiController;
use App\Http\Controllers\Api\Agent\ProfileController;
use App\Http\Controllers\Api\Agent\ShareController;
use App\Http\Controllers\Api\Agent\SupportTicketController;
use App\Http\Middleware\EnsureFullAgentMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

/*
|--------------------------------------------------------------------------
| Field Agent Mobile API (pristine-agro-app)
|--------------------------------------------------------------------------
| Base Prefix: /api/v1/agent
| Bearer Token Authentication via Laravel Sanctum
*/
Route::prefix('v1/agent')->group(function () {
    // Guest Auth
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:10,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:10,1');

    // Authenticated Agent Portal Endpoints
    Route::middleware('auth:sanctum')->group(function () {
        // Session
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Lookups Bootstrap
        Route::get('/lookups/bootstrap', [LookupsController::class, 'bootstrap']);

        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Full-agent modules (blocked for dedicated Pigmi-only collection agents)
        Route::middleware(EnsureFullAgentMiddleware::class)->group(function () {
            // Leads Management
            Route::get('/leads', [LeadController::class, 'index']);
            Route::post('/leads', [LeadController::class, 'store']);
            Route::get('/leads/{id}', [LeadController::class, 'show']);
            Route::match(['put', 'patch'], '/leads/{id}', [LeadController::class, 'update']);
            Route::patch('/leads/{id}/quick-status', [LeadController::class, 'quickStatus']);
            Route::delete('/leads/{id}', [LeadController::class, 'destroy']);

            // Downline Team Management
            Route::get('/downlines', [DownlineController::class, 'index']);
            Route::get('/downlines/next-id', [DownlineController::class, 'nextId']);
            Route::post('/downlines', [DownlineController::class, 'recruit']);
            Route::get('/downlines/{id}', [DownlineController::class, 'show']);

            // Commission Ledger
            Route::get('/commissions/overview', [CommissionController::class, 'overview']);
            Route::get('/commissions', [CommissionController::class, 'index']);
            Route::get('/commissions/{id}', [CommissionController::class, 'show']);

            // Share Management
            Route::get('/shares/summary', [ShareController::class, 'summary']);
            Route::get('/shares/customers', [ShareController::class, 'customers']);
            Route::get('/shares/transactions', [ShareController::class, 'index']);
            Route::post('/shares/purchase', [ShareController::class, 'purchase']);
            Route::get('/shares/transactions/{id}', [ShareController::class, 'show'])->whereNumber('id');
            Route::get('/shares/transactions/{id}/invoice', [ShareController::class, 'invoice'])->whereNumber('id');
            Route::get('/shares/transactions/{id}/certificate', [ShareController::class, 'certificate'])->whereNumber('id');
            Route::get('/shares/transactions/{id}/receipt', [ShareController::class, 'receipt'])->whereNumber('id');

            // Career Progression & Targets
            Route::get('/career/evaluation', [CareerController::class, 'evaluation']);
            Route::get('/career/promotion-progress', [CareerController::class, 'promotionProgress']);
            Route::get('/career/promotion-contributions', [CareerController::class, 'promotionContributions']);
            Route::get('/career/history', [CareerController::class, 'history']);
            Route::post('/career/promotion-requests', [CareerController::class, 'storePromotionRequest']);

            // Full-agent Share Card
            Route::get('/profile/share-card', [ProfileController::class, 'shareCard']);
        });

        // Pigmi Collection Module
        Route::prefix('pigmi')->group(function () {
            Route::get('/dashboard', [PigmiController::class, 'dashboard']);
            Route::get('/customers', [PigmiController::class, 'customers']);
            Route::post('/customers', [PigmiController::class, 'storeCustomer']);
            Route::get('/customers/{id}', [PigmiController::class, 'customerShow'])->whereNumber('id');
            Route::match(['put', 'patch'], '/customers/{id}', [PigmiController::class, 'updateCustomer'])->whereNumber('id');
            Route::get('/bank-qr', [PigmiController::class, 'bankQr']);
            Route::get('/collections', [PigmiController::class, 'collections']);
            Route::post('/collections', [PigmiController::class, 'storeCollection']);
            Route::get('/collections/{id}', [PigmiController::class, 'showCollection'])->whereNumber('id');
            Route::get('/collections/{id}/receipt', [PigmiController::class, 'receipt'])->whereNumber('id');
            Route::get('/collections/{id}/receipt/pdf', [PigmiController::class, 'receiptPdf'])->whereNumber('id');
            Route::post('/collections/{id}/send-email', [PigmiController::class, 'sendReceiptEmail'])->whereNumber('id');

            // Unified Deposit Scheme Collections
            Route::get('/schemes', [DepositCollectionController::class, 'schemes']);
            Route::get('/deposits', [DepositCollectionController::class, 'deposits']);
            Route::get('/deposits/{deposit}', [DepositCollectionController::class, 'showDeposit'])->whereNumber('deposit');
            Route::get('/deposits/{deposit}/settlement-preview', [DepositCollectionController::class, 'settlementPreview'])->whereNumber('deposit');
            Route::post('/deposits/{deposit}/collect', [DepositCollectionController::class, 'collect'])->whereNumber('deposit');
            Route::get('/deposit-collections', [DepositCollectionController::class, 'history']);
            Route::get('/deposit-collections/{id}/receipt', [DepositCollectionController::class, 'receipt'])->whereNumber('id');
            Route::get('/deposit-collections/{id}/receipt/pdf', [DepositCollectionController::class, 'receiptPdf'])->whereNumber('id');
        });

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/test-push', [NotificationController::class, 'sendTestPush']);
        Route::match(['put', 'patch', 'post'], '/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead']);
        Route::match(['put', 'patch'], '/notifications/{id}/read', [NotificationController::class, 'markAsRead']);

        // Push Notification Device Tokens
        Route::post('/device-tokens', [NotificationController::class, 'registerDeviceToken']);
        Route::delete('/device-tokens', [NotificationController::class, 'unregisterDeviceToken']);
        Route::post('/device-tokens/unregister', [NotificationController::class, 'unregisterDeviceToken']);

        // Profile & Security
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::match(['put', 'patch'], '/profile', [ProfileController::class, 'update']);
        Route::match(['put', 'patch', 'post'], '/profile/password', [ProfileController::class, 'changePassword']);
        Route::get('/profile/requests', [ProfileController::class, 'listRequests']);
        Route::post('/profile/requests', [ProfileController::class, 'submitRequest']);

        // Help & Support Tickets
        Route::get('/support-tickets', [SupportTicketController::class, 'index']);
        Route::post('/support-tickets', [SupportTicketController::class, 'store']);
        Route::get('/support-tickets/{id}', [SupportTicketController::class, 'show'])->whereNumber('id');
        Route::post('/support-tickets/{id}/reply', [SupportTicketController::class, 'reply'])->whereNumber('id');
    });
});
