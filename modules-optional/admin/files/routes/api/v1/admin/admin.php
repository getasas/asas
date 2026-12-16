<?php

declare(strict_types=1);

/**
 * Admin API routes of the admin layer: auth, profile, users, roles and permissions, supervisors, dashboard.
 * Loaded under /api/v1/admin. Permissions are resolved from route names by rbac.auto.
 *
 * @see RbacAutoCheck
 */

use App\Http\Controllers\Api\V1\Admin\AuthController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\ProfileController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SupervisorController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\UserTypeAccountController;
use App\Http\Middleware\RbacAutoCheck;
use App\Support\Auth\SignInPolicy;
use App\Support\Auth\UserTypes;
use Illuminate\Support\Facades\Route;

# ── Auth (public) ─────────────────────────────────────────────────────────────

Route::controller(AuthController::class)->prefix('auth')->name('admin.auth.')->group(function () {
    # identity.admin-login: the password route exists unless the panel signs in by code only; the code routes exist
    # with `code` and `both`.
    if (SignInPolicy::adminPasswordLogin()) {
        Route::post('login', 'login')->name('login');
    }

    if (SignInPolicy::adminCodeLogin()) {
        Route::post('login-code', 'requestLoginCode')->name('login-code');
        Route::post('login-code/verify', 'verifyLoginCode')->name('login-code.verify');
    }
});

# ── Auth (protected) ──────────────────────────────────────────────────────────

Route::controller(AuthController::class)->prefix('auth')->name('admin.auth.')->middleware(['auth:api', 'active', 'rbac.auto'])->group(function () {
    Route::post('logout', 'logout')->name('logout');
});

# ── Protected Admin Routes ────────────────────────────────────────────────────

Route::middleware(['auth:api', 'active', 'rbac.auto'])->group(function () {

    # ── Profile ───────────────────────────────────────────────────────────────

    Route::controller(ProfileController::class)->prefix('profile')->name('admin.profile.')->group(function () {
        Route::get('/', 'show')->name('view');
        Route::put('/', 'update')->name('update');
        Route::post('/change-password', 'changePassword')->name('change-password');
    });

    # ── Users ─────────────────────────────────────────────────────────────────

    Route::controller(UserController::class)->prefix('users')->name('admin.users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('view');
        Route::post('/{id}/toggle-active', 'toggleActive')->name('toggle');
    });

    # ── Roles & Permissions ───────────────────────────────────────────────────

    Route::apiResource('roles', RoleController::class)->names('admin.roles');
    Route::get('permissions', [RoleController::class, 'permissions'])->name('admin.permissions.index');

    # ── Supervisors ───────────────────────────────────────────────────────────

    Route::apiResource('supervisors', SupervisorController::class)->names('admin.supervisors');

    # ── Accounts of the extra user types (identity.user-types) ────────────────

    foreach (array_keys(UserTypes::all()) as $type) {
        Route::apiResource("{$type}-accounts", UserTypeAccountController::class)
            ->parameters(["{$type}-accounts" => 'account'])
            ->names("admin.{$type}-accounts");
    }

    # ── Home (Dashboard) ──────────────────────────────────────────────────────

    Route::get('dashboard', [DashboardController::class, 'index'])->name('admin.dashboard.index');
});
