<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DelegationController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DirectorateController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentPdfController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\VerifyController;
use App\Support\Roles;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

// Organisation logo (uploaded under Admin → Settings, or the bundled placeholder). Not sensitive.
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');

// Verification of signed PDFs (public or login-only, per Settings; checked in the controller)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/verify', [VerifyController::class, 'index'])->name('verify.index');
    Route::get('/verify/{code}', [VerifyController::class, 'show'])->where('code', '[A-Za-z0-9\-]{4,30}')->name('verify.show');
});
Route::post('/verify/{code}', [VerifyController::class, 'check'])->where('code', '[A-Za-z0-9\-]{4,30}')
    ->middleware('throttle:10,1')->name('verify.check');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/signature', [SignatureController::class, 'update'])->middleware('throttle:10,1')->name('profile.signature.update');
    Route::get('/profile/signature', [SignatureController::class, 'show'])->name('profile.signature.show');
    Route::put('/profile/pin', [SignatureController::class, 'updatePin'])->middleware('throttle:10,1')->name('profile.pin.update');

    // Modules delivered in later phases: named now so the navigation is complete.
    // e-Memo and other directorate activities (memo, letter, report, voucher, store requisition)
    Route::get('/inbox', [DocumentController::class, 'inbox'])->name('inbox.index');
    Route::get('/sent', [DocumentController::class, 'sent'])->name('sent.index');
    Route::get('/drafts', [DocumentController::class, 'drafts'])->name('drafts.index');
    Route::get('/copied', [DocumentController::class, 'copied'])->name('copied.index');
    Route::get('/directorate-register', [DocumentController::class, 'register'])->name('register.index');
    Route::get('/search', [DocumentController::class, 'search'])->name('search.index');
    Route::get('/documents/lookup', [DocumentController::class, 'lookup'])->middleware('throttle:60,1')->name('documents.lookup');
    Route::resource('documents', DocumentController::class)->except(['index']);
    Route::post('/documents/{document}/act', [DocumentController::class, 'act'])->name('documents.act');
    Route::post('/documents/{document}/recall', [DocumentController::class, 'recall'])->name('documents.recall');
    Route::post('/documents/{document}/comment', [DocumentController::class, 'comment'])->name('documents.comment');
    Route::post('/documents/{document}/copies', [DocumentController::class, 'addCopies'])->name('documents.copies');
    Route::get('/documents/{document}/pdf', [DocumentPdfController::class, 'show'])->middleware('throttle:30,1')->name('documents.pdf');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    $upcoming = [
        'incoming' => ['Incoming Letters', 4], 'dispatch' => ['Outgoing Dispatch', 4],
        'files' => ['File Registry', 5], 'circulars' => ['Circulars', 6],
        'hr-requests' => ['HR Requests', 6], 'reports' => ['Reports', 6],
    ];
    foreach ($upcoming as $uri => [$title, $phase]) {
        Route::get('/'.$uri, ComingSoonController::class)
            ->defaults('title', $title)->defaults('phase', $phase)
            ->name(str_replace('-', '_', $uri).'.index');
    }

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('permission:'.Roles::MANAGE_USERS)->group(function () {
            Route::get('users/import', [UserImportController::class, 'create'])->name('users.import');
            Route::post('users/import', [UserImportController::class, 'store'])->name('users.import.store');
            Route::get('users/import/template', [UserImportController::class, 'template'])->name('users.import.template');
            Route::patch('users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
            Route::resource('users', UserController::class)->except(['destroy']);
        });

        Route::middleware('permission:'.Roles::MANAGE_ORG)->group(function () {
            Route::resource('directorates', DirectorateController::class)->except(['show']);
            Route::resource('departments', DepartmentController::class)->except(['show']);
        });

        Route::middleware('permission:'.Roles::MANAGE_DELEGATIONS)->group(function () {
            Route::get('delegations', [DelegationController::class, 'index'])->name('delegations.index');
            Route::get('delegations/create', [DelegationController::class, 'create'])->name('delegations.create');
            Route::post('delegations', [DelegationController::class, 'store'])->name('delegations.store');
            Route::patch('delegations/{delegation}/revoke', [DelegationController::class, 'revoke'])->name('delegations.revoke');
        });

        Route::middleware('permission:'.Roles::MANAGE_SETTINGS)->group(function () {
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::get('settings/stamp', [SettingsController::class, 'stamp'])->name('settings.stamp');
        });

        // Admins with audit rights and the Executive Chairman
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    });
});

require __DIR__.'/auth.php';
