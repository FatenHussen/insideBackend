<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\Api\V1\CampaignController;
use Modules\Notifications\Http\Controllers\Api\V1\InboxController;

/**
 * M14 Notifications, D1 (FR-NTF-01–06, FR-ADM-09).
 *
 * SMS is not routed here: it stays reserved for OTP (FR-NTF-06 AC-2).
 */
Route::prefix('mobile/notifications')->name('mobile.notifications.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('', [InboxController::class, 'customerIndex'])->name('index');
    /** The bell badge, without loading a page of the inbox. */
    Route::get('unread-count', [InboxController::class, 'customerUnreadCount'])->name('unread-count');
    Route::post('read-all', [InboxController::class, 'customerReadAll'])->name('read-all');
    Route::post('{notification}/read', [InboxController::class, 'customerRead'])->whereUuid('notification')->name('read');
    Route::get('preferences', [InboxController::class, 'preferences'])->name('preferences.show');
    Route::put('preferences', [InboxController::class, 'updatePreferences'])->name('preferences.update');
    Route::post('devices', [InboxController::class, 'registerDevice'])->name('devices.store');
    Route::delete('devices', [InboxController::class, 'unregisterDevice'])->name('devices.destroy');
});

Route::prefix('admin/notifications')->name('admin.notifications.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [InboxController::class, 'staffIndex'])->name('index');
    Route::get('counters', [InboxController::class, 'staffCounters'])->name('counters');
    Route::post('read-all', [InboxController::class, 'staffReadAll'])->name('read-all');
    Route::post('{notification}/read', [InboxController::class, 'staffRead'])->whereUuid('notification')->name('read');
});

Route::prefix('admin/campaigns')->name('admin.campaigns.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [CampaignController::class, 'index'])->middleware('permission:campaigns.view,staff')->name('index');
    Route::post('', [CampaignController::class, 'store'])->middleware('permission:campaigns.manage,staff')->name('store');
    Route::post('preview', [CampaignController::class, 'preview'])->middleware('permission:campaigns.manage,staff')->name('preview');
    Route::get('{campaign}', [CampaignController::class, 'show'])->whereUuid('campaign')->middleware('permission:campaigns.view,staff')->name('show');
    Route::patch('{campaign}', [CampaignController::class, 'update'])->whereUuid('campaign')->middleware('permission:campaigns.manage,staff')->name('update');
    Route::post('{campaign}/send', [CampaignController::class, 'send'])->whereUuid('campaign')->middleware('permission:campaigns.send,staff')->name('send');
    Route::delete('{campaign}', [CampaignController::class, 'destroy'])->whereUuid('campaign')->middleware('permission:campaigns.manage,staff')->name('destroy');
    Route::post('{campaign}/cancel', [CampaignController::class, 'cancel'])->whereUuid('campaign')->middleware('permission:campaigns.manage,staff')->name('cancel');
});
