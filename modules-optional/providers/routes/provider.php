<?php

declare(strict_types=1);

/**
 * The provider's own side: /api/v1/provider/{provider}/... for the members of that provider.
 * Auth is the client group's (a provider member is a logged-in user); the role check is `provider.can:<ability>`,
 * never rbac.auto. The team routes exist only with PROVIDERS_MEMBERS=team.
 */

use Illuminate\Support\Facades\Route;
use Modules\Providers\Http\Controllers\Provider\EarningsController;
use Modules\Providers\Http\Controllers\Provider\MemberController;
use Modules\Providers\Http\Controllers\Provider\PayoutController;
use Modules\Providers\Http\Controllers\Provider\ProfileController;

Route::get('profile', [ProfileController::class, 'show'])->middleware('provider.can:profile.view')->name('provider.profile.show');
Route::put('profile', [ProfileController::class, 'update'])->middleware('provider.can:profile.edit')->name('provider.profile.update');
Route::post('application/resubmit', [ProfileController::class, 'resubmit'])->middleware('provider.can:application.resubmit')->name('provider.application.resubmit');
Route::post('close', [ProfileController::class, 'close'])->middleware('provider.can:provider.close')->name('provider.close');

Route::get('payout', [PayoutController::class, 'show'])->middleware('provider.can:payout.view')->name('provider.payout.show');
Route::put('payout', [PayoutController::class, 'update'])->middleware('provider.can:payout.edit')->name('provider.payout.update');

Route::get('earnings', [EarningsController::class, 'show'])->middleware('provider.can:earnings.view')->name('provider.earnings.show');

if (config('providers.members') === 'team') {
    Route::controller(MemberController::class)->group(function () {
        Route::get('members', 'index')->middleware('provider.can:members.view')->name('provider.members.index');
        Route::delete('members/{member}', 'destroy')->whereNumber('member')->middleware('provider.can:members.manage')->name('provider.members.destroy');
        Route::post('leave', 'leave')->middleware('provider.can:self.leave')->name('provider.members.leave');
        Route::get('invites', 'invites')->middleware('provider.can:members.manage')->name('provider.invites.index');
        Route::post('invites', 'invite')->middleware('provider.can:members.manage')->name('provider.invites.store');
        Route::delete('invites/{invite}', 'revoke')->whereNumber('invite')->middleware('provider.can:members.manage')->name('provider.invites.destroy');
    });
}
