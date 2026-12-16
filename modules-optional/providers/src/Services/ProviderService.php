<?php

declare(strict_types=1);

namespace Modules\Providers\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Events\ProviderStatusChanged;
use Modules\Providers\Exceptions\ProviderConflict;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;

/**
 * Becoming a provider, changing its profile (some fields through approvals) and its status.
 * Who may call each method is decided by the routes (provider.can / rbac.auto), not here.
 */
class ProviderService
{
    public function __construct(private readonly Approvals $approvals, private readonly ProviderMoneySeam $seam) {}

    /**
     * A client applies: the provider starts `pending` with the client as owner, and a request to make it `active`
     * waits for an admin in approvals.
     *
     * @param  array<string, mixed>  $profile  keys from config providers.profile_fields
     */
    public function apply(User $user, array $profile): Provider
    {
        return DB::transaction(function () use ($user, $profile): Provider {
            $provider = Provider::query()->forceCreate($this->only($profile) + ['status' => Provider::PENDING]);

            ProviderMember::query()->forceCreate(['provider_id' => $provider->getKey(), 'user_id' => $user->getKey(), 'role' => ProviderMember::OWNER]);

            $this->approvals->submit($provider, ['status' => Provider::ACTIVE], $user);

            return $provider;
        });
    }

    /** After a rejection the owner fixed the profile and asks again. Refused while a request still waits (409). */
    public function resubmit(Provider $provider, User $by): ApprovalRequest
    {
        if ($provider->status !== Provider::PENDING) {
            throw new ProviderConflict('PROVIDER_NOT_PENDING', __('Only a pending application can be submitted again.'));
        }

        return $this->approvals->submit($provider, ['status' => Provider::ACTIVE], $by);
    }

    /**
     * Free fields apply at once; fields in providers.approval_fields wait for an admin once the provider is active.
     * A pending provider's whole profile applies at once (the application itself is what the admin reviews).
     *
     * @param  array<string, mixed>  $data  keys from config providers.profile_fields
     * @return array{applied: list<string>, pending: ?ApprovalRequest}
     */
    public function updateProfile(Provider $provider, User $by, array $data): array
    {
        $data      = $this->only($data);
        $gated     = $provider->status === Provider::PENDING ? [] : array_intersect_key($data, array_flip((array) config('providers.approval_fields')));
        $immediate = array_diff_key($data, $gated);

        return DB::transaction(function () use ($provider, $by, $gated, $immediate): array {
            $pending = $gated === [] ? null : $this->approvals->submit($provider, $gated, $by); // throws ApprovalPending (409) first

            if ($immediate !== []) {
                $provider->forceFill($immediate)->save();
            }

            return ['applied' => array_keys($immediate), 'pending' => $pending];
        });
    }

    /**
     * Payout and bank details always wait for approval; the request holds only the encrypted value.
     *
     * @param  array{iban: string, account_name: string, bank_name?: string|null}  $details
     */
    public function requestBankChange(Provider $provider, User $by, array $details): ApprovalRequest
    {
        return $this->approvals->submit($provider, [Provider::BANK_FIELD => Provider::encryptBank($details)], $by);
    }

    public function suspend(Provider $provider): Provider
    {
        return $this->moveTo($provider, Provider::SUSPENDED, [Provider::ACTIVE]);
    }

    public function reactivate(Provider $provider): Provider
    {
        return $this->moveTo($provider, Provider::ACTIVE, [Provider::SUSPENDED]);
    }

    /** Final: a closed provider is not reopened (apply again as a new provider). */
    public function close(Provider $provider): Provider
    {
        return DB::transaction(function () use ($provider): Provider {
            $closed = $this->moveTo($provider, Provider::CLOSED, [Provider::PENDING, Provider::ACTIVE, Provider::SUSPENDED]);

            // A request still waiting (the application, a profile or bank change) is closed with the provider.
            $waiting = $closed->pendingApproval()->first();

            if ($waiting !== null) {
                $this->approvals->reject($waiting, __('The provider was closed.'));
            }

            return $closed;
        });
    }

    /** Admin only: the gateway's id for split payouts (it redirects money, so a provider cannot set it). */
    public function setGatewayDestination(Provider $provider, ?string $destinationId): Provider
    {
        return DB::transaction(function () use ($provider, $destinationId): Provider {
            if ($destinationId !== null && $destinationId !== '') {
                $taken = Provider::query()->where('gateway_destination_id', $destinationId)->where('status', '!=', Provider::CLOSED)
                    ->whereKeyNot($provider->getKey())->lockForUpdate()->exists();

                if ($taken) {
                    throw new ProviderConflict('PROVIDER_DESTINATION_TAKEN', __('Another provider already uses this gateway destination.'));
                }

                $this->seam->assertDestinationFree($provider, $destinationId);
            }

            $provider->forceFill(['gateway_destination_id' => $destinationId])->save();
            $this->seam->linkDestination($provider, $destinationId);

            return $provider;
        });
    }

    /** @param  list<string>  $from */
    private function moveTo(Provider $provider, string $to, array $from): Provider
    {
        return DB::transaction(function () use ($provider, $to, $from): Provider {
            $locked = Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, $from, true)) {
                throw new ProviderConflict('PROVIDER_STATUS_CONFLICT', __('A :status provider cannot become :to.', ['status' => $locked->status, 'to' => $to]));
            }

            $previous = $locked->status;
            $locked->forceFill(['status' => $to, 'closed_at' => $to === Provider::CLOSED ? now() : $locked->closed_at])->save();
            event(new ProviderStatusChanged($locked, $previous, $to));

            return $locked;
        });
    }

    /** @param  array<string, mixed>  $data */
    private function only(array $data): array
    {
        return array_intersect_key($data, array_flip((array) config('providers.profile_fields')));
    }
}
