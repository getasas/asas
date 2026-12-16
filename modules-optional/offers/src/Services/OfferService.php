<?php

declare(strict_types=1);

namespace Modules\Offers\Services;

use App\Models\User;
use App\Support\Money;
use App\Support\ProjectCurrency;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Bookings\Models\BookableService;
use Modules\Offers\Exceptions\OfferException;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferService as OfferServiceLink;
use Modules\Providers\Models\Provider;

/**
 * Creating and changing offers, and the admin's decisions. With `offers.approval=required` a new offer, and a change
 * to what the customer gets (discount, period, limit, services) of an approved or rejected offer, goes back to
 * "pending" and waits for an admin in approvals; name, description and the provider's own switch are free.
 */
class OfferService
{
    public function __construct(private readonly Approvals $approvals) {}

    public static function approvalRequired(): bool
    {
        return config('offers.approval', 'required') === 'required';
    }

    /**
     * @param  array<string, mixed>  $data  name_ar, name_en?, description_*?, discount_type, percent|amount, starts_at, ends_at, max_uses?, is_active?
     * @param  list<int>  $serviceIds
     */
    public function create(Provider $provider, array $data, array $serviceIds, ?User $by): Offer
    {
        $values = $this->discountValues($data);
        $this->assertPeriod($data['starts_at'], $data['ends_at']);
        $services = $this->ownServices($provider, $serviceIds);

        if ($services === []) {
            throw OfferException::noServices();
        }

        return DB::transaction(function () use ($provider, $data, $values, $services, $by): Offer {
            $offer = new Offer;
            $offer->forceFill($this->plain($data) + $values + [
                'provider_id' => $provider->getKey(),
                'status'      => self::approvalRequired() ? Offer::PENDING : Offer::ACTIVE,
            ])->save();

            $this->syncServices($offer, $services);

            if (self::approvalRequired()) {
                $this->approvals->submit($offer, ['status' => Offer::ACTIVE], $by);
            }

            return $offer->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  only the keys that change
     * @param  list<int>|null  $serviceIds  null = unchanged
     */
    public function update(Offer $offer, array $data, ?array $serviceIds, ?User $by): Offer
    {
        // A new percent or amount without a type keeps the offer's own type.
        $values   = $this->discountValues(isset($data['percent']) || isset($data['amount']) ? $data + ['discount_type' => $offer->discount_type] : $data, partial: true);
        $services = $serviceIds === null ? null : $this->ownServices($offer->provider, $serviceIds);

        if ($services === []) {
            throw OfferException::noServices();
        }

        return DB::transaction(function () use ($offer, $data, $values, $services, $by): Offer {
            // The same row lock redeem() takes: an edit and a booking never see each other half done.
            $locked = Offer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();

            $starts = $data['starts_at'] ?? $locked->starts_at;
            $ends   = $data['ends_at']   ?? $locked->ends_at;

            if (isset($data['starts_at']) || isset($data['ends_at'])) {
                $this->assertPeriod($starts, $ends);
            }

            $material = $this->changesTheDeal($locked, $values, $data, $services);
            $locked->forceFill($this->plain($data) + $values);

            $resubmit = false;

            if (self::approvalRequired() && $material && in_array($locked->status, [Offer::ACTIVE, Offer::REJECTED], true)) {
                $locked->forceFill(['status' => Offer::PENDING, 'reject_reason' => null]);
                $resubmit = true;
            }

            $locked->save();

            if ($services !== null) {
                $this->syncServices($locked, $services);
            }

            if ($resubmit) {
                $this->approvals->submit($locked, ['status' => Offer::ACTIVE], $by);
            }

            return $locked->refresh();
        });
    }

    public function delete(Offer $offer): void
    {
        DB::transaction(function () use ($offer): void {
            $waiting = $offer->pendingApproval()->first();

            if ($waiting !== null) {
                $this->approvals->reject($waiting, __('The offer was deleted.'));
            }

            Offer::query()->whereKey($offer->getKey())->first()?->delete();
        });
    }

    /** Admin: approve what waits. @throws OfferException */
    public function approve(Offer $offer, ?User $by): Offer
    {
        $this->approvals->approve($this->waiting($offer), $by);

        return $offer->refresh();
    }

    /** Admin: reject what waits, with a reason. */
    public function reject(Offer $offer, string $reason, ?User $by): Offer
    {
        $this->approvals->reject($this->waiting($offer), $reason, [], $by);

        return $offer->refresh();
    }

    /** Admin: stop an offer at once, whatever it was. The provider cannot switch it back on. */
    public function disable(Offer $offer, ?User $by): Offer
    {
        return DB::transaction(function () use ($offer, $by): Offer {
            $locked = Offer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === Offer::DISABLED) {
                throw OfferException::alreadyDisabled();
            }

            $waiting = $locked->pendingApproval()->first();

            if ($waiting !== null) {
                $this->approvals->reject($waiting, __('Disabled by the platform.'), [], $by);
            }

            $locked->forceFill(['status' => Offer::DISABLED])->save();

            return $locked->refresh();
        });
    }

    /** Admin: put a disabled offer back to work (it must still have a service). */
    public function enable(Offer $offer): Offer
    {
        if ($offer->status !== Offer::DISABLED) {
            throw OfferException::notDisabled();
        }

        if (! $offer->services()->exists()) {
            throw OfferException::noServices();
        }

        $offer->forceFill(['status' => Offer::ACTIVE, 'reject_reason' => null])->save();

        return $offer->refresh();
    }

    private function waiting(Offer $offer): ApprovalRequest
    {
        if ($offer->status !== Offer::PENDING) {
            throw OfferException::notPending();
        }

        return $offer->pendingApproval()->first() ?? throw OfferException::notPending();
    }

    /**
     * What the customer gets changed (so the admin must look again): discount, period, limit or the service list.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $services
     */
    private function changesTheDeal(Offer $offer, array $values, array $data, ?array $services): bool
    {
        foreach ($values as $key => $value) {
            if ($offer->{$key} !== $value) {
                return true;
            }
        }

        foreach (['starts_at', 'ends_at'] as $key) {
            if (isset($data[$key]) && ! $offer->{$key}->equalTo($data[$key])) {
                return true;
            }
        }

        if (array_key_exists('max_uses', $data) && $offer->max_uses !== $data['max_uses']) {
            return true;
        }

        if ($services !== null) {
            $current = $offer->services()->pluck('service_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            return $current !== collect($services)->sort()->values()->all();
        }

        return false;
    }

    /** Name, description, dates, limit and the provider's switch: the plain columns. @return array<string, mixed> */
    private function plain(array $data): array
    {
        return array_intersect_key($data, array_flip(['name_ar', 'name_en', 'description_ar', 'description_en', 'starts_at', 'ends_at', 'max_uses', 'is_active']));
    }

    /**
     * The three discount columns from the request: percent as hundredths, amount in minor units; the other is null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> empty when partial and nothing about the discount was sent
     */
    private function discountValues(array $data, bool $partial = false): array
    {
        // On an update, nothing about the discount sent means nothing to change.
        if ($partial && ! (isset($data['percent']) || isset($data['amount']) || isset($data['discount_type']))) {
            return [];
        }

        $type = $data['discount_type'] ?? null;

        if ($type === Offer::PERCENT) {
            $bp = (int) round(((float) ($data['percent'] ?? 0)) * 100);

            if ($bp < 1 || $bp > (int) config('offers.max_discount_percent', 70) * 100) {
                throw OfferException::invalidDiscount(__('A percent offer must be above 0 and at most :max%.', ['max' => config('offers.max_discount_percent', 70)]));
            }

            return ['discount_type' => Offer::PERCENT, 'percent_bp' => $bp, 'amount_minor' => null];
        }

        if ($type === Offer::FIXED) {
            $minor = Money::fromMajor((string) ($data['amount'] ?? '0'), ProjectCurrency::code())->minor;

            if ($minor < 1) {
                throw OfferException::invalidDiscount(__('A fixed offer must take off more than zero.'));
            }

            return ['discount_type' => Offer::FIXED, 'percent_bp' => null, 'amount_minor' => $minor];
        }

        throw OfferException::invalidDiscount(__('Pick a percent or a fixed discount.'));
    }

    private function assertPeriod(mixed $starts, mixed $ends): void
    {
        $starts = CarbonImmutable::parse($starts);
        $ends   = CarbonImmutable::parse($ends);

        if ($ends <= $starts || $ends <= now()) {
            throw OfferException::invalidDates();
        }
    }

    /**
     * Only this provider's own, not deleted, services.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function ownServices(Provider $provider, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        $own = BookableService::query()->where('provider_id', $provider->getKey())->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (count($own) !== count($ids)) {
            throw OfferException::invalidServices();
        }

        return $ids;
    }

    /** @param  list<int>  $ids */
    private function syncServices(Offer $offer, array $ids): void
    {
        OfferServiceLink::query()->where('offer_id', $offer->getKey())->whereNotIn('service_id', $ids)->delete();

        $have = OfferServiceLink::query()->where('offer_id', $offer->getKey())->pluck('service_id')->map(fn ($id) => (int) $id)->all();

        foreach (array_diff($ids, $have) as $id) {
            OfferServiceLink::query()->forceCreate(['offer_id' => $offer->getKey(), 'service_id' => $id]);
        }
    }
}
