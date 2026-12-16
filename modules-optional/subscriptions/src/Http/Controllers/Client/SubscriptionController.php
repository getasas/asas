<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payments\Http\Resources\PaymentResource;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Services\SubscriptionFlow;
use Modules\Subscriptions\Support\FieldNames;
use Modules\Subscriptions\Support\Present;
use Modules\Subscriptions\Support\Subscribers;

/** The paying user's side. A subscription belongs to the user who pays (for a provider: its owner). */
class SubscriptionController
{
    public function __construct(private readonly SubscriptionFlow $flow) {}

    /** The user's subscriptions, newest first (the live one is the first not expired). */
    public function index(Request $request): JsonResponse
    {
        $rows = Subscription::query()->with('plan')->where('payer_id', $request->user()->getKey())->orderByDesc('id')->limit(50)->get();

        return json($rows->map(fn (Subscription $s) => Present::subscription($s))->all());
    }

    public function show(Request $request, int $subscription): JsonResponse
    {
        return json(Present::subscription($this->own($request, $subscription)->load('plan')));
    }

    /** Body: plan_id; subscriber (user|provider) and provider_id when more than one kind may subscribe; save_card and consent for automatic renewal; coupon_code. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_id'     => ['required', 'integer'],
            'subscriber'  => ['sometimes', 'in:user,provider'],
            'provider_id' => ['required_if:subscriber,provider', 'integer'],
            'save_card'   => ['sometimes', 'boolean'],
            'consent'     => ['sometimes', 'boolean'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40'],
        ], [], FieldNames::all());

        $plan       = Plan::query()->findOrFail($data['plan_id']);
        $subscriber = Subscribers::resolve($request->user(), $data['subscriber'] ?? null, $data['provider_id'] ?? null);

        [$subscription, $payment] = $this->flow->subscribe($plan, $subscriber, $request->user(), (bool) ($data['save_card'] ?? false), (bool) ($data['consent'] ?? false), $data['coupon_code'] ?? null);

        return json([
            'subscription' => Present::subscription($subscription->load('plan')),
            'payment'      => $payment ? self::payment($request, $payment) : null,
        ], $payment?->isInDoubt() ? self::inDoubt() : __('Subscription created.'), 'success', 201);
    }

    /** Pay the next period now (manual renewal), or retry a first payment. Body: save_card and consent to keep the card for automatic renewal; coupon_code. */
    public function pay(Request $request, int $subscription): JsonResponse
    {
        $data    = $request->validate(['save_card' => ['sometimes', 'boolean'], 'consent' => ['sometimes', 'boolean'], 'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40']], [], FieldNames::all());
        $payment = $this->flow->pay($this->own($request, $subscription), (bool) ($data['save_card'] ?? false), (bool) ($data['consent'] ?? false), $data['coupon_code'] ?? null);

        return json(['payment' => self::payment($request, $payment)], $payment->isInDoubt() ? self::inDoubt() : __('Payment created.'), 'success', 201);
    }

    public function cancel(Request $request, int $subscription): JsonResponse
    {
        return json(Present::subscription($this->flow->cancel($this->own($request, $subscription))->load('plan')), __('Subscription cancelled. It runs to the end of the paid period.'));
    }

    public function resume(Request $request, int $subscription): JsonResponse
    {
        return json(Present::subscription($this->flow->resume($this->own($request, $subscription))->load('plan')), __('Subscription resumed.'));
    }

    /** Body: plan_id. Takes effect at the next renewal; the same plan as now cancels a change that was waiting. */
    public function changePlan(Request $request, int $subscription): JsonResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer']], [], FieldNames::all());
        $plan = Plan::query()->findOrFail($data['plan_id']);

        return json(Present::subscription($this->flow->changePlan($this->own($request, $subscription), $plan)->load('plan')), __('The plan changes at the next renewal.'));
    }

    private function own(Request $request, int $id): Subscription
    {
        return Subscription::query()->where('payer_id', $request->user()->getKey())->findOrFail($id);
    }

    /**
     * The payment as payments shows it, plus `in_doubt`: the gateway did not answer its create. It may hold a charge, so
     * the app tells the customer not to pay again; the subscription stays pending until payments settles it.
     *
     * @return array<string, mixed>
     */
    private static function payment(Request $request, Payment $payment): array
    {
        return (new PaymentResource($payment))->resolve($request) + ['in_doubt' => $payment->isInDoubt()];
    }

    private static function inDoubt(): string
    {
        return __('We are confirming your payment with the bank. Check this subscription again in a minute; do not pay again.');
    }
}
