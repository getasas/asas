<?php

declare(strict_types=1);

namespace Modules\Payments\Services;

use App\Models\User;
use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Payments\Contracts\FindsCharges;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Events\ChargeNeedsReview;
use Modules\Payments\Events\PaymentAuthorized;
use Modules\Payments\Events\PaymentCreateInDoubt;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Events\PaymentRefunded;
use Modules\Payments\Events\RefundInDoubt;
use Modules\Payments\Exceptions\CaptureNotAllowed;
use Modules\Payments\Exceptions\CardNotAllowed;
use Modules\Payments\Exceptions\CurrencyNotAllowed;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\InvalidSplit;
use Modules\Payments\Exceptions\NotSupported;
use Modules\Payments\Exceptions\PaymentsMisconfigured;
use Modules\Payments\Exceptions\ReferenceConflict;
use Modules\Payments\Exceptions\RefundNotAllowed;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Models\PaymentSplit;
use Modules\Payments\Support\FoundCharge;
use Modules\Payments\Support\PaymentResult;
use Modules\Payments\Support\Reference;
use Modules\Payments\Support\RefundResult;
use Throwable;

/**
 * The only class that writes a payment's status. Everything that can change a payment
 * (webhook, reconcile, a driver answering at create time) ends in apply().
 */
class PaymentService
{
    public function __construct(private readonly GatewayManager $gateways, private readonly WebhookInbox $inbox, private readonly PaymentLedger $postings) {}

