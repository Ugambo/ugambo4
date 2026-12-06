<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DelegationController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DirectorateController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Support\Roles;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

// Organisation logo (uploaded under Admin → Settings, or the bundled placeholder). Not sensitive.
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Modules delivered in later phases: named now so the navigation is complete.
    $upcoming = [
        'inbox' => ['Inbox', 2], 'sent' => ['Sent', 2], 'drafts' => ['Drafts', 2],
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
