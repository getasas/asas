<?php

declare(strict_types=1);

namespace Modules\Providers\Support;

use App\Notifications\GeneralNotification;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;

/**
 * Sends an inbox notice to a provider's owners (not its managers or staff: money is the owner's business). Needs the
 * notifications module; without it nothing is sent. Never throws: an error is reported and false is returned.
 */
final class ProviderNotifier
{
    /** @param  array<string, mixed>  $meta */
    public static function owners(Provider $provider, string $message, string $scenario, array $meta = []): bool
    {
        if (! class_exists(GeneralNotification::class)) {
            return false;
        }

        try {
            $owners = ProviderMember::query()->where('provider_id', $provider->getKey())->where('role', ProviderMember::OWNER)->with('user')->get()->pluck('user')->filter();

            foreach ($owners as $user) {
                $user->notify(new GeneralNotification($message, [
                    'scenario' => $scenario,
                    'channels' => ['database'],
                    'meta'     => ['notification_type' => 'provider', 'provider_id' => $provider->getKey()] + $meta,
                ]));
            }

            return $owners->isNotEmpty();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
