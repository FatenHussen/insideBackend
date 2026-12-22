<?php

use Illuminate\Support\Facades\Route;
use Modules\AccessControl\Http\Controllers\Api\V1\DashboardController;
use Modules\AccessControl\Http\Controllers\Api\V1\PermissionController;
use Modules\AccessControl\Http\Controllers\Api\V1\RoleController;
use Modules\AccessControl\Http\Controllers\Api\V1\StaffController;

Route::get('dashboard/capabilities', [DashboardController::class, 'capabilities'])->name('dashboard.capabilities');
Route::get('dashboard/overview', [DashboardController::class, 'overview'])->name('dashboard.overview');

Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
Route::get('staff/{staff}', [StaffController::class, 'show'])->whereUuid('staff')->name('staff.show');
Route::patch('staff/{staff}', [StaffController::class, 'update'])->whereUuid('staff')->name('staff.update');
Route::post('staff/{staff}/suspend', [StaffController::class, 'suspend'])->whereUuid('staff')->name('staff.suspend');
Route::post('staff/{staff}/reactivate', [StaffController::class, 'reactivate'])->whereUuid('staff')->name('staff.reactivate');
Route::put('staff/{staff}/roles', [StaffController::class, 'assignRoles'])->whereUuid('staff')->name('staff.roles.assign');
Route::post('staff/{staff}/sessions/revoke', [StaffController::class, 'revokeSessions'])->whereUuid('staff')->name('staff.sessions.revoke');
Route::post('staff/{staff}/mfa/reset', [StaffController::class, 'resetMfa'])->whereUuid('staff')->name('staff.mfa.reset');
Route::post('staff/{staff}/invitation/resend', [StaffController::class, 'resendInvitation'])->whereUuid('staff')->name('staff.invitation.resend');

Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
Route::get('roles/{role}', [RoleController::class, 'show'])->whereUuid('role')->name('roles.show');
Route::patch('roles/{role}', [RoleController::class, 'update'])->whereUuid('role')->name('roles.update');
Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereUuid('role')->name('roles.destroy');
Route::put('roles/{role}/permissions', [RoleController::class, 'assignPermissions'])->whereUuid('role')->name('roles.permissions.assign');
Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
