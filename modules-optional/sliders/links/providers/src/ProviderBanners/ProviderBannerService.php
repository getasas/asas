<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Approvals\Approvals;
use Modules\Approvals\Exceptions\ApprovalPending;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Models\Provider;
use Modules\Sliders\Models\Slider;

/**
 * A provider's banners. The provider chooses the texts, the image, a target of its own and the dates; the admin
 * chooses placement, audience and order, and `is_active` is the admin's takedown.
 */
class ProviderBannerService
{
    public function __construct(private readonly Approvals $approvals) {}

    /** @param  array<string, mixed>  $data  validated fields of ProviderBanner::FIELDS */
    public function create(Provider $provider, array $data, ?User $by): ProviderBanner
    {
        return DB::transaction(function () use ($provider, $data, $by): ProviderBanner {
            $this->assertRoom($provider);

            $banner = new ProviderBanner;
            $banner->forceFill($this->only($data) + ['provider_id' => $provider->getKey(), 'status' => Slider::PENDING])->save();
            $this->approvals->submit($banner, ['status' => Slider::ACTIVE], $by);

            return $banner->refresh();
        });
    }

    /**
     * A live banner: the change waits and the banner stays as it is. A rejected one: changed and sent again.
     *
     * @param  array<string, mixed>  $data  only the fields that were sent
     *
     * @throws ApprovalPending while a request waits
     */
    public function update(Provider $provider, ProviderBanner $banner, array $data, ?User $by): ProviderBanner
    {
        return DB::transaction(function () use ($provider, $banner, $data, $by): ProviderBanner {
            $locked = ProviderBanner::query()->whereKey($banner->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->pendingApproval()->exists()) {
                throw new ApprovalPending;
            }

            $data = $this->only($data);

            if ($locked->status !== Slider::ACTIVE) {
                $this->assertRoom($provider);
                $locked->forceFill($data + ['status' => Slider::PENDING, 'reject_reason' => null])->save();
                $this->approvals->submit($locked, ['status' => Slider::ACTIVE], $by);

                return $locked->refresh();
            }

            $proposed = $this->changes($locked, $data);

            if ($proposed === []) {
                return $locked->refresh();
            }

            $this->assertRoom($provider);

            if (isset($proposed['image'])) {
                $locked->attachMediaByHash($proposed['image'], 'pending_image');
            }

            $locked->forceFill(['reject_reason' => null])->save();
            $this->approvals->submit($locked, $proposed, $by);

            return $locked->refresh();
        });
    }

    public function delete(ProviderBanner $banner): void
    {
        DB::transaction(fn () => $banner->delete());
    }

    /** Closes the waiting request of a banner that is being deleted. */
    public function withdraw(Slider $banner): void
    {
        $waiting = ApprovalRequest::query()->where('approvable_type', 'slider')->where('approvable_id', $banner->getKey())
            ->where('status', ApprovalRequest::PENDING)->first();

        if ($waiting !== null) {
            $this->approvals->reject($waiting, __('The banner was deleted.'));
        }
    }

    /** Takes the provider's row lock, so two requests at once cannot both take the last place. */
    private function assertRoom(Provider $provider): void
    {
        Provider::query()->whereKey($provider->getKey())->lockForUpdate()->first();

        $cap = (int) config('sliders.provider_pending_cap', 5);
        $waiting = ApprovalRequest::query()->where('approvable_type', 'slider')->where('status', ApprovalRequest::PENDING)
            ->whereIn('approvable_id', Slider::query()->where('provider_id', $provider->getKey())->select('id'))
            ->count();

        if ($waiting >= $cap) {
            throw BannerException::tooManyWaiting($cap);
        }
    }

    /**
     * The values that differ from the live banner, as they are stored.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function changes(ProviderBanner $banner, array $data): array
    {
        $changes = [];

        foreach ($data as $field => $value) {
            if ($field === 'image') {
                if ($value !== null && ! $banner->media()->where('collection', 'image')->where('hash', $value)->exists()) {
                    $changes[$field] = $value;
                }

                continue;
            }

            if ($field === 'starts_at' || $field === 'ends_at') {
                $value = Slider::storedDate($value);
            }

            if ((string) $value !== (string) $banner->getRawOriginal($field)) {
                $changes[$field] = $value;
            }
        }

        return $changes;
    }

    /** @return array<string, mixed> */
    private function only(array $data): array
    {
        return array_intersect_key($data, array_flip(ProviderBanner::FIELDS));
    }
}
