<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Links\ApiKeyController;
use App\Http\Controllers\Links\BulkImportController;
use App\Http\Controllers\Links\LinkDomainController;
use App\Http\Controllers\Links\ShortLinkController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\DomainReviewController;
use App\Http\Controllers\Operator\LinkReviewController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\AbuseReportController;
use App\Http\Controllers\Public\RedirectController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'public.home')->name('home');

// Short links: evaluated on every request and never cached.
Route::middleware('nostore')->group(function () {
    Route::get('/r/{alias}', [RedirectController::class, 'show'])->name('links.redirect');
    Route::post('/r/{alias}/unlock', [RedirectController::class, 'unlock'])->name('links.unlock');
});

// Abuse reports: public, throttled, no redirect required.
Route::get('/report', [AbuseReportController::class, 'create'])->name('reports.create');
Route::post('/report', [AbuseReportController::class, 'store'])->middleware('throttle:link-reports')->name('reports.store');
Route::post('/reports/{alias}', [AbuseReportController::class, 'store'])->middleware('throttle:link-reports')->name('reports.store.alias');
Route::get('/report/thanks', [AbuseReportController::class, 'thanks'])->name('reports.thanks');

// Installer: closed until a setup secret exists, closed for good after setup.
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('/unlock', [InstallController::class, 'unlock'])->middleware('throttle:installer')->name('unlock');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:installer')->name('store');
});

// Guests
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-mail')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'exchange'])->name('password.reset');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-mail')->name('password.update');
});

// Invitations: the emailed token is exchanged for the session, then accepted by POST.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitations')->name('invitations.show');
Route::get('/invitation', [InvitationController::class, 'accept'])->name('invitations.accept.show');
Route::post('/invitation', [InvitationController::class, 'store'])->middleware(['auth', 'verified', 'throttle:invitations'])->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'show'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:auth-mail'])->name('verification.confirm');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth-mail')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:auth-mail')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    Route::middleware('operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/', [OperatorController::class, 'show'])->name('show');
        Route::put('/', [OperatorController::class, 'update'])->name('update');
        Route::post('/test-mail', [OperatorController::class, 'testMail'])->middleware('throttle:auth-mail')->name('test-mail');

        Route::get('/links', [LinkReviewController::class, 'index'])->name('links.index');
        Route::post('/links/{link}/suspend', [LinkReviewController::class, 'suspend'])->whereNumber('link')->name('links.suspend');
        Route::post('/links/{link}/restore', [LinkReviewController::class, 'restore'])->whereNumber('link')->name('links.restore');
        Route::post('/reports/{report}/dismiss', [LinkReviewController::class, 'dismiss'])->whereNumber('report')->name('reports.dismiss');

        Route::get('/domains', [DomainReviewController::class, 'index'])->name('domains.index');
        Route::post('/domains/{domain}/suspend', [DomainReviewController::class, 'suspend'])->whereNumber('domain')->name('domains.suspend');
        Route::post('/domains/{domain}/restore', [DomainReviewController::class, 'restore'])->whereNumber('domain')->name('domains.restore');
    });

    // Workspace routes resolve {ws} through the user's active membership.
    Route::prefix('w/{ws}')->middleware('workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::get('/members', MembersController::class)->name('workspaces.members');
        Route::get('/settings', WorkspaceSettingsController::class)->name('workspaces.settings');
        Route::post('/transfer', TransferOwnershipController::class)->middleware('recent.password')->name('workspaces.transfer');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->middleware('recent.password')->name('workspaces.destroy');

        Route::get('/files', [AttachmentController::class, 'index'])->name('files.index');
        Route::post('/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('/files/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('files.download');
        Route::delete('/files/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('files.destroy');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::get('/links', [ShortLinkController::class, 'index'])->name('links.index');
        Route::get('/links/create', [ShortLinkController::class, 'create'])->name('links.create');
        Route::get('/links/import', [BulkImportController::class, 'create'])->name('links.import');
        Route::post('/links/import', [BulkImportController::class, 'store'])->middleware('throttle:link-imports')->name('links.import.store');
        Route::get('/links/import/template.csv', [BulkImportController::class, 'template'])->name('links.import.template');
        Route::get('/links/import/{import}', [BulkImportController::class, 'show'])->whereNumber('import')->name('links.import.show');
        Route::get('/links/import/{import}/result.csv', [BulkImportController::class, 'download'])->whereNumber('import')->name('links.import.download');
        Route::post('/links', [ShortLinkController::class, 'store'])->name('links.store');
        Route::get('/links/{link}', [ShortLinkController::class, 'show'])->whereNumber('link')->name('links.show');
        Route::get('/links/{link}/edit', [ShortLinkController::class, 'edit'])->whereNumber('link')->name('links.edit');
        Route::patch('/links/{link}', [ShortLinkController::class, 'update'])->whereNumber('link')->name('links.update');
        Route::post('/links/{link}/status', [ShortLinkController::class, 'status'])->whereNumber('link')->name('links.status');
        Route::delete('/links/{link}', [ShortLinkController::class, 'destroy'])->whereNumber('link')->name('links.destroy');
        Route::get('/links/{link}/qr', [ShortLinkController::class, 'qr'])->whereNumber('link')->name('links.qr');
        Route::get('/links/{link}/export', [ShortLinkController::class, 'export'])->whereNumber('link')->name('links.export');

        Route::get('/domains', [LinkDomainController::class, 'index'])->name('domains.index');
        Route::post('/domains', [LinkDomainController::class, 'store'])->name('domains.store');
        Route::post('/domains/{domain}/verify', [LinkDomainController::class, 'verify'])->whereNumber('domain')->middleware('throttle:domain-checks')->name('domains.verify');
        Route::delete('/domains/{domain}', [LinkDomainController::class, 'destroy'])->whereNumber('domain')->name('domains.destroy');

        Route::get('/api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
        Route::post('/api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
        Route::delete('/api-keys/{key}', [ApiKeyController::class, 'destroy'])->whereNumber('key')->name('api-keys.destroy');

        Route::post('/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->whereNumber('delivery')->name('deliveries.retry');
    });
});