    /**
     * Start a payment. The same `reference` again returns the same payment and calls the gateway once.
     *
     * `$split` (payments.split = on only): who gets which part, as [['destination' => gateway destination id,
     * 'amount' => Money], ...]. What is left is the platform's (its commission). Required when split is on; `[]` says
     * the whole payment is the platform's. Fixed at creation: the same reference with another split is a conflict.
     *
     * `save_card` (payments.saved-cards = on): keep the card this payment is made with, once paid, for later charges
     * (chargeSaved). It needs a customer (`$user`) and `consent` = true (the customer agreed to be charged later); the
     * time and the wording version (config payments.card_consent_version) are kept with the card.
     *
     * `meta.sale` (no split): `['vat_rate' => '15', 'net_minor' => n]` says the amount is a platform sale of `n` before
     * VAT plus VAT at that rate; the ledger posting then splits it into `sales` and `vat_payable` (see PaymentLedger).
     *
     * The amount must be in the project currency (config project.currency), or CurrencyNotAllowed (422).
     *
     * No answer from the gateway (timeout, 5xx): the payment is KEPT, pending with `meta.create_in_doubt` and no gateway
     * reference (`Payment::isInDoubt()`), and returned; PaymentCreateInDoubt fires. The gateway may have made the charge,
     * so the reference is never started again: a webhook, payments:reconcile or the same reference again looks the charge
     * up (Contracts\FindsCharges). The same reference again looks it up and returns it (still in doubt while nothing is found). A clear
     * refusal (4xx) or a driver that is not configured removes the row and rises, so the reference can be used again.
     *
     * @param  array{description?: string, driver?: string, meta?: array<string, mixed>, save_card?: bool, consent?: bool}  $options
     * @param  list<array{destination: string, amount: Money}>|null  $split
     *
     * @throws CurrencyNotAllowed
     */
    public function create(Money $amount, string $reference, ?User $user = null, ?Model $payable = null, array $options = [], ?array $split = null): Payment
    {
        Reference::assertValid($reference);
        $amount->assertPositive();
        self::assertProjectCurrency($amount);
        $shares = $this->checkedSplit($amount, $split);

        $existing = Payment::query()->where('reference', $reference)->first();

        if ($existing) {
            return $this->sameOrConflict($existing, $amount, $user, $shares);
        }

        $driver = $this->gateways->driver($options['driver'] ?? null);

        if ($errors = GatewayManager::configErrors($driver->name())) {
            throw new PaymentsMisconfigured($errors);
        }

        if ($shares !== null) {
            $this->gateways->driver($driver->name(), Feature::Split); // production gate: <driver>:split must be tested
        }

        if ($options['save_card'] ?? false) {
            $options['meta'] = ($options['meta'] ?? []) + $this->saveCardMeta($user, (bool) ($options['consent'] ?? false));
            $this->gateways->driver($driver->name(), Feature::ChargeSaved); // the driver must be able to charge the card later
        }

        try {
            // The payment and its split rows exist together before the gateway is called, so a webhook finds both.
            $payment = DB::transaction(function () use ($amount, $reference, $user, $payable, $options, $driver, $shares): Payment {
                $payment = Payment::query()->forceCreate([
                    'user_id'      => $user?->getKey(),
                    'payable_type' => $payable?->getMorphClass(),
                    'payable_id'   => $payable?->getKey(),
                    'driver'       => $driver->name(),
                    'reference'    => $reference,
                    'amount'       => $amount->minor,
                    'currency'     => $amount->currency,
                    'status'       => PaymentStatus::Pending,
                    'meta'         => ($options['meta'] ?? []) + (isset($options['description']) ? ['description' => $options['description']] : []) ?: null,
                ]);

                foreach ($shares ?? [] as $destination => $minor) {
                    PaymentSplit::query()->forceCreate(['payment_id' => $payment->getKey(), 'destination' => (string) $destination, 'amount' => $minor, 'currency' => $amount->currency]);
                }

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->sameOrConflict(Payment::query()->where('reference', $reference)->firstOrFail(), $amount, $user, $shares);
        }

        try {
            $result = $driver->createPayment($payment);
        } catch (Throwable $e) {
            if (! self::nothingSent($e)) {
                // No answer: the gateway may hold a charge the customer can pay. Keep the row; never delete it.
                return $this->keepInDoubt($payment, $e);
            }

            // A clear refusal (4xx) or nothing sent: no charge exists, the reference can be retried; no split row is left behind.
            DB::transaction(function () use ($payment): void {
                $payment->splits()->delete();
                $payment->delete();
            });

            throw $e;
        }

        $payment->forceFill([
            'gateway_reference' => $result->gatewayReference,
            'redirect_url'      => $result->redirectUrl,
            'meta'              => array_merge($payment->meta ?? [], $result->meta) ?: null,
        ])->save();

        return $result->status === PaymentStatus::Pending ? $payment : $this->apply($payment, $result);
    }

    /**
     * Charge a saved card with the customer absent (payments.saved-cards = on, Feature::ChargeSaved). The same
     * `reference` again returns the same payment and never charges twice: use one reference per thing paid for.
     *
     * Returns the payment in the status the gateway answered: paid, failed (declined or refused, nothing was charged)
     * or pending (the bank wants the customer, or the gateway did not answer: `meta.charge_in_doubt` is then set and
     * the payment has no gateway reference, so nothing can look it up; do not charge again under a new reference until
     * someone has checked the gateway). The payment belongs to the card's owner. Takes the same options as create().
     *
     * @param  array{description?: string, meta?: array<string, mixed>}  $options
     * @param  list<array{destination: string, amount: Money}>|null  $split
     *
     * @throws CardNotAllowed
     */
    public function chargeSaved(PaymentCard $card, Money $amount, string $reference, ?Model $payable = null, array $options = [], ?array $split = null): Payment
    {
        Reference::assertValid($reference);
        $amount->assertPositive();
        self::assertProjectCurrency($amount);

        if (config('payments.saved_cards') !== 'on') {
            throw CardNotAllowed::off();
        }

        $shares = $this->checkedSplit($amount, $split);
        $user   = $card->user()->firstOrFail();

        $existing = Payment::query()->where('reference', $reference)->first();

        if ($existing) {
            return $this->sameOrConflict($existing, $amount, $user, $shares);
        }

        if ($card->isExpired()) {
            throw CardNotAllowed::expired();
        }

        $driver = $this->gateways->driver($card->driver, Feature::ChargeSaved); // supported, and tested in production

        if ($errors = GatewayManager::configErrors($driver->name())) {
            throw new PaymentsMisconfigured($errors);
        }

        if ($shares !== null) {
            $this->gateways->driver($driver->name(), Feature::Split);
        }

        try {
            $payment = DB::transaction(function () use ($amount, $reference, $user, $payable, $options, $driver, $shares, $card): Payment {
                $payment = Payment::query()->forceCreate([
                    'user_id'      => $user->getKey(),
                    'payable_type' => $payable?->getMorphClass(),
                    'payable_id'   => $payable?->getKey(),
                    'driver'       => $driver->name(),
                    'reference'    => $reference,
                    'amount'       => $amount->minor,
                    'currency'     => $amount->currency,
                    'status'       => PaymentStatus::Pending,
                    'meta'         => ($options['meta'] ?? []) + ['saved_card_id' => $card->getKey()] + (isset($options['description']) ? ['description' => $options['description']] : []),
                ]);

                foreach ($shares ?? [] as $destination => $minor) {
                    PaymentSplit::query()->forceCreate(['payment_id' => $payment->getKey(), 'destination' => (string) $destination, 'amount' => $minor, 'currency' => $amount->currency]);
                }

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->sameOrConflict(Payment::query()->where('reference', $reference)->firstOrFail(), $amount, $user, $shares);
        }

        try {
            $result = $driver->chargeSaved($payment, $card);
        } catch (GatewayError $e) {
            if ($e->inDoubt()) {
                // The gateway may have charged: keep the row, say so, and let a person look. Never a silent second charge.
                Log::warning('Saved card charge in doubt.', ['payment' => $payment->getKey(), 'reference' => $reference]);
                $payment->forceFill(['meta' => array_merge($payment->meta ?? [], ['charge_in_doubt' => true])])->save();

                return $payment;
            }

            // A clear refusal: nothing was charged. The payment is recorded as failed (PaymentFailed fires).
            return $this->apply($payment, new PaymentResult(PaymentStatus::Failed, null, null, null, ['charge_error' => (string) ($e->context['detail'] ?? 'Refused')]));
        } catch (Throwable $e) {
            DB::transaction(function () use ($payment): void { // nothing was sent (not configured): the reference can be used again
                $payment->splits()->delete();
                $payment->delete();
            });

            throw $e;
        }

        $payment->forceFill([
            'gateway_reference' => $result->gatewayReference,
            'meta'              => array_merge($payment->meta ?? [], $result->meta),
        ])->save();

        return $result->status === PaymentStatus::Pending ? $payment : $this->apply($payment, $result);
    }

    /** Payments are in the project currency only (config project.currency, Saudi Arabia: SAR); the client never picks it. */
    private static function assertProjectCurrency(Money $amount): void
    {
        $project = ProjectCurrency::code();

        if ($amount->currency !== $project) {
            throw new CurrencyNotAllowed($amount->currency, $project);
        }
    }

    /**
     * True when the create call surely made nothing at the gateway: a clear refusal (4xx), or the driver could not even
     * send it (not configured, not supported). Anything else (no answer, a 5xx, an answer we could not read, an
     * unexpected error) may have made a charge.
     */
    private static function nothingSent(Throwable $e): bool
    {
        return ($e instanceof GatewayError && ! $e->inDoubt()) || $e instanceof DriverUnavailable || $e instanceof NotSupported;
    }

    private function keepInDoubt(Payment $payment, Throwable $e): Payment
    {
        $detail = $e instanceof GatewayError ? (string) ($e->context['detail'] ?? '') : class_basename($e).': '.$e->getMessage();

        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], [
            'create_in_doubt' => true,
            'create_error'    => mb_substr($detail !== '' ? $detail : 'No answer', 0, 300),
        ])])->save();

        Log::warning('Payment create in doubt: kept pending; the gateway may hold a charge.', ['payment' => $payment->getKey(), 'reference' => $payment->reference, 'driver' => $payment->driver]);

        if (! $e instanceof GatewayError) {
            report($e); // an unexpected error: kept in doubt, and still reported
        }

        event(new PaymentCreateInDoubt($payment));

        return $payment;
    }

