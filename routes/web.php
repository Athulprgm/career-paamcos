<?php

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\CareerController;
use App\Http\Controllers\Admin\CommissionController;
use App\Http\Controllers\Admin\CommissionRuleController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DepositController;
use App\Http\Controllers\Admin\DepositSchemeController;
use App\Http\Controllers\Admin\DepositTypeController;
use App\Http\Controllers\Admin\LeadController as AdminLeadController;
use App\Http\Controllers\Admin\PigmiController as AdminPigmiController;
use App\Http\Controllers\Admin\PigmiOperationsController as AdminPigmiOperationsController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ShareController as AdminShareController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\TargetManagementController;
use App\Http\Controllers\Agent\DashboardController as AgentDashboardController;
use App\Http\Controllers\Agent\DownlineAgentController;
use App\Http\Controllers\Agent\LeadController as AgentLeadController;
use App\Http\Controllers\Agent\NotificationController as AgentNotificationController;
use App\Http\Controllers\Agent\PerformanceController as AgentPerformanceController;
use App\Http\Controllers\Agent\PigmiController as AgentPigmiController;
use App\Http\Controllers\Agent\PigmiDepositController as AgentPigmiDepositController;
use App\Http\Controllers\Agent\ShareController as AgentShareController;
use App\Http\Controllers\Agent\SupportTicketController as AgentSupportTicketController;
use App\Http\Controllers\Agent\TargetController as AgentTargetController;
use App\Http\Controllers\AgentLoginController;
use App\Http\Controllers\AgentMagicLoginController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\BranchAdmin\DashboardController as BranchAdminDashboardController;
use App\Http\Controllers\BranchAdmin\NotificationController as BranchAdminNotificationController;
use App\Http\Controllers\BranchLoginController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\PublicStorageController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\SuperAdmin\AgentPasswordController;
use App\Http\Controllers\SuperAdmin\AgentProfileRequestController;
use App\Http\Controllers\SuperAdmin\AgentRankController;
use App\Http\Controllers\SuperAdmin\AppReleaseController;
use App\Http\Controllers\SuperAdmin\AuthController as SuperAdminAuthController;
use App\Http\Controllers\SuperAdmin\BranchAdminController;
use App\Http\Controllers\SuperAdmin\BranchController;
use App\Http\Controllers\SuperAdmin\CommissionMaintenanceController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\DepositCommissionSchemeController;
use App\Http\Controllers\SuperAdmin\DepositInterestRateController;
use App\Http\Controllers\SuperAdmin\FinancialPolicyController;
use App\Http\Controllers\SuperAdmin\MailDeliveryController;
use App\Http\Controllers\SuperAdmin\MailInboxController;
use App\Http\Controllers\SuperAdmin\PasswordResetController;
use App\Http\Controllers\SuperAdmin\PermissionController;
use App\Http\Controllers\SuperAdmin\ProfileController;
use App\Http\Controllers\SuperAdmin\PromotionManagementController;
use App\Http\Controllers\SuperAdmin\PromotionRuleController;
use App\Http\Controllers\SuperAdmin\StaffPositionController;
use App\Http\Controllers\SuperAdmin\StorageLinkController;
use App\Http\Controllers\SuperAdmin\SupportTicketController as SuperAdminSupportTicketController;
use App\Mail\AccountWelcomeMail;
use App\Mail\AgentLoginLinkMail;
use App\Mail\ResetPasswordMail;
use App\Mail\TestEmail;
use App\Models\Agent;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public / Root Redirection (Get Started landing page completely removed)
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    if (auth()->check()) {
        if (auth()->user()->isSuperAdmin()) {
            return redirect()->route('superadmin.dashboard');
        }
        if (auth()->user()->isBranchAdmin()) {
            return redirect()->route('branch-admin.dashboard');
        }
        if (auth()->user()->isAgent()) {
            return redirect()->route('agent.dashboard');
        }
        if (auth()->user()->isStaff()) {
            return redirect()->route('staff.dashboard');
        }
    }

    return redirect()->route('login');
})->name('welcome');

// Canonical root login & password reset routes
Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => redirect()->route('superadmin.login'))->name('login');
    Route::post('/login', [SuperAdminAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');

    Route::get('/forgot-password', fn () => redirect()->route('superadmin.password.request', request()->only(['portal', 'branch'])))->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});

// Dedicated Branch Login Routes
Route::get('/branch/{code}', [BranchLoginController::class, 'redirectToLogin'])->name('branch.direct');
Route::middleware('guest')->group(function () {
    Route::get('/branch/{code}/login', [BranchLoginController::class, 'showLogin'])->name('branch.login');
    Route::post('/branch/{code}/login', [BranchLoginController::class, 'login'])->middleware('throttle:10,1')->name('branch.login.post');
});

// Dedicated Common Agent Login Routes (Free Field Agents)
Route::get('/agent', [AgentLoginController::class, 'redirectToLogin'])->name('agent.direct');
Route::middleware('guest')->group(function () {
    Route::get('/agent/login', [AgentLoginController::class, 'showLogin'])->name('agent.login');
    Route::post('/agent/login', [AgentLoginController::class, 'login'])->middleware('throttle:10,1')->name('agent.login.post');
});

