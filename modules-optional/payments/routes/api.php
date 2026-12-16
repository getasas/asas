<?php

declare(strict_types=1);

/**
 * Payments module routes. Registered from the provider with the same prefix and middleware
 * as routes/api/v1/*, so PermissionSync sees `admin.payments.index` under rbac.auto.
 * Logged-in groups come from the layers that own them (RouteGroups); a group nobody defines is not loaded.
 * The webhook route has no auth on purpose: every request is verified by the driver's signature check.
 */

use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\Controllers\Admin\DisputeController;
use Modules\Payments\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use Modules\Payments\Http\Controllers\Client\CardController;
use Modules\Payments\Http\Controllers\Client\PaymentController;
use Modules\Payments\Http\Controllers\Webhook\PaymentWebhookController;

Route::prefix('api/v1')->middleware(['api', 'set_locale', 'cors'])->group(function () {

    Route::post('webhooks/payments/{driver}', PaymentWebhookController::class)
        ->middleware('throttle:120,1')
        ->name('webhooks.payments');

    $client = RouteGroups::middleware('client');

    if ($client !== null) {
        Route::prefix('client')->middleware($client)->group(function () {
            Route::controller(PaymentController::class)->prefix('payments')->name('client.payments.')->group(function () {
                Route::post('/', 'store')->middleware('idempotency:required')->name('store');
                Route::get('/{payment}', 'show')->whereNumber('payment')->name('show');
            });

            // Saved cards: answer 422 PAYMENT_CARD_NOT_ALLOWED while payments.saved-cards is off.
            Route::controller(CardController::class)->prefix('payment-cards')->name('client.payment-cards.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::delete('/{card}', 'destroy')->whereNumber('card')->name('destroy');
            });
        });
    }

    $admin = RouteGroups::middleware('admin');

    if ($admin !== null) {
        Route::prefix('admin')->middleware($admin)->group(function () {
            Route::get('payments', [AdminPaymentController::class, 'index'])->name('admin.payments.index');

            // Recorded by hand from the gateway's dashboard and dispute report (council 2026-12-13-provider-debt).
            Route::controller(DisputeController::class)->group(function () {
                Route::post('payments/{payment}/chargebacks', 'storeChargeback')->whereNumber('payment')->name('admin.payments.chargebacks.store');
                Route::post('payment-chargebacks/{chargeback}/won', 'wonChargeback')->whereNumber('chargeback')->name('admin.payments.chargebacks.won');
                Route::post('payment-refunds/{refund}/split', 'refundSplit')->whereNumber('refund')->name('admin.payments.refunds.split');
                Route::post('payment-refunds/{refund}/borne-by-platform', 'refundBorne')->whereNumber('refund')->name('admin.payments.refunds.borne');
            });
        });
    }
});