    /**
     * Settle a payment whose create got no answer (`isInDoubt()`), by asking the gateway's API for the charges under its
     * reference. One found: it is attached (gateway id, payment URL) after its amount, currency and split are checked,
     * then its status is applied. Several: the paid one (else the newest) is attached, the others are flagged for a
     * person (ChargeNeedsReview), never refunded automatically. None: the payment stays in doubt (the gateway may not
     * list a fresh charge yet) until `payments.in_doubt_fail_after_minutes` have passed since it was created; then no
     * charge can still be paid and it fails. A driver that cannot look charges up leaves it as it is (a person checks).
     * Any other payment is returned unchanged.
     */
    public function resolveInDoubt(Payment $payment): Payment
    {
        $payment = Payment::query()->findOrFail($payment->getKey());

        if (! $payment->isInDoubt()) {
            return $payment;
        }

        $driver = $this->gateways->driver($payment->driver);

        if (! $driver instanceof FindsCharges) {
            Log::warning('Payment in doubt and the driver cannot look charges up: check the gateway dashboard.', ['payment' => $payment->getKey(), 'driver' => $payment->driver]);

            return $payment;
        }

        $charges = array_values(array_filter($driver->findByReference($payment), fn (FoundCharge $charge) => $charge->reference === $payment->reference));

        if ($charges === []) {
            if ($payment->created_at === null || $payment->created_at->gt(now()->subMinutes((int) config('payments.in_doubt_fail_after_minutes', 90)))) {
                return $payment; // too early to say "never created": ask again later
            }

            return $this->apply($payment, new PaymentResult(PaymentStatus::Failed, null, null, null, ['create_in_doubt' => false, 'in_doubt_result' => 'not_found']));
        }

        usort($charges, fn (FoundCharge $a, FoundCharge $b) => (int) in_array($b->result->status, [PaymentStatus::Paid, PaymentStatus::Authorized], true) <=> (int) in_array($a->result->status, [PaymentStatus::Paid, PaymentStatus::Authorized], true));

        $chosen = array_shift($charges);

        foreach ($charges as $extra) {
            $this->flagCharge($payment, $extra->gatewayReference, 'extra_charge');
        }

        $attached = $this->attachCharge($payment, $chosen);

        return $attached->gateway_reference === $chosen->gatewayReference && $chosen->result->status !== PaymentStatus::Pending
            ? $this->apply($attached, $chosen->result)
            : $attached;
    }

    /**
     * Give an in-doubt payment the charge the gateway's API reported for its reference, under the row lock: only when
     * the payment is still in doubt and the charge's amount, currency and split (when the gateway reports one) are the
     * payment's. Otherwise the charge is flagged for a person. Returns the payment as stored.
     */
    private function attachCharge(Payment $payment, FoundCharge $charge): Payment
    {
        $mismatch = null;

        $locked = DB::transaction(function () use ($payment, $charge, &$mismatch): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if (! $locked->isInDoubt()) {
                // Settled meanwhile (another webhook or reconcile run). Another charge under the same reference is an extra one.
                $mismatch = $locked->gateway_reference !== null && $locked->gateway_reference !== $charge->gatewayReference ? 'extra_charge' : null;

                return $locked;
            }

            $amount  = $charge->result->amount;
            $splits  = $locked->splits()->pluck('amount', 'destination')->map(fn ($minor) => (int) $minor)->all();
            $reports = $charge->destinations;

            if ($reports !== null) {
                ksort($reports, SORT_STRING);
                ksort($splits, SORT_STRING);
            }

            if (($amount !== null && ! $amount->equals($locked->money())) || ($reports !== null && $reports !== $splits)) {
                $mismatch = 'mismatch';

                return $locked;
            }

            $meta = $locked->meta ?? [];
            unset($meta['create_in_doubt']);

            try {
                $locked->forceFill([
                    'gateway_reference' => $charge->gatewayReference,
                    'redirect_url'      => $charge->redirectUrl,
                    'meta'              => $meta + ['in_doubt_result' => 'found'],
                ])->save();
            } catch (UniqueConstraintViolationException) {
                $mismatch = 'mismatch'; // the charge belongs to another payment row
                $locked->refresh();
            }

            return $locked;
        }, 3);

        if ($mismatch !== null) {
            $this->flagCharge($locked, $charge->gatewayReference, $mismatch);
        }