// Agent Direct Magic Login Route (Signed, Rate-Limited, Single-Use URL)
Route::get('/agent/magic-login/{agent}', [AgentMagicLoginController::class, 'login'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('agent.magic-login');

Route::post('/logout', [SuperAdminAuthController::class, 'logout'])->name('logout');

// Public Privacy Policy pages (Web Software & Field Agent Mobile App)
Route::prefix('privacy-policy')->name('privacy-policy.')->group(function () {
    Route::get('/software', [PrivacyPolicyController::class, 'software'])->name('software');
    Route::get('/app', [PrivacyPolicyController::class, 'app'])->name('app');
});

// Public Official Mobile App Download Page, Direct APK, Smart Google Play Redirect & QR Code
Route::prefix('download-app')->name('app.download')->group(function () {
    Route::get('/', [AppDownloadController::class, 'show']);
    Route::get('/apk', [AppDownloadController::class, 'downloadApk'])
        ->middleware('throttle:30,1')
        ->name('.apk');
    Route::get('/google-play', [AppDownloadController::class, 'googlePlay'])->name('.google-play');
    Route::get('/qr.svg', [AppDownloadController::class, 'qrCode'])->name('.qr');
});

// Public storage fallback route when public/storage symlink is missing or restricted on live hosting
Route::get('/storage/{path}', PublicStorageController::class)
    ->where('path', '.*')
    ->name('storage.public');

// Cryptographically signed printable Pigmi receipt & payment evidence for mobile app WebView/image access
Route::get('/pigmi/documents/{pigmiCollection}/receipt', [AdminPigmiController::class, 'signedReceipt'])
    ->name('pigmi.signed.receipt')
    ->middleware('signed')
    ->whereNumber('pigmiCollection');
Route::get('/pigmi/documents/deposit-collections/{submission}/receipt', [AdminPigmiController::class, 'signedDepositReceipt'])
    ->name('pigmi.signed.deposit-receipt')
    ->middleware('signed')
    ->whereNumber('submission');
Route::get('/pigmi/documents/{type}/{id}/evidence', [AdminPigmiController::class, 'signedEvidence'])
    ->name('pigmi.signed.evidence')
    ->middleware('signed')
    ->whereIn('type', ['pigmi', 'deposit', 'kyc'])
    ->whereNumber('id');

// Cryptographically signed Share documents for mobile app WebView/browser access
Route::get('/shares/documents/{shareTransaction}/receipt', [AgentShareController::class, 'signedReceipt'])
    ->name('shares.signed.receipt')
    ->middleware('signed')
    ->whereNumber('shareTransaction');
Route::get('/shares/documents/{shareTransaction}/certificate', [AgentShareController::class, 'signedCertificate'])
    ->name('shares.signed.certificate')
    ->middleware('signed')
    ->whereNumber('shareTransaction');
Route::get('/shares/documents/agent/{agent}/card', [AgentShareController::class, 'signedCard'])
    ->name('shares.signed.card')
    ->middleware('signed')
    ->whereNumber('agent');

if (app()->environment('local', 'testing')) {
    Route::get('/mail-preview', function () {
        return new TestEmail('Classic minimal design verification for Apple, Google, Samsung & major clients.');
    })->name('mail.preview');

    Route::get('/mail-preview/reset-password', function () {
        $dummyUser = new User([
            'name' => 'Demo User',
            'email' => 'demo.user@example.com',
        ]);

        return new ResetPasswordMail($dummyUser, 'sample-token-123', url('/reset-password/sample-token-123?email=demo.user@example.com'));
    })->name('mail.preview.reset-password');

    Route::get('/mail-preview/agent-welcome', function () {
        return new AccountWelcomeMail(
            recipientName: 'Rahul Menon',
            accountType: 'Agent',
            loginEmail: 'rahul.menon@example.com',
            rawPassword: 'Mc#4821xQ',
            loginUrl: route('agent.login'),
            identifier: 'AGT 2026 00147',
            branchName: null,
            roleOrRank: 'Associate'
        );
    })->name('mail.preview.agent-welcome');

    Route::get('/mail-preview/agent-login-link', function () {
        $demoAgent = new Agent([
            'name' => 'Rahul Menon',
            'email' => 'rahul.menon@example.com',
            'member_code' => 'AGT 2026 00147',
            'agent_id' => 'AGT 2026 00147',
        ]);

        return new AgentLoginLinkMail(
            agent: $demoAgent,
            loginLink: route('agent.login'),
            expiresAt: null
        );
    })->name('mail.preview.agent-login-link');

    Route::get('/mail-preview/welcome-credentials', function () {
        return new AccountWelcomeMail(
            recipientName: 'Kavita Nair',
            accountType: 'Branch Admin',
            loginEmail: 'kavita.nair@example.com',
            rawPassword: 'Br#7291mK',
            loginUrl: route('branch.login', ['code' => 'BR001']),
            identifier: 'BR001',
            branchName: 'Kanhangad Main Branch',
            roleOrRank: 'Branch Administrator',
            customMessage: 'Your Branch Admin workspace has been provisioned for daily operations.'
        );
    })->name('mail.preview.welcome-credentials');
}

/*
|--------------------------------------------------------------------------
| Admin — Operational Routes (Super Admin, Branch Admin, Agents)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
    // Admin Dashboard
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Staff Module
    Route::resource('staff', StaffController::class);
    Route::post('staff/{staff}/toggle-status', [StaffController::class, 'toggleStatus'])
        ->name('staff.toggle-status');

    // Agent Module
    Route::get('agents/next-id', [AgentController::class, 'nextId'])
        ->name('agents.next-id');
    Route::post('agents/{agent}/send-login-link', [AgentController::class, 'sendLoginLink'])
        ->name('agents.send-login-link');
    Route::get('agents/{agent}/login-link', [AgentController::class, 'loginLink'])
        ->name('agents.login-link');
    Route::resource('agents', AgentController::class);
    Route::post('agents/{agent}/toggle-status', [AgentController::class, 'toggleStatus'])
        ->name('agents.toggle-status');
    Route::post('agents/{agent}/accept', [AgentController::class, 'accept'])
        ->name('agents.accept');
    Route::post('agents/{agent}/verify', [AgentController::class, 'accept'])
        ->name('agents.verify');
    Route::post('agents/{agent}/reject', [AgentController::class, 'reject'])
        ->name('agents.reject');

    // Leads Module (Admin & Branch Admin view agent leads)
    Route::get('leads', [AdminLeadController::class, 'index'])->name('leads.index');
    Route::get('leads/{lead}', [AdminLeadController::class, 'show'])->name('leads.show');
    Route::patch('leads/{lead}/status', [AdminLeadController::class, 'updateStatus'])->name('leads.update-status');
    Route::delete('leads/{lead}', [AdminLeadController::class, 'destroy'])->name('leads.destroy');

    // Deposit Types Module (Master configuration synchronized with Deposit Schemes)
    Route::get('deposit-types/preview-code', [DepositTypeController::class, 'previewCode'])
        ->name('deposit-types.preview-code');
    Route::get('deposit-types/{depositType}/details', [DepositTypeController::class, 'details'])
        ->name('deposit-types.details');
    Route::post('deposit-types/{depositType}/toggle-status', [DepositTypeController::class, 'toggleStatus'])
        ->name('deposit-types.toggle-status');
    Route::post('deposit-types/{depositType}/sync-schemes', [DepositTypeController::class, 'syncSchemes'])
        ->name('deposit-types.sync-schemes');
    Route::resource('deposit-types', DepositTypeController::class)->except(['show']);

    // Deposit Schemes Module
    Route::post('deposit-schemes/sync-types', [DepositSchemeController::class, 'syncFromTypes'])
        ->name('deposit-schemes.sync-types');
    Route::get('deposit-schemes/preview-code', [DepositSchemeController::class, 'previewCode'])
        ->name('deposit-schemes.preview-code');
    Route::get('deposit-schemes/{depositScheme}/rate-for-tenure', [DepositSchemeController::class, 'getRateForTenure'])
        ->name('deposit-schemes.rate-for-tenure');
    Route::get('deposit-schemes/{depositScheme}/rates', [DepositSchemeController::class, 'getRates'])
        ->name('deposit-schemes.rates');
    Route::get('deposit-schemes/{depositScheme}/clone', [DepositSchemeController::class, 'clone'])
        ->name('deposit-schemes.clone');
    Route::post('deposit-schemes/{depositScheme}/duplicate', [DepositSchemeController::class, 'duplicate'])
        ->name('deposit-schemes.duplicate');
    Route::resource('deposit-schemes', DepositSchemeController::class);
    Route::post('deposit-schemes/{depositScheme}/toggle-status', [DepositSchemeController::class, 'toggleStatus'])
        ->name('deposit-schemes.toggle-status');

    // Deposits Module
    Route::get('deposits/agent-leads/{agent}', [DepositController::class, 'getAgentLeads'])
        ->name('deposits.agent-leads');
    Route::get('deposits-history', [DepositController::class, 'history'])
        ->name('deposits.history');
    Route::resource('deposits', DepositController::class)->whereNumber('deposit');
    Route::post('deposits/{deposit}/verify', [DepositController::class, 'verify'])
        ->name('deposits.verify');
    Route::post('deposits/{deposit}/return-correction', [DepositController::class, 'returnForCorrection'])
        ->name('deposits.return-correction');
    Route::post('deposits/{deposit}/approve', [DepositController::class, 'approve'])
        ->name('deposits.approve');
    Route::post('deposits/{deposit}/reject', [DepositController::class, 'reject'])
        ->name('deposits.reject');
    Route::post('deposits/{deposit}/activate', [DepositController::class, 'activate'])
        ->name('deposits.activate');
    Route::post('deposits/{deposit}/mature', [DepositController::class, 'mature'])
        ->name('deposits.mature');
    Route::post('deposits/{deposit}/close', [DepositController::class, 'close'])
        ->name('deposits.close');
    Route::get('deposits/{deposit}/settlement-preview', [DepositController::class, 'settlementPreview'])
        ->name('deposits.settlement-preview');
    Route::post('deposits/{deposit}/settlements/request', [DepositController::class, 'requestSettlement'])
        ->name('deposits.settlements.request');
    Route::post('deposits/{deposit}/settlements/{settlement}/approve', [DepositController::class, 'approveSettlement'])
        ->name('deposits.settlements.approve')
        ->whereNumber('settlement');
    Route::post('deposits/{deposit}/settlements/{settlement}/reject', [DepositController::class, 'rejectSettlement'])
        ->name('deposits.settlements.reject')
        ->whereNumber('settlement');
    Route::get('deposits/{deposit}/settlements/{settlement}/voucher', [DepositController::class, 'settlementVoucher'])
        ->name('deposits.settlements.voucher')
        ->whereNumber('settlement');
    Route::get('deposits/{deposit}/voucher', [DepositController::class, 'voucher'])
        ->name('deposits.voucher');
    Route::post('deposits/{deposit}/penalties/assess', [DepositController::class, 'assessPenalties'])
        ->name('deposits.penalties.assess');
    Route::post('deposits/{deposit}/penalties/{penalty}/waive', [DepositController::class, 'waivePenalty'])
        ->name('deposits.penalties.waive')
        ->whereNumber('penalty');
    Route::post('deposits/{deposit}/penalties/{penalty}/pay', [DepositController::class, 'payPenalty'])
        ->name('deposits.penalties.pay')
        ->whereNumber('penalty');

    // Commission Management Module
    Route::get('commissions/overview', [CommissionController::class, 'overview'])
        ->name('commissions.overview');
    Route::get('commissions/pending', [CommissionController::class, 'pending'])
        ->name('commissions.pending');
    Route::get('commissions/approved', [CommissionController::class, 'approved'])
        ->name('commissions.approved');
    Route::get('commissions/payable', [CommissionController::class, 'payable'])
        ->name('commissions.payable');
    Route::get('commissions/paid', [CommissionController::class, 'paid'])
        ->name('commissions.paid');
    Route::get('commissions/history', [CommissionController::class, 'history'])
        ->name('commissions.history');
    Route::post('commissions/{commission}/approve', [CommissionController::class, 'approve'])
        ->name('commissions.approve');
    Route::post('commissions/{commission}/reject', [CommissionController::class, 'reject'])
        ->name('commissions.reject');
    Route::post('commissions/{commission}/mark-payable', [CommissionController::class, 'markPayable'])
        ->name('commissions.mark-payable');
    Route::get('commissions/{commission}/pay', [CommissionController::class, 'showPaymentForm'])
        ->name('commissions.pay');
    Route::post('commissions/{commission}/pay', [CommissionController::class, 'processPayment'])
        ->name('commissions.process-payment');
    Route::get('commissions/{commission}/voucher', [CommissionController::class, 'voucher'])
        ->name('commissions.voucher');
    Route::resource('commissions', CommissionController::class)->only(['index', 'show']);

    // Commission Rules Module
    Route::resource('commission-rules', CommissionRuleController::class)->except(['destroy']);
    Route::post('commission-rules/{commissionRule}/toggle-status', [CommissionRuleController::class, 'toggleStatus'])
        ->name('commission-rules.toggle-status');

    // Career & Performance Module (Phase 7)
    Route::get('career/overview', [CareerController::class, 'overview'])
        ->name('career.overview');
    Route::get('career/performance', [CareerController::class, 'performance'])
        ->name('career.performance');
    Route::get('career/performance/{agent}', [CareerController::class, 'agentPerformance'])
        ->name('career.agent-performance');
    Route::get('career/promotion-requests', [CareerController::class, 'promotionRequests'])
        ->name('career.requests.index');
    Route::get('career/approved-promotions', [CareerController::class, 'approvedPromotions'])
        ->name('career.requests.approved');
    Route::get('career/history', [CareerController::class, 'history'])
        ->name('career.history');
    Route::get('career/requests/create/{agent}', [CareerController::class, 'createRequest'])
        ->name('career.requests.create');
    Route::post('career/requests/store/{agent}', [CareerController::class, 'storeRequest'])
        ->name('career.requests.store');
    Route::get('career/requests/{promotionRequest}', [CareerController::class, 'showRequest'])
        ->name('career.requests.show');
    Route::post('career/requests/{promotionRequest}/approve', [CareerController::class, 'approve'])
        ->name('career.requests.approve');
    Route::post('career/requests/{promotionRequest}/reject', [CareerController::class, 'reject'])
        ->name('career.requests.reject');

    // Financial Year Agent Target Management Module
    Route::prefix('targets')->name('targets.')->group(function () {
        Route::get('/', [TargetManagementController::class, 'index'])->name('index');
        Route::get('configurations', [TargetManagementController::class, 'configurations'])->name('configurations');
        Route::get('configurations/create', [TargetManagementController::class, 'createConfiguration'])->name('configurations.create');
        Route::post('configurations', [TargetManagementController::class, 'storeConfiguration'])->name('configurations.store');
        Route::get('configurations/{target}/edit', [TargetManagementController::class, 'editConfiguration'])->name('configurations.edit');
        Route::put('configurations/{target}', [TargetManagementController::class, 'updateConfiguration'])->name('configurations.update');
        Route::post('configurations/{target}/toggle-status', [TargetManagementController::class, 'toggleConfigurationStatus'])->name('configurations.toggle-status');

        Route::get('agents', [TargetManagementController::class, 'agentPerformance'])->name('agents.index');
        Route::get('agents/{agent}', [TargetManagementController::class, 'agentDetails'])->name('agents.show');
        Route::post('agents/{agent}/assign-custom', [TargetManagementController::class, 'assignCustomTarget'])->name('agents.assign-custom');

        Route::get('history', [TargetManagementController::class, 'history'])->name('history');

        Route::post('financial-years', [TargetManagementController::class, 'storeFinancialYear'])->name('financial-years.store');
        Route::post('financial-years/{financialYear}/set-current', [TargetManagementController::class, 'setCurrentFinancialYear'])->name('financial-years.set-current');
    });

    // Reports & Analytics Module (Phase 8)
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'overview'])->name('overview');
        Route::get('customers', [ReportController::class, 'customers'])->name('customers');
        Route::get('customers/export', [ReportController::class, 'exportCustomers'])->name('customers.export');
        Route::get('deposits', [ReportController::class, 'deposits'])->name('deposits');
        Route::get('deposits/export', [ReportController::class, 'exportDeposits'])->name('deposits.export');
        Route::get('commissions', [ReportController::class, 'commissions'])->name('commissions');
        Route::get('commissions/export', [ReportController::class, 'exportCommissions'])->name('commissions.export');
        Route::get('agents', [ReportController::class, 'agentPerformance'])->name('agents');
        Route::get('agents/export', [ReportController::class, 'exportAgentPerformance'])->name('agents.export');
        Route::get('career', [ReportController::class, 'career'])->name('career');
        Route::get('career/export', [ReportController::class, 'exportCareer'])->name('career.export');
        Route::get('audit', [ReportController::class, 'audit'])->name('audit');
        Route::get('audit/export', [ReportController::class, 'exportAudit'])->name('audit.export');
        Route::get('shares', [ReportController::class, 'shares'])->name('shares');
        Route::get('shares/export', [ReportController::class, 'exportShares'])->name('shares.export');
    });

    // Shareholding & Certificates Module
    Route::prefix('shares')->name('shares.')->group(function () {
        Route::get('/', [AdminShareController::class, 'index'])->name('index');
        Route::get('transactions', [AdminShareController::class, 'transactions'])->name('transactions');
        Route::get('create', [AdminShareController::class, 'create'])->name('create');
        Route::get('holder-summary', [AdminShareController::class, 'holderSummary'])->name('holder-summary');
        Route::post('/', [AdminShareController::class, 'store'])->name('store');
        Route::get('accounts/{shareAccount}', [AdminShareController::class, 'show'])->name('show')->whereNumber('shareAccount');
        Route::get('transactions/{shareTransaction}', [AdminShareController::class, 'showTransaction'])->name('transactions.show')->whereNumber('shareTransaction');
        Route::post('transactions/{shareTransaction}/verify', [AdminShareController::class, 'verify'])->name('transactions.verify')->whereNumber('shareTransaction');
        Route::post('transactions/{shareTransaction}/approve', [AdminShareController::class, 'approve'])->name('transactions.approve')->whereNumber('shareTransaction');
        Route::post('transactions/{shareTransaction}/reject', [AdminShareController::class, 'reject'])->name('transactions.reject')->whereNumber('shareTransaction');
        Route::get('transactions/{shareTransaction}/receipt', [AdminShareController::class, 'receipt'])->name('transactions.receipt')->whereNumber('shareTransaction');
        Route::get('transactions/{shareTransaction}/certificate', [AdminShareController::class, 'certificate'])->name('transactions.certificate')->whereNumber('shareTransaction');
    });

    // Settings Module — Exclusively Profile Settings
    Route::get('settings', function () {
        return redirect()->route('superadmin.profile');
    })->name('settings.index');

    // Pigmi Collection Module
    Route::prefix('pigmi')->name('pigmi.')->group(function () {
        Route::get('/', [AdminPigmiController::class, 'dashboard'])->name('dashboard');
        Route::get('customers', [AdminPigmiController::class, 'customers'])->name('customers');
        Route::post('customers', [AdminPigmiController::class, 'storeCustomer'])->name('customers.store');
        Route::get('customers/{customer}', [AdminPigmiController::class, 'showCustomer'])->name('customers.show')->whereNumber('customer');
        Route::put('customers/{pigmiCustomerAccount}', [AdminPigmiController::class, 'updateCustomer'])->name('customers.update')->whereNumber('pigmiCustomerAccount');

        Route::get('agents', [AdminPigmiController::class, 'agents'])->name('agents');
        Route::get('agents/activate-existing', [AdminPigmiController::class, 'activateExistingForm'])->name('agents.activate-existing');
        Route::post('agents/activate-existing', [AdminPigmiController::class, 'activateExistingStore'])->name('agents.activate-existing.store');
        Route::get('agents/create-collection-agent', [AdminPigmiController::class, 'createCollectionAgentForm'])->name('agents.create-collection-agent');
        Route::post('agents/create-collection-agent', [AdminPigmiController::class, 'createCollectionAgentStore'])->name('agents.create-collection-agent.store');
        Route::get('agents/{agent}', [AdminPigmiController::class, 'showAgent'])->name('agents.show')->whereNumber('agent');
        Route::put('agents/{agent}', [AdminPigmiController::class, 'updateAgent'])->name('agents.update')->whereNumber('agent');
        Route::post('agents/{agent}/toggle-status', [AdminPigmiController::class, 'toggleAgentStatus'])->name('agents.toggle-status')->whereNumber('agent');

        Route::get('limits', [AdminPigmiController::class, 'limits'])->name('limits');
        Route::post('limits/{agent}', [AdminPigmiController::class, 'updateLimits'])->name('limits.update')->whereNumber('agent');

        Route::get('interest-rates', [AdminPigmiController::class, 'interestRates'])->name('interest-rates');
        Route::post('interest-rates/default', [AdminPigmiController::class, 'updateDefaultInterestRate'])->name('interest-rates.default');
        Route::put('interest-rates/{pigmiCustomerAccount}', [AdminPigmiController::class, 'updateCustomerInterestRate'])->name('interest-rates.customer')->whereNumber('pigmiCustomerAccount');

        Route::get('bank-qr', [AdminPigmiController::class, 'bankQr'])->name('bank-qr');
        Route::post('bank-qr', [AdminPigmiController::class, 'updateBankQr'])->name('bank-qr.update');
        Route::get('bank-qr/preview', [AdminPigmiController::class, 'previewDynamicQr'])->name('bank-qr.preview');

        Route::get('verifications', [AdminPigmiController::class, 'verifications'])->name('verifications');
        Route::post('collections/{pigmiCollection}/verify', [AdminPigmiController::class, 'verify'])->name('collections.verify')->whereNumber('pigmiCollection');
        Route::post('collections/{pigmiCollection}/reject', [AdminPigmiController::class, 'reject'])->name('collections.reject')->whereNumber('pigmiCollection');
        Route::post('collections/{pigmiCollection}/send-email', [AdminPigmiController::class, 'sendReceiptEmail'])->name('collections.send-email')->whereNumber('pigmiCollection');
        Route::get('collections/{pigmiCollection}/receipt', [AdminPigmiController::class, 'receipt'])->name('collections.receipt')->whereNumber('pigmiCollection');
        Route::get('collections/{pigmiCollection}/evidence', [AdminPigmiController::class, 'collectionEvidence'])->name('collections.evidence')->whereNumber('pigmiCollection');
        Route::get('deposit-submissions/{submission}/evidence', [AdminPigmiController::class, 'depositSubmissionEvidence'])->name('deposit-submissions.evidence')->whereNumber('submission');

        Route::get('ledger', [AdminPigmiController::class, 'ledgerIndex'])->name('ledger');
        Route::get('ledger/{pigmiCustomerAccount}', [AdminPigmiController::class, 'ledgerShow'])->name('ledger.show')->whereNumber('pigmiCustomerAccount');

        Route::get('reports', [AdminPigmiController::class, 'reports'])->name('reports');
        Route::get('reports/export', [AdminPigmiController::class, 'exportReport'])->name('reports.export');

        // Unified Collection Operations: Assignments (Super Admin), Settlements, Reversals & Audit Logs
        Route::get('assignments', [AdminPigmiOperationsController::class, 'assignments'])->name('assignments');
        Route::post('assignments/assign', [AdminPigmiOperationsController::class, 'assignCustomer'])->name('assignments.assign');
        Route::post('assignments/bulk', [AdminPigmiOperationsController::class, 'bulkAssignCustomers'])->name('assignments.bulk');
        Route::post('assignments/remove', [AdminPigmiOperationsController::class, 'removeAssignment'])->name('assignments.remove');

        Route::post('collections/{pigmiCollection}/reverse', [AdminPigmiOperationsController::class, 'reversePigmiCollection'])->name('collections.reverse')->whereNumber('pigmiCollection');
        Route::post('deposit-submissions/{submission}/verify', [AdminPigmiOperationsController::class, 'verifyDepositSubmission'])->name('deposit-submissions.verify')->whereNumber('submission');
        Route::post('deposit-submissions/{submission}/reject', [AdminPigmiOperationsController::class, 'rejectDepositSubmission'])->name('deposit-submissions.reject')->whereNumber('submission');
        Route::post('deposit-submissions/{submission}/reverse', [AdminPigmiOperationsController::class, 'reverseDepositSubmission'])->name('deposit-submissions.reverse')->whereNumber('submission');
        Route::post('deposit-submissions/{submission}/send-email', [AdminPigmiOperationsController::class, 'sendDepositSubmissionEmail'])->name('deposit-submissions.send-email')->whereNumber('submission');

        Route::get('settlements', [AdminPigmiOperationsController::class, 'settlements'])->name('settlements');
        Route::post('settlements', [AdminPigmiOperationsController::class, 'storeSettlement'])->name('settlements.store');
        Route::get('audit-logs', [AdminPigmiOperationsController::class, 'auditLogs'])->name('audit-logs');
    });
});

/*
|--------------------------------------------------------------------------
| Super Admin — Guest Routes (login/logout)
|--------------------------------------------------------------------------
*/
Route::prefix('superadmin')->name('superadmin.')->group(function () {

    // Auth (guest only)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [SuperAdminAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [SuperAdminAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');

        Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
    });

    Route::post('/logout', [SuperAdminAuthController::class, 'logout'])->name('logout');

    /*
    |--------------------------------------------------------------------------
    | Super Admin — Protected Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware('superadmin')->group(function () {

        // Dashboard
        Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('dashboard');

        // Branch & Details — Branches
        Route::resource('branches', BranchController::class)->except(['show']);
        Route::post('branches/{branch}/toggle-status', [BranchController::class, 'toggleStatus'])
            ->name('branches.toggle-status');

        // Branch & Details — Branch Admins
        Route::resource('branch-admins', BranchAdminController::class)->parameters([
            'branch-admins' => 'branchAdmin',
        ])->except(['show']);

        // Branch & Details — Staff Positions
        Route::resource('staff-positions', StaffPositionController::class)->parameters([
            'staff-positions' => 'staffPosition',
        ])->except(['show']);
        Route::post('staff-positions/{staffPosition}/toggle-status', [StaffPositionController::class, 'toggleStatus'])
            ->name('staff-positions.toggle-status');

        // Branch & Details — Agent Ranks
        Route::resource('agent-ranks', AgentRankController::class)->parameters([
            'agent-ranks' => 'agentRank',
        ])->except(['show']);
        Route::post('agent-ranks/{agentRank}/toggle-status', [AgentRankController::class, 'toggleStatus'])
            ->name('agent-ranks.toggle-status');

        // Permission Management & Staff Allocation (Super Admin only)
        Route::post('permissions/seed', [PermissionController::class, 'seed'])
            ->name('permissions.seed');
        Route::post('permissions/allocate-staff', [PermissionController::class, 'allocateStaff'])
            ->name('permissions.allocate-staff');
        Route::post('permissions/allocate-role', [PermissionController::class, 'allocateRole'])
            ->name('permissions.allocate-role');
        Route::resource('permissions', PermissionController::class)->except(['create', 'show', 'edit']);

        // Dynamic Promotion Rules (Super Admin only)
        Route::post('promotion-rules/global-targets', [PromotionRuleController::class, 'updateGlobalTargets'])
            ->name('promotion-rules.global-targets');
        Route::resource('promotion-rules', PromotionRuleController::class)->parameters([
            'promotion-rules' => 'promotionRule',
        ]);
        Route::post('promotion-rules/{promotionRule}/toggle-status', [PromotionRuleController::class, 'toggleStatus'])
            ->name('promotion-rules.toggle-status');

        // Advanced Promotion Target Calculation & Management (Super Admin only)
        Route::get('/targets', fn () => redirect()->route('superadmin.promotion-rules.index'))->name('targets');
        Route::prefix('promotion-management')->name('promotion-management.')->group(function () {
            Route::get('/', [PromotionManagementController::class, 'index'])->name('index');
            Route::post('/recalculate-all', [PromotionManagementController::class, 'recalculateAll'])->name('recalculate-all');
            Route::get('/weightages', [PromotionManagementController::class, 'weightages'])->name('weightages');
            Route::post('/weightages', [PromotionManagementController::class, 'storeWeightage'])->name('weightages.store');
            Route::get('/targets', [PromotionManagementController::class, 'targets'])->name('targets');
            Route::post('/targets', [PromotionManagementController::class, 'storeRankTarget'])->name('targets.store');
            Route::post('/policy', [PromotionManagementController::class, 'updatePolicy'])->name('policy.update');
            Route::get('/agents/{agent}', [PromotionManagementController::class, 'agentBreakdown'])->name('agents.show')->whereNumber('agent');
            Route::post('/agents/{agent}/recalculate', [PromotionManagementController::class, 'recalculateAgent'])->name('agents.recalculate')->whereNumber('agent');
            Route::post('/agents/{agent}/adjustments', [PromotionManagementController::class, 'storeAdjustment'])->name('adjustments.store')->whereNumber('agent');
            Route::post('/adjustments/{adjustment}/reverse', [PromotionManagementController::class, 'reverseAdjustment'])->name('adjustments.reverse')->whereNumber('adjustment');
            Route::get('/reversals', [PromotionManagementController::class, 'reversals'])->name('reversals');
            Route::post('/reversals/{contribution}/resolve', [PromotionManagementController::class, 'resolveReversal'])->name('reversals.resolve')->whereNumber('contribution');
            Route::get('/history', [PromotionManagementController::class, 'history'])->name('history');
            Route::get('/export/csv', [PromotionManagementController::class, 'exportCsv'])->name('export.csv');
            Route::get('/export/pdf', [PromotionManagementController::class, 'exportPdf'])->name('export.pdf');
        });

        // Dynamic Deposit Commission Schemes Management (Super Admin only)
        Route::get('fd-commissions/scheme-details/{fdCommissionScheme}', [DepositCommissionSchemeController::class, 'getSchemeDetails'])
            ->name('fd-commissions.scheme-details');
        Route::resource('fd-commissions', DepositCommissionSchemeController::class)->parameters([
            'fd-commissions' => 'fdCommissionScheme',
        ]);
        Route::post('fd-commissions/{fdCommissionScheme}/toggle-status', [DepositCommissionSchemeController::class, 'toggleStatus'])
            ->name('fd-commissions.toggle-status');

        // Dynamic Multi-Year Deposit Interest Rates (Super Admin only)
        Route::post('interest-rates/sync', [DepositInterestRateController::class, 'syncAll'])
            ->name('interest-rates.sync');
        Route::get('interest-rates/scheme/{depositScheme}', [DepositInterestRateController::class, 'getRatesForScheme'])
            ->name('interest-rates.by-scheme');
        Route::match(['post', 'patch'], 'interest-rates/{interestRate}/toggle-status', [DepositInterestRateController::class, 'toggleStatus'])
            ->name('interest-rates.toggle-status');
        Route::resource('interest-rates', DepositInterestRateController::class)->except(['show']);

        // Versioned Effective-Date Financial Policies (FD/RD/DD Pre-Closure & RD Penalties — Super Admin only)
        Route::prefix('financial-policies')->name('financial-policies.')->group(function () {
            Route::get('/', [FinancialPolicyController::class, 'index'])->name('index');
            Route::post('/preclosure', [FinancialPolicyController::class, 'storePreclosurePolicy'])->name('preclosure.store');
            Route::post('/preclosure/{policy}/toggle', [FinancialPolicyController::class, 'togglePreclosurePolicy'])
                ->name('preclosure.toggle')
                ->whereNumber('policy');
            Route::post('/penalty', [FinancialPolicyController::class, 'storePenaltyPolicy'])->name('penalty.store');
            Route::post('/penalty/{policy}/toggle', [FinancialPolicyController::class, 'togglePenaltyPolicy'])
                ->name('penalty.toggle')
                ->whereNumber('policy');
        });

        // Agent Passwords Directory (Super Admin only)
        Route::prefix('agent-passwords')->name('agent-passwords.')->group(function () {
            Route::get('/', [AgentPasswordController::class, 'index'])->name('index');
            Route::post('/reveal-all', [AgentPasswordController::class, 'revealAll'])->name('reveal-all');
            Route::post('/{agent}/reveal', [AgentPasswordController::class, 'reveal'])->name('reveal')->whereNumber('agent');
            Route::post('/{agent}/reset', [AgentPasswordController::class, 'reset'])->name('reset')->whereNumber('agent');
        });

        // Agent Profile Change Requests (Super Admin only)
        Route::get('agent-requests', [AgentProfileRequestController::class, 'index'])
            ->name('agent-requests.index');
        Route::get('agent-requests/{agentProfileChangeRequest}', [AgentProfileRequestController::class, 'show'])
            ->name('agent-requests.show');
        Route::post('agent-requests/{agentProfileChangeRequest}/approve', [AgentProfileRequestController::class, 'approve'])
            ->name('agent-requests.approve');
        Route::post('agent-requests/{agentProfileChangeRequest}/reject', [AgentProfileRequestController::class, 'reject'])
            ->name('agent-requests.reject');

        // Agent Help & Support Tickets (Super Admin only)
        Route::prefix('support')->name('support.')->group(function () {
            Route::get('/', [SuperAdminSupportTicketController::class, 'index'])->name('index');
            Route::get('/{supportTicket}', [SuperAdminSupportTicketController::class, 'show'])->name('show')->whereNumber('supportTicket');
            Route::post('/{supportTicket}/reply', [SuperAdminSupportTicketController::class, 'reply'])->name('reply')->whereNumber('supportTicket');
            Route::patch('/{supportTicket}/status', [SuperAdminSupportTicketController::class, 'updateStatus'])->name('status')->whereNumber('supportTicket');
        });

        // Dedicated Super Admin Mail Inbox (contact@paamcos.in)
        Route::prefix('mail')->name('mail.')->group(function () {
            Route::get('/', [MailInboxController::class, 'index'])->name('index');
            Route::get('/contacts', [MailInboxController::class, 'contacts'])->name('contacts');
            Route::post('/send', [MailInboxController::class, 'send'])->name('send');
            Route::post('/draft', [MailInboxController::class, 'saveDraft'])->name('draft');
            Route::post('/bulk-action', [MailInboxController::class, 'bulkAction'])->name('bulk-action');
            Route::get('/{folder}/{uid}', [MailInboxController::class, 'show'])->name('show')->whereNumber('uid');
            Route::get('/{folder}/{uid}/attachments/{index}', [MailInboxController::class, 'downloadAttachment'])->name('attachment')->whereNumber(['uid', 'index']);
            Route::post('/{folder}/{uid}/star', [MailInboxController::class, 'toggleStar'])->name('star')->whereNumber('uid');
        });

        // Automated Mail Delivery, Period Reminders & Super Admin Manual Dispatch
        Route::prefix('mail-delivery')->name('mail-delivery.')->group(function () {
            Route::get('/', [MailDeliveryController::class, 'index'])->name('index');
            Route::put('/settings', [MailDeliveryController::class, 'updateSettings'])->name('settings.update');
            Route::post('/run-scheduled', [MailDeliveryController::class, 'runScheduled'])->name('run-scheduled');
            Route::post('/send-bulk', [MailDeliveryController::class, 'sendBulk'])->name('send-bulk');
            Route::post('/send-test', [MailDeliveryController::class, 'sendTest'])->name('send-test');
            Route::post('/logs/{mailDeliveryLog}/retry', [MailDeliveryController::class, 'retryLog'])->name('logs.retry')->whereNumber('mailDeliveryLog');
            Route::post('/deposits/{deposit}/send', [MailDeliveryController::class, 'sendDepositEmail'])->name('deposits.send')->whereNumber('deposit');
            Route::post('/commissions/{commission}/send', [MailDeliveryController::class, 'sendCommissionEmail'])->name('commissions.send')->whereNumber('commission');
            Route::post('/deposit-submissions/{submission}/send', [MailDeliveryController::class, 'sendDepositSubmissionEmail'])->name('deposit-submissions.send')->whereNumber('submission');
        });

        // Mobile App Distribution, APK Releases & Google Play Status (Super Admin only)
        Route::prefix('app-release')->name('app-release.')->group(function () {
            Route::get('/', [AppReleaseController::class, 'index'])->name('index');
            Route::post('/upload-apk', [AppReleaseController::class, 'uploadApk'])->name('upload-apk');
            Route::post('/chunks/init', [AppReleaseController::class, 'initChunkUpload'])->name('chunks.init');
            Route::post('/chunks/upload', [AppReleaseController::class, 'uploadChunk'])->name('chunks.upload');
            Route::post('/chunks/complete', [AppReleaseController::class, 'completeChunkUpload'])->name('chunks.complete');
            Route::delete('/chunks/{uploadId}', [AppReleaseController::class, 'cancelChunkUpload'])
                ->name('chunks.cancel')
                ->whereUuid('uploadId');
            Route::put('/settings', [AppReleaseController::class, 'updateSettings'])->name('settings.update');
            Route::delete('/apk', [AppReleaseController::class, 'destroyApk'])->name('apk.destroy');
        });

        // Private Storage Link Utility (Super Admin only)
        Route::get('/storage-link', StorageLinkController::class)
            ->name('storage-link');
        Route::post('/storage-link', StorageLinkController::class)
            ->name('storage-link.apply');

        // Private Commission Maintenance & Cache Utility (Super Admin only — no SSH/CMD required)
        Route::get('/commission-maintenance', [CommissionMaintenanceController::class, 'index'])
            ->name('commission-maintenance');
        Route::post('/commission-maintenance', [CommissionMaintenanceController::class, 'execute'])
            ->name('commission-maintenance.execute');
    });

    // Settings — Profile (accessible to Super Admin, Branch Admins, and Agents)
    Route::middleware('admin')->group(function () {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/request-change', [ProfileController::class, 'requestProfileChange'])->name('profile.request-change');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    });
});

/*
|--------------------------------------------------------------------------
| Branch Admin — Dedicated Dashboard
|--------------------------------------------------------------------------
*/
Route::prefix('branch-admin')->name('branch-admin.')->middleware('branch-admin')->group(function () {
    Route::get('/dashboard', [BranchAdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/notifications', [BranchAdminNotificationController::class, 'index'])->name('notifications');
    Route::get('/targets', fn () => redirect()->route('admin.targets.index'))->name('targets');
});

/*
|--------------------------------------------------------------------------
| Agent — Dedicated Operational Routes
|--------------------------------------------------------------------------
*/
Route::prefix('agent')->name('agent.')->middleware('agent')->group(function () {
    Route::get('/dashboard', [AgentDashboardController::class, 'index'])->name('dashboard');
    Route::get('/targets', [AgentTargetController::class, 'index'])->name('targets.index');
    Route::get('/performance', [AgentPerformanceController::class, 'index'])->name('performance');
    Route::get('/progress', [AgentPerformanceController::class, 'index'])->name('progress');
    Route::post('/promotion-request', [AgentPerformanceController::class, 'requestPromotion'])->name('promotion-request.store');
    Route::get('/promotion-history', [AgentPerformanceController::class, 'history'])->name('promotion-history');
    Route::get('/notifications', [AgentNotificationController::class, 'index'])->name('notifications');
    Route::get('/notifications/feed', [AgentNotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/mark-all-read', [AgentNotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::post('/notifications/{id}/mark-read', [AgentNotificationController::class, 'markAsRead'])->name('notifications.mark-read');

    // Help & Support Module
    Route::prefix('support')->name('support.')->group(function () {
        Route::get('/', [AgentSupportTicketController::class, 'index'])->name('index');
        Route::post('/', [AgentSupportTicketController::class, 'store'])->name('store');
        Route::get('/{supportTicket}', [AgentSupportTicketController::class, 'show'])->name('show')->whereNumber('supportTicket');
        Route::post('/{supportTicket}/reply', [AgentSupportTicketController::class, 'reply'])->name('reply')->whereNumber('supportTicket');
    });
    Route::patch('leads/{lead}/quick-status', [AgentLeadController::class, 'updateQuickStatus'])->name('leads.quick-status');
    Route::patch('leads/{lead}/status', [AgentLeadController::class, 'updateQuickStatus'])->name('leads.update-status');
    Route::resource('leads', AgentLeadController::class);

    // Downline Agents Module
    Route::get('agents/next-id', [DownlineAgentController::class, 'nextId'])
        ->name('agents.next-id');
    Route::resource('agents', DownlineAgentController::class)->only(['index', 'create', 'store', 'show']);

    // Shareholding & Certificates Module
    Route::prefix('shares')->name('shares.')->group(function () {
        Route::get('/', [AgentShareController::class, 'index'])->name('index');
        Route::post('/', [AgentShareController::class, 'store'])->name('store');
        Route::get('card', [AgentShareController::class, 'card'])->name('card');
        Route::get('transactions/{shareTransaction}/receipt', [AgentShareController::class, 'receipt'])->name('receipt')->whereNumber('shareTransaction');
        Route::get('transactions/{shareTransaction}/certificate', [AgentShareController::class, 'certificate'])->name('certificate')->whereNumber('shareTransaction');
    });

    // Pigmi Collection Module (available to Pigmi-only collection agents and assigned normal agents)
    Route::prefix('pigmi')->name('pigmi.')->group(function () {
        Route::get('/', [AgentPigmiController::class, 'dashboard'])->name('dashboard');
        Route::get('/collect', [AgentPigmiController::class, 'collect'])->name('collect');

        Route::get('/customers', [AgentPigmiController::class, 'customers'])->name('customers.index');
        Route::get('/customers/create', [AgentPigmiController::class, 'createCustomer'])->name('customers.create');
        Route::post('/customers', [AgentPigmiController::class, 'storeCustomer'])->name('customers.store');
        Route::get('/customers/{pigmiCustomerAccount}', [AgentPigmiController::class, 'showCustomer'])
            ->name('customers.show')
            ->whereNumber('pigmiCustomerAccount');
        Route::get('/customers/{pigmiCustomerAccount}/edit', [AgentPigmiController::class, 'editCustomer'])
            ->name('customers.edit')
            ->whereNumber('pigmiCustomerAccount');
        Route::put('/customers/{pigmiCustomerAccount}', [AgentPigmiController::class, 'updateCustomer'])
            ->name('customers.update')
            ->whereNumber('pigmiCustomerAccount');

        Route::get('/bank-qr/preview', [AgentPigmiController::class, 'previewDynamicQr'])->name('bank-qr.preview');

        Route::get('/history', [AgentPigmiController::class, 'history'])->name('history');
        Route::post('/collections', [AgentPigmiController::class, 'storeCollection'])->name('collections.store');
        Route::get('/collections/{pigmiCollection}', [AgentPigmiController::class, 'showCollection'])
            ->name('collections.show')
            ->whereNumber('pigmiCollection');
        Route::get('/collections/{pigmiCollection}/evidence', [AgentPigmiController::class, 'collectionEvidence'])
            ->name('collections.evidence')
            ->whereNumber('pigmiCollection');
        Route::post('/collections/{pigmiCollection}/send-email', [AgentPigmiController::class, 'sendReceiptEmail'])
            ->name('collections.send-email')
            ->whereNumber('pigmiCollection');
        Route::get('/collections/{pigmiCollection}/receipt', [AgentPigmiController::class, 'receipt'])
            ->name('collections.receipt')
            ->whereNumber('pigmiCollection');
        Route::get('/collections/{pigmiCollection}/receipt/pdf', [AgentPigmiController::class, 'receiptPdf'])
            ->name('collections.receipt.pdf')
            ->whereNumber('pigmiCollection');

        // Unified Deposit Scheme Collections (feature parity with mobile app)
        Route::get('/deposits', [AgentPigmiDepositController::class, 'index'])->name('deposits.index');
        Route::get('/deposits/collect', [AgentPigmiDepositController::class, 'collect'])->name('deposits.collect');
        Route::get('/deposits/{deposit}/collect', [AgentPigmiDepositController::class, 'collectDeposit'])
            ->name('deposits.collect-account')
            ->whereNumber('deposit');
        Route::post('/deposits/{deposit}/collect', [AgentPigmiDepositController::class, 'store'])
            ->name('deposits.store')
            ->whereNumber('deposit');
        Route::get('/deposit-collections', [AgentPigmiDepositController::class, 'history'])->name('deposit-collections.index');
        Route::get('/deposit-collections/{submission}', [AgentPigmiDepositController::class, 'show'])
            ->name('deposit-collections.show')
            ->whereNumber('submission');
        Route::get('/deposit-collections/{submission}/evidence', [AgentPigmiDepositController::class, 'evidence'])
            ->name('deposit-collections.evidence')
            ->whereNumber('submission');
        Route::get('/deposit-collections/{submission}/receipt', [AgentPigmiDepositController::class, 'receipt'])
            ->name('deposit-collections.receipt')
            ->whereNumber('submission');
        Route::get('/deposit-collections/{submission}/receipt/pdf', [AgentPigmiDepositController::class, 'receiptPdf'])
            ->name('deposit-collections.receipt.pdf')
            ->whereNumber('submission');
        Route::post('/deposit-collections/{submission}/send-email', [AgentPigmiDepositController::class, 'sendReceiptEmail'])
            ->name('deposit-collections.send-email')
            ->whereNumber('submission');
    });
});

/*
|--------------------------------------------------------------------------
| Staff — Dedicated Operational Routes
|--------------------------------------------------------------------------
*/
Route::prefix('staff')->name('staff.')->middleware('admin')->group(function () {
    Route::get('/dashboard', [StaffDashboardController::class, 'index'])->name('dashboard');
});
