<?php

use App\Http\Controllers\AddonController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BedMovementController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PricingTierController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

// Admin-only system: no public pages and no registration.
Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    // "Keep me logged in" devices: log in with the 6-digit PIN, or forget this device.
    Route::post('/login/pin', [\App\Http\Controllers\Auth\PinController::class, 'unlock'])->middleware('throttle:pin')->name('pin.unlock');
    Route::post('/login/pin/forget', [\App\Http\Controllers\Auth\PinController::class, 'forget'])->name('pin.forget');
});

// Invite links (no email is sent: an admin copies the link and shares it). Open to people not signed in yet.
Route::middleware('throttle:invite')->group(function () {
    Route::get('/invite/{token}', [\App\Http\Controllers\Auth\InviteController::class, 'show'])->name('invite.show');
    Route::post('/invite/{token}', [\App\Http\Controllers\Auth\InviteController::class, 'store'])->name('invite.store');
});

Route::middleware(['auth', 'throttle:app', \App\Http\Middleware\RequirePinSetup::class, \App\Http\Middleware\AutoLock::class])->group(function () {
    // ---- Every role (admin, staff, warehouse) ----
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Set a PIN right after a "Keep me logged in" login; remove remembered devices from the profile.
    Route::get('/pin/setup', [\App\Http\Controllers\Auth\PinController::class, 'setup'])->name('pin.setup');
    Route::post('/pin/setup', [\App\Http\Controllers\Auth\PinController::class, 'store'])->middleware('throttle:password')->name('pin.store');
    Route::post('/pin/skip', [\App\Http\Controllers\Auth\PinController::class, 'skip'])->name('pin.skip');
    // Auto-lock after the idle minutes set on the Settings page.
    Route::post('/lock', [\App\Http\Controllers\Auth\LockController::class, 'lock'])->name('lock.lock');
    Route::get('/lock', [\App\Http\Controllers\Auth\LockController::class, 'show'])->name('lock.show');
    Route::post('/lock/unlock', [\App\Http\Controllers\Auth\LockController::class, 'unlock'])->middleware('throttle:pin')->name('lock.unlock');
    Route::post('/activity', [\App\Http\Controllers\Auth\LockController::class, 'activity'])->name('lock.activity');
    Route::delete('/profile/devices/{device}', [\App\Http\Controllers\Auth\PinController::class, 'destroy'])->name('pin.devices.destroy');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/availability', [AvailabilityController::class, 'index'])->name('availability.index');
    Route::get('/whats-new', \App\Http\Controllers\ChangelogController::class)->name('changelog');
    Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/open/{key}', [NotificationController::class, 'open'])->where('key', '[a-z_]+:[0-9:\-]+')->name('notifications.open');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:password')->name('profile.password');
    Route::get('/users/{user}/avatar', [ProfileController::class, 'avatar'])->name('users.avatar');

    // ---- Admin only: users and system settings ----
    Route::middleware('can:admin')->group(function () {
        Route::resource('users', \App\Http\Controllers\UserController::class)->except(['show', 'destroy']);
        Route::get('/invitations/create', [\App\Http\Controllers\UserInvitationController::class, 'create'])->name('invitations.create');
        Route::post('/invitations', [\App\Http\Controllers\UserInvitationController::class, 'store'])->name('invitations.store');
        Route::get('/invitations/{invitation}', [\App\Http\Controllers\UserInvitationController::class, 'show'])->name('invitations.show');
        Route::post('/invitations/{invitation}/renew', [\App\Http\Controllers\UserInvitationController::class, 'renew'])->name('invitations.renew');
        Route::delete('/invitations/{invitation}', [\App\Http\Controllers\UserInvitationController::class, 'destroy'])->name('invitations.destroy');
        Route::get('/login-logs', [\App\Http\Controllers\LoginLogController::class, 'index'])->middleware('throttle:exports')->name('login-logs.index');
        Route::get('/backups', [\App\Http\Controllers\BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [\App\Http\Controllers\BackupController::class, 'store'])->middleware('throttle:password')->name('backups.store');
        Route::get('/backups/google/connect', [\App\Http\Controllers\BackupController::class, 'googleConnect'])->name('backups.google.connect');
        Route::get('/backups/google/callback', [\App\Http\Controllers\BackupController::class, 'googleCallback'])->name('backups.google.callback');
        Route::post('/backups/google/disconnect', [\App\Http\Controllers\BackupController::class, 'googleDisconnect'])->name('backups.google.disconnect');
        Route::post('/backups/{name}/drive', [\App\Http\Controllers\BackupController::class, 'uploadToDrive'])->middleware('throttle:password')->where('name', 'ikf-backup-[0-9\-]+\.zip')->name('backups.drive');
        Route::get('/backups/{name}', [\App\Http\Controllers\BackupController::class, 'download'])->where('name', 'ikf-backup-[0-9\-]+\.zip')->name('backups.download');
        Route::delete('/backups/{name}', [\App\Http\Controllers\BackupController::class, 'destroy'])->where('name', 'ikf-backup-[0-9\-]+\.zip')->name('backups.destroy');
        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    // ---- Office work: admin and staff ----
    Route::middleware('can:office')->group(function () {
        Route::resource('products', ProductController::class);
        Route::post('products/{product}/stock', [ProductController::class, 'adjustStock'])->name('products.stock');

        Route::resource('pricing-tiers', PricingTierController::class);
        Route::resource('addons', AddonController::class)->except('show');
        Route::resource('warehouses', WarehouseController::class)->except('show');

        // Quotations: JSON helpers and "create" are registered before {quotation} so they don't clash with it.
        Route::get('quotations/availability', [QuotationController::class, 'availability'])->name('quotations.availability');
        Route::get('quotations/client-data/{client}', [QuotationController::class, 'clientData'])->name('quotations.client-data');
        Route::resource('quotations', QuotationController::class)->except(['index', 'show']);
        Route::post('quotations/{quotation}/status', [QuotationController::class, 'status'])->name('quotations.status');
        Route::put('quotations/{quotation}/documents', [QuotationController::class, 'updateDocuments'])->name('quotations.documents');
        Route::delete('quotations/{quotation}/attachments/{attachment}', [QuotationController::class, 'destroyAttachment'])->name('quotations.attachments.destroy');
        Route::put('quotations/{quotation}/due-date', [QuotationController::class, 'updateDueDate'])->name('quotations.due-date');

        Route::get('payments', [\App\Http\Controllers\PaymentController::class, 'index'])->name('payments.index');
        Route::post('payments', [\App\Http\Controllers\PaymentController::class, 'store'])->name('payments.store');
        Route::delete('payments/{payment}', [\App\Http\Controllers\PaymentController::class, 'destroy'])->name('payments.destroy');
        Route::get('payments/{payment}/proof', [\App\Http\Controllers\PaymentController::class, 'proof'])->name('payments.proof');

        Route::prefix('reports')->name('reports.')->middleware('throttle:exports')->controller(\App\Http\Controllers\ReportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('sales', 'sales')->name('sales');
            Route::get('collections', 'collections')->name('collections');
            Route::get('aging', 'aging')->name('aging');
            Route::get('utilization', 'utilization')->name('utilization');
            Route::get('clients', 'clients')->name('clients');
        });

        Route::resource('clients', ClientController::class);
        Route::put('clients/{client}/prices', [ClientController::class, 'updatePrices'])->name('clients.prices');
    });

    // ---- Every role: view bookings, and record dispatches / returns ----
    Route::resource('quotations', QuotationController::class)->only(['index', 'show']);
    Route::get('quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');
    Route::get('quotations/{quotation}/attachments/{attachment}', [QuotationController::class, 'attachment'])->name('quotations.attachments.show');
    Route::post('quotations/{quotation}/movements', [BedMovementController::class, 'store'])->name('quotations.movements.store');
    Route::delete('quotations/{quotation}/movements/{movement}', [BedMovementController::class, 'destroy'])->name('quotations.movements.destroy');
});