        return $locked->refresh();
    }

    private function flagCharge(Payment $payment, string $gatewayReference, string $reason): void
    {
        DB::transaction(function () use ($payment, $gatewayReference, $reason): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $review = $locked->meta['charges_to_review'] ?? [];

            if (isset($review[$gatewayReference])) {
                return;
            }

            $review[$gatewayReference] = $reason;
            $locked->forceFill(['meta' => array_merge($locked->meta ?? [], ['charges_to_review' => $review])])->save();

            Log::error('A gateway charge under this payment\'s reference needs a person: check it in the gateway dashboard.', ['payment' => $locked->getKey(), 'charge' => $gatewayReference, 'reason' => $reason]);
            event(new ChargeNeedsReview($locked, $gatewayReference, $reason));
        });
    }

    /** The meta that marks a payment as one that saves its card; refuses it where it is not allowed. @return array<string, mixed> */
    private function saveCardMeta(?User $user, bool $consent): array
    {
        if (config('payments.saved_cards') !== 'on') {
            throw CardNotAllowed::off();
        }

        if ($user === null) {
            throw CardNotAllowed::needsCustomer();
        }

        if (! $consent) {
            throw CardNotAllowed::needsConsent();
        }

        return ['save_card' => true, 'card_consent_version' => (string) config('payments.card_consent_version', '1'), 'card_consented_at' => now()->toIso8601String()];
    }

    /** A paid payment made with `save_card` keeps the card the driver reported (once per token and customer). Inside the status transaction. */
    private function keepCard(Payment $locked, PaymentResult $result): void
    {
        $card = $result->card;

        if ($card === null || ! ($locked->meta['save_card'] ?? false) || $locked->user_id === null) {
            return;
        }

        $keys = ['user_id' => $locked->user_id, 'driver' => $locked->driver, 'token_hash' => sha1($card->token)];

        if (PaymentCard::query()->where($keys)->exists()) {
            return;
        }

        PaymentCard::query()->forceCreate($keys + [
            'payment_id'      => $locked->getKey(),
            'token'           => $card->token,
            'customer_ref'    => $card->customerRef,
            'extra'           => $card->extra ?: null,
            'brand'           => $card->brand,
            'last4'           => $card->last4,
            'exp_month'       => $card->expMonth,
            'exp_year'        => $card->expYear,
            'consented_at'    => $locked->meta['card_consented_at'] ?? now(),
            'consent_version' => (string) ($locked->meta['card_consent_version'] ?? config('payments.card_consent_version', '1')),
        ]);
    }

    /**
     * Move a payment to the status the gateway reports, once, under a row lock.
     * Illegal moves and repeats are ignored; a paid result whose amount differs from ours is refused and flagged.
     */
    public function apply(Payment $payment, PaymentResult $result): Payment
    {
        // Attempts: the posting creates ledger accounts on first use, and two payments doing that at once can deadlock
        // on MySQL; the loser is retried (the callback re-locks and re-checks, so a rerun is safe). Applies when outermost.
        return DB::transaction(function () use ($payment, $result): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($result->meta !== []) {
                $locked->forceFill(['meta' => array_merge($locked->meta ?? [], $result->meta)])->save();
            }

            $reportedRefund = $result->refundedMinor ?? ($result->status === PaymentStatus::Refunded ? $locked->amount : null);

            if ($reportedRefund === null || $reportedRefund <= 0) {
                return $this->move($locked, $result->status, $result);
            }

            // The gateway reports money refunded. A payment we still thought open was paid first, then refunded.
            if (in_array($locked->status, [PaymentStatus::Pending, PaymentStatus::Authorized], true)) {
                $this->move($locked, PaymentStatus::Paid, $result);
            }

            if ($locked->status->isRefundable()) {
                $this->recordGatewayRefunds($locked, $reportedRefund);
            }

            return $locked;
        }, 3);
    }

    /**
     * Take the money of an authorized payment (payments.capture = manual), in full. Capturing a payment that is
     * already paid returns it unchanged. If the gateway refuses or does not answer, the service asks it for the
     * payment's status before giving up, so a capture that did happen is never lost and never sent twice blindly.
     */
    public function capture(Payment $payment): Payment
    {
        return $this->settleAuthorization($payment, PaymentStatus::Paid);
    }

    /** Release an authorized payment without taking the money. Voiding a voided payment returns it unchanged. */
    public function void(Payment $payment): Payment
    {
        return $this->settleAuthorization($payment, PaymentStatus::Voided);
    }

    private function settleAuthorization(Payment $payment, PaymentStatus $target): Payment
    {
        $driver = $this->gateways->driver($payment->driver, Feature::Capture);
        $fresh  = Payment::query()->findOrFail($payment->getKey());

        if ($fresh->status === $target) {
            return $fresh;
        }

        if ($fresh->status !== PaymentStatus::Authorized) {
            throw new CaptureNotAllowed($fresh->status->value);
        }

        try {
            $result = $target === PaymentStatus::Paid ? $driver->capture($fresh) : $driver->void($fresh);
        } catch (GatewayError $e) {
            // Refused or no answer: the gateway's own status decides (another request may have captured it already).
            try {
                $settled = $this->apply($fresh, $driver->fetchStatus($fresh));
            } catch (Throwable) {
                throw $e;
            }

            if ($settled->status === $target) {
                return $settled;
            }

            throw $e;
        }

        return $this->apply($fresh, $result);
    }

    /**
     * Refund a paid payment: all that is left (`$amount` null) or part of it. The same `$reference` again returns the
     * same refund and never calls the gateway twice. One refund per payment at a time.
     *
     * The refund is reserved under the payment lock, the gateway is called outside the transaction, then the answer is
     * settled. A clear refusal (4xx) marks it failed and the GatewayError rises. No answer (timeout, 5xx) leaves it
     * pending, fires RefundInDoubt and returns it: payments:resolve-refund asks the gateway later. Never retry an
     * in-doubt refund under a new reference before it is resolved.
     *
     * A split payment's refund is taken back from its destinations pro rata (each share rounded down, the rounding
     * stays with the platform); a refund that empties the payment takes back all each destination has left. `$split`
     * overrides that: [['destination' => id, 'amount' => Money], ...], the rest of the refund is the platform's part.
     *
     * @param  list<array{destination: string, amount: Money}>|null  $split
     */
    public function refund(Payment $payment, string $reference, ?Money $amount = null, ?string $reason = null, ?array $split = null): PaymentRefund
    {
        Reference::assertValid($reference);
        $driver = $this->gateways->driver($payment->driver, Feature::Refund);

        $existing = PaymentRefund::query()->where('reference', $reference)->first();

        if ($existing) {
            return $this->sameRefundOrConflict($existing, $payment, $amount);
        }

        try {
            $refund = DB::transaction(function () use ($payment, $reference, $amount, $reason, $split): PaymentRefund {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

                if (! $locked->status->isRefundable()) {
                    throw RefundNotAllowed::notPaid();
                }

                if ($locked->refunds()->where('status', RefundStatus::Pending)->exists()) {
                    throw RefundNotAllowed::inProgress();
                }

                if ($amount !== null && $amount->currency !== $locked->currency) {
                    throw new RefundNotAllowed(__('The refund currency must be the payment currency.'));
                }

                $minor = $amount?->minor ?? $locked->refundableMinor();

                if ($minor <= 0 || $minor > $locked->refundableMinor()) {
                    throw RefundNotAllowed::tooMuch($locked->refundableMinor());
                }

                return PaymentRefund::query()->forceCreate([
                    'payment_id' => $locked->getKey(),
                    'reference'  => $reference,
                    'amount'     => $minor,
                    'currency'   => $locked->currency,
                    'splits'     => $this->refundSplit($locked, $minor, $split),
                    'status'     => RefundStatus::Pending,
                    'source'     => PaymentRefund::SOURCE_APP,
                    'reason'     => $reason !== null ? mb_substr($reason, 0, 255) : null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->sameRefundOrConflict(PaymentRefund::query()->where('reference', $reference)->firstOrFail(), $payment, $amount);
        }

        try {
            $result = $driver->refund($refund->payment()->firstOrFail(), $refund);
        } catch (GatewayError $e) {
            if (! $e->inDoubt()) {
                $this->settleRefund($refund, new RefundResult(RefundStatus::Failed, null, (string) ($e->context['detail'] ?? 'Refused')));

                throw $e;
            }

            return $this->leaveInDoubt($refund, (string) ($e->context['detail'] ?? 'No answer'));
        } catch (DriverUnavailable $e) {
            $this->settleRefund($refund, new RefundResult(RefundStatus::Failed, null, $e->getMessage())); // nothing was sent

            throw $e;
        } catch (Throwable $e) {
            $this->leaveInDoubt($refund, $e->getMessage());

            throw $e;
        }

        return $this->settleRefund($refund, $result);
    }

    /**
     * Settle a refund left pending (in doubt or still processing at the gateway). When the driver can look the refund
     * up by its gateway id, its answer decides. Otherwise the gateway is asked how much it refunded in total: if that
     * covers what we recorded plus this refund, it succeeded; if not, it failed and a new refund may be asked. When
     * the gateway does not say, the refund stays pending. Refunds seen at the gateway beyond ours are recorded too.
     */
    public function resolveRefund(PaymentRefund $refund): PaymentRefund
    {
        if ($refund->status !== RefundStatus::Pending) {
            return $refund;
        }

        $payment = $refund->payment()->firstOrFail();
        $driver  = $this->gateways->driver($payment->driver, Feature::Refund);

        if ($looked = $driver->fetchRefund($payment, $refund)) {
            return $this->settleRefund($refund, $looked); // pending stays pending (try again later)
        }

        $result = $driver->fetchStatus($payment);
        $total  = $result->refundedMinor ?? ($result->status === PaymentStatus::Refunded ? $payment->amount : null);

        if ($total === null) {
            return $refund; // the gateway does not tell; try again later
        }

        $settled = $this->settleRefund($refund, $total >= (int) $payment->refunded_amount + $refund->amount
            ? new RefundResult(RefundStatus::Succeeded)
            : new RefundResult(RefundStatus::Failed, null, 'Not found at the gateway'));

        $this->apply($payment, $result);

        return $settled;
    }

    /**
     * Settle a pending refund by hand, after checking it in the gateway dashboard, when nothing can look it up (in
     * doubt with no gateway id). Goes through the same path as a gateway answer, so the payment's and the
     * destinations' refunded totals stay right. A settled refund is returned unchanged.
     */
    public function settleRefundByHand(PaymentRefund $refund, RefundStatus $status, string $note = 'Settled by hand after checking the gateway dashboard'): PaymentRefund
    {
        if ($status === RefundStatus::Pending) {
            throw new InvalidArgumentException('Settle a refund as succeeded or failed.');
        }

        Log::notice('Refund settled by hand.', ['refund' => $refund->getKey(), 'payment' => $refund->payment_id, 'status' => $status->value]);

        return $this->settleRefund($refund, new RefundResult($status, null, $status === RefundStatus::Failed ? $note : null));
    }

    /** Ask the gateway and apply the answer. Used by payments:reconcile. A payment in doubt is looked up by its reference instead (it has no gateway id). */
    public function refresh(Payment $payment): Payment
    {
        if ($payment->gateway_reference === null && Payment::query()->findOrFail($payment->getKey())->isInDoubt()) {
            return $this->resolveInDoubt($payment);
        }

        return $this->apply($payment, $this->gateways->driver($payment->driver)->fetchStatus($payment));
    }

    /**
     * The in-doubt payment a webhook's charge belongs to, read through the gateway's API (never the webhook body).
     * Null when the driver cannot look charges up, no payment of this driver is in doubt, the gateway has no such
     * charge, or its reference names no in-doubt payment.
     *
     * @return array{payment: Payment, charge: FoundCharge}|null
     */
    private function inDoubtCharge(object $driver, string $name, ?string $gatewayReference): ?array
    {
        if (! $driver instanceof FindsCharges || $gatewayReference === null || $gatewayReference === '') {
            return null;
        }

        $waiting = Payment::query()->where('driver', $name)->whereNull('gateway_reference')->where('status', PaymentStatus::Pending);

        if (! $waiting->clone()->exists()) {
            return null; // the usual case: no gateway call for a charge that is simply not ours
        }

        $charge = $driver->findCharge($gatewayReference);

        if ($charge === null || $charge->reference === null || $charge->gatewayReference !== $gatewayReference) {
            return null;
        }

        $payment = $waiting->where('reference', $charge->reference)->first();

        return $payment !== null && $payment->isInDoubt() ? ['payment' => $payment, 'charge' => $charge] : null;
    }

    /**
     * Handle one webhook delivery. A webhook is a trigger, never a fact: verify the signature, claim the event
     * (WebhookInbox), ask the gateway for the real status, apply it. The gateway call runs outside any transaction.
     *
     * - duplicate: the event was processed before, nothing happens.
     * - in_flight: another delivery holds it right now; the controller answers 409 so the gateway delivers again.
     * - pending: the gateway does not report a final status yet; the event stays re-runnable (failed) and
     *   payments:reconcile settles the payment if no later delivery does.
     * - an exception (gateway down): the event is marked failed and the error rises, so the gateway retries.
     *
     * @param  array<string, string>  $headers  lower-case names
     * @return 'processed'|'duplicate'|'ignored'|'in_flight'|'pending'
     */
    public function handleWebhook(string $driverName, string $rawBody, array $headers): string
    {
        $driver = $this->gateways->driver($driverName);
        $event  = $driver->parseWebhook($rawBody, $headers); // throws InvalidWebhookSignature
        $name   = $driver->name();

        $payment = $event->gatewayReference
            ? Payment::query()->where('driver', $name)->where('gateway_reference', $event->gatewayReference)->first()
            : null;

        // A charge we have no id for may belong to a payment whose create got no answer. The webhook body is not trusted
        // for the link (Tap does not sign our reference): the charge is read from the gateway's API by its signed id, and
        // the reference in that answer names the payment. Only asked when some payment of this driver is in doubt.
        $found = $payment === null ? $this->inDoubtCharge($driver, $name, $event->gatewayReference) : null;
        $payment ??= $found['payment'] ?? null;

        if (! $this->inbox->claim($name, $event, $payment?->getKey())) {
            return $this->inbox->isProcessed($name, $event->eventId) ? 'duplicate' : 'in_flight';
        }

        if (! $payment) {
            $this->inbox->processed($name, $event->eventId);

            return 'ignored';
        }

        try {
            if ($found !== null) {
                $payment = $this->attachCharge($payment, $found['charge']);

                if ($payment->gateway_reference !== $found['charge']->gatewayReference) {
                    $this->inbox->processed($name, $event->eventId); // flagged for a person (ChargeNeedsReview), nothing applied

                    return 'ignored';
                }
            }

            // A real gateway is asked again; the webhook body alone never sets a status. Only the stub trusts its signed body.
            $result = $driver->confirmsByFetch() ? $driver->fetchStatus($payment) : ($event->status ? new PaymentResult($event->status, card: $event->card) : null);

            if ($result === null || $result->status === PaymentStatus::Pending) {
                $this->inbox->failed($name, $event->eventId, 'Pending at the gateway');

                return 'pending';
            }

            DB::transaction(function () use ($payment, $result, $name, $event): void {
                $this->apply($payment, $result);
                $this->inbox->processed($name, $event->eventId);
            }, 3);
        } catch (Throwable $e) {
            $this->inbox->failed($name, $event->eventId, $e);

            throw $e;
        }

        return 'processed';
    }

    /** One status move on a locked payment: illegal moves and repeats are ignored, a paid or authorized amount must match ours. */
    private function move(Payment $locked, PaymentStatus $next, PaymentResult $result): Payment
    {
        if (! $locked->status->canMoveTo($next) || in_array($next, [PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)) {
            return $locked; // refund statuses come from recorded refunds only
        }

        $taken = in_array($next, [PaymentStatus::Paid, PaymentStatus::Authorized], true);

        if ($taken && $result->amount !== null && ! $result->amount->equals($locked->money())) {
            Log::warning('Payment amount mismatch, status not changed.', ['payment' => $locked->getKey(), 'status' => $next->value, 'expected' => $locked->amount, 'got' => $result->amount->minor, 'currency' => $result->amount->currency]);
            $locked->forceFill(['meta' => array_merge($locked->meta ?? [], ['amount_mismatch' => ['minor' => $result->amount->minor, 'currency' => $result->amount->currency]])])->save();

            return $locked;
        }

        $locked->forceFill([
            'status'  => $next,
            'paid_at' => $next === PaymentStatus::Paid ? now() : $locked->paid_at,
        ])->save();

        if ($next === PaymentStatus::Paid) {
            if ($result->feeMinor !== null && $result->feeMinor > 0 && $locked->gateway_fee === null) {
                $locked->forceFill(['gateway_fee' => min($result->feeMinor, $locked->amount), 'gateway_fee_bearer' => config('payments.fees') === 'provider' && $locked->splits()->exists() ? 'provider' : 'platform'])->save();
            }

            $this->postings->paid($locked); // same transaction: a failed posting rolls the status back and the gateway delivers again
            $this->keepCard($locked, $result);
        }

        match ($next) {
            PaymentStatus::Authorized => event(new PaymentAuthorized($locked)),
            PaymentStatus::Paid       => event(new PaymentPaid($locked)),
            PaymentStatus::Failed     => event(new PaymentFailed($locked)),
            default                   => null,
        };

        return $locked;
    }

    /**
     * The gateway says `$reportedTotal` was refunded. What it reports beyond our succeeded and pending refunds was done
     * outside the app (gateway dashboard): record it as one succeeded refund with source `gateway`. Payment is locked.
     */
    private function recordGatewayRefunds(Payment $locked, int $reportedTotal): void
    {
        $pending = (int) $locked->refunds()->where('status', RefundStatus::Pending)->sum('amount');
        $extra   = min($reportedTotal, $locked->amount) - (int) $locked->refunded_amount - $pending;

        if ($extra <= 0) {
            return;
        }

        $refund = PaymentRefund::query()->forceCreate([
            'payment_id' => $locked->getKey(),
            'reference'  => 'gateway:'.$locked->getKey().':'.((int) $locked->refunded_amount + $extra),
            'amount'     => $extra,
            'currency'   => $locked->currency,
            'status'     => RefundStatus::Succeeded,
            'source'     => PaymentRefund::SOURCE_GATEWAY,
            'settled_at' => now(),
        ]);

        if ($locked->splits()->exists()) {
            // We cannot know how the gateway took it back from the destinations: it counts against the platform here.
            Log::warning('Refund made at the gateway on a split payment: split unknown, check the destinations in the gateway dashboard.', ['payment' => $locked->getKey(), 'refund' => $refund->getKey(), 'amount' => $extra]);
            $locked->forceFill(['meta' => array_merge($locked->meta ?? [], ['split_refund_unknown' => true])])->save();
        }

        $this->addRefunded($locked, $refund);
    }

    /** Count a succeeded refund on the locked payment, move its status, fire PaymentRefunded after commit. */
    private function addRefunded(Payment $locked, PaymentRefund $refund): void
    {
        $total = (int) $locked->refunded_amount + $refund->amount;
        $next  = $total >= $locked->amount ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded;

        $locked->forceFill([
            'refunded_amount' => $total,
            'status'          => $locked->status->canMoveTo($next) ? $next : $locked->status,
        ])->save();

        foreach ($refund->splits ?? [] as $share) {
            $locked->splits()->where('destination', $share['destination'])->increment('refunded_amount', (int) $share['amount']);
        }

        $this->postings->refunded($locked, $refund); // same transaction as the refund's status

        event(new PaymentRefunded($locked, $refund));
    }

    /** Write the gateway's answer on a pending refund, once, under the payment lock (then the refund lock). */
    private function settleRefund(PaymentRefund $refund, RefundResult $result): PaymentRefund
    {
        if ($result->status === RefundStatus::Pending) {
            if ($result->gatewayRefundId !== null) {
                $refund->forceFill(['gateway_refund_id' => $result->gatewayRefundId])->save();
            }

            return $refund;
        }

        return DB::transaction(function () use ($refund, $result): PaymentRefund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $locked  = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());

            if ($locked->status !== RefundStatus::Pending) {
                return $locked; // settled by another process (payments:resolve-refund racing the request)
            }

            $locked->forceFill([
                'status'               => $result->status,
                'gateway_refund_id'    => $result->gatewayRefundId ?? $locked->gateway_refund_id,
                'error'                => $result->error !== null ? mb_substr($result->error, 0, 500) : null,
                'settled_at'           => now(),
                'gateway_fee_returned' => $result->status === RefundStatus::Succeeded ? $result->feeReturnedMinor : null,
            ])->save();

            if ($result->status === RefundStatus::Succeeded) {
                $this->addRefunded($payment, $locked);
            }

            return $locked;
        }, 3);
    }

    private function leaveInDoubt(PaymentRefund $refund, string $error): PaymentRefund
    {
        $refund->forceFill(['error' => mb_substr($error, 0, 500)])->save();
        Log::warning('Refund in doubt, left pending for payments:resolve-refund.', ['refund' => $refund->getKey(), 'payment' => $refund->payment_id]);
        event(new RefundInDoubt($refund, $error));

        return $refund;
    }

    private function sameRefundOrConflict(PaymentRefund $existing, Payment $payment, ?Money $amount): PaymentRefund
    {
        if ($existing->payment_id !== $payment->getKey() || ($amount !== null && ($existing->amount !== $amount->minor || $existing->currency !== $amount->currency))) {
            throw new ReferenceConflict;
        }

        return $existing;
    }

    /** @param array<string, int>|null $shares */
    private function sameOrConflict(Payment $existing, Money $amount, ?User $user, ?array $shares): Payment
    {
        $stored = $existing->splits()->pluck('amount', 'destination')->map(fn ($minor) => (int) $minor)->all();
        ksort($stored, SORT_STRING);

        if ($existing->amount !== $amount->minor || $existing->currency !== $amount->currency || $existing->user_id !== $user?->getKey() || $stored !== ($shares ?? [])) {
            throw new ReferenceConflict;
        }

        // Its create got no answer: never start it again; look the charge up (still in doubt when nothing is found yet).
        return $existing->isInDoubt() ? $this->resolveInDoubt($existing) : $existing;
    }

    /**
     * The split asked at create time, checked, as destination => minor units sorted by destination.
     * Null: payments.split is off. With it on, a missing split is refused (`[]` = all the platform's).
     *
     * @param  list<array{destination: string, amount: Money}>|null  $split
     * @return array<string, int>|null
     */
    private function checkedSplit(Money $amount, ?array $split): ?array
    {
        if (config('payments.split') !== 'on') {
            if ($split) {
                throw new InvalidSplit(__('This payment has a split but PAYMENTS_SPLIT is off.'));
            }

            return null;
        }

        if ($split === null) {
            throw new InvalidSplit(__('PAYMENTS_SPLIT is on: every payment needs a split (pass an empty split when it is all the platform\'s).'));
        }

        $shares = $this->shares($split, $amount->currency);

        if (array_sum($shares) > $amount->minor) {
            throw new InvalidSplit(__('The split is more than the payment amount.'));
        }

        return $shares;
    }

    /**
     * [['destination' => id, 'amount' => Money], ...] checked: a destination string, once each, a positive amount in
     * the payment currency.
     *
     * @return array<string, int>
     */
    private function shares(array $split, string $currency): array
    {
        $shares = [];

        foreach ($split as $item) {
            $destination = is_array($item) ? ($item['destination'] ?? null) : null;
            $money       = is_array($item) ? ($item['amount'] ?? null) : null;

            if (! is_string($destination) || $destination === '' || mb_strlen($destination) > 191 || ! $money instanceof Money) {
                throw new InvalidSplit(__('Each split part needs a destination and an amount.'));
            }

            if ($money->currency !== $currency) {
                throw new InvalidSplit(__('The split must be in the payment currency.'));
            }

            if ($money->minor <= 0) {
                throw new InvalidSplit(__('Each split part must be more than zero.'));
            }

            if (isset($shares[$destination])) {
                throw new InvalidSplit(__('A destination appears twice in the split.'));
            }

            $shares[$destination] = $money->minor;
        }

        ksort($shares, SORT_STRING);

        return $shares;
    }

    /**
     * How a refund of `$minor` is taken back from a split payment's destinations, under the payment lock. Null when
     * the payment has no split. The platform's part (the refund minus the destinations' shares) may not be more than
     * what the platform has left of the payment; a part of zero is always allowed. Chargebacks share an amount the same
     * way (Chargebacks::record), so this is public; it reads and writes nothing.
     *
     * @param  list<array{destination: string, amount: Money}>|null  $override
     * @return list<array{destination: string, amount: int}>|null
     */
    public function refundSplit(Payment $locked, int $minor, ?array $override): ?array
    {
        $rows = $locked->splits()->orderBy('destination')->get()->keyBy('destination');

        if ($rows->isEmpty()) {
            if ($override) {
                throw new InvalidSplit(__('This payment has no split.'));
            }

            return null;
        }

        // Negative after a refund made in the gateway dashboard, which is counted against the platform (split unknown).
        $taken        = (int) $locked->refunded_amount      + (int) $locked->charged_back_amount;
        $takenFromDst = (int) $rows->sum('refunded_amount') + (int) $rows->sum('charged_back_amount');
        $platformLeft = ($locked->amount - (int) $rows->sum('amount')) - ($taken - $takenFromDst);

        if ($override !== null) {
            $shares = $override === [] ? [] : $this->shares($override, $locked->currency);

            foreach ($shares as $destination => $share) {
                if (! $rows->has($destination) || $share > $rows[$destination]->refundableMinor()) {
                    throw new InvalidSplit(__('The refund takes more from :destination than it has left.', ['destination' => $destination]));
                }
            }
        } else {
            $shares = $this->proRata($rows, $locked, $minor, max(0, $platformLeft));
        }

        $shares       = array_filter($shares, fn (int $share) => $share > 0);
        $platformPart = $minor - array_sum($shares);

        if ($platformPart < 0) {
            throw new InvalidSplit(__('The split of the refund is more than the refund; pass the split of the refund.'));
        }

        // A refund that takes nothing from the platform is always allowed (its books may be off after a dashboard refund).
        if ($platformPart > 0 && $platformPart > $platformLeft) {
            throw new InvalidSplit(__('The platform\'s part of this refund (:part) is more than the platform has left (:left); pass the split of the refund.', ['part' => $platformPart, 'left' => max(0, $platformLeft)]));
        }

        return array_map(fn (string $destination, int $share) => ['destination' => $destination, 'amount' => $share], array_map('strval', array_keys($shares)), array_values($shares));
    }

    /**
     * Pro rata shares of a refund: each destination's share rounded down (capped at what it has left). The platform
     * takes the rest only up to `$platformLeft`; what it cannot take goes to the destinations, largest remainder
     * first (one minor unit each), then to whoever still has room, so the shares and the platform's part add up to
     * the refund. A refund that empties the payment takes back all each destination has left.
     *
     * @param  Collection<string, PaymentSplit>  $rows
     * @return array<string, int>
     */
    private function proRata(Collection $rows, Payment $locked, int $minor, int $platformLeft): array
    {
        $emptiesPayment = $minor === $locked->refundableMinor();
        $shares         = $room = $remainder = [];

        foreach ($rows as $destination => $row) {
            $destination = (string) $destination;
            $left        = $row->refundableMinor();

            if ($emptiesPayment) {
                $shares[$destination] = $left;
                $room[$destination]   = 0;

                continue;
            }

            if ($row->amount > intdiv(PHP_INT_MAX, max(1, $minor))) {
                throw new InvalidSplit(__('The amount is too large to divide.'));
            }

            $shares[$destination]    = min($left, intdiv($minor * $row->amount, $locked->amount));
            $remainder[$destination] = ($minor * $row->amount) % $locked->amount;
            $room[$destination]      = $left - $shares[$destination];
        }

        $excess = ($minor - array_sum($shares)) - $platformLeft; // what the platform cannot take

        if ($excess <= 0) {
            return $shares;
        }

        $order = array_keys($shares);
        usort($order, fn (string $a, string $b) => [$remainder[$b] ?? 0, $a] <=> [$remainder[$a] ?? 0, $b]);

        foreach ([1, PHP_INT_MAX] as $step) { // first one unit each by largest remainder, then fill whoever has room
            foreach ($order as $destination) {
                $give = min($step, $room[$destination], $excess);
                $shares[$destination] += $give;
                $room[$destination] -= $give;
                $excess             -= $give;

                if ($excess === 0) {
                    return $shares;
                }
            }
        }

        return $shares; // still short: the platform part check refuses it
    }
}
