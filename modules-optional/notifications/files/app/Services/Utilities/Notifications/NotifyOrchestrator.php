<?php

declare(strict_types=1);

namespace App\Services\Utilities\Notifications;

use App\DTO\Notifications\NotificationContext;
use App\Enums\NotificationScenario;
use App\Enums\UserType;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Support\Collection;

/**
 * Turns a scenario into notifications: who receives it and what it says.
 *
 * Minimal on purpose: database channel only. Push, mail, SMS and realtime
 * channels arrive with the notifications module.
 */
class NotifyOrchestrator
{
    public function notify(string $scenarioKey, NotificationContext $context): int
    {
        $scenario = NotificationScenario::tryFrom($scenarioKey);

        if (! $scenario) {
            log_activity('warning', ['message' => "Unknown notification scenario: {$scenarioKey}"]);

            return 0;
        }

        $recipients = $this->recipients($scenario, $context);

        foreach ($recipients as $recipient) {
            # Written in the recipient's language: the text is stored with the notification, and this job runs
            # in the language of the request that raised the scenario, not the one of the person who reads it.
            $recipient->notify(new GeneralNotification($this->message($scenario, $recipient->preferredLocale()), [
                'scenario' => $scenario->value,
                'channels' => ['database'],
                'context'  => $context->toArray(),
                'meta'     => $context->meta,
            ]));
        }

        return $recipients->count();
    }

    /**
     * @return Collection<int, User>
     */
    protected function recipients(NotificationScenario $scenario, NotificationContext $context): Collection
    {
        $admins = fn () => User::query()
            ->whereIn('user_type', [UserType::SUPER_ADMIN->value, UserType::SUPERVISOR->value])
            ->where('is_active', true)
            ->get();

        return match ($scenario) {
            NotificationScenario::USER_REGISTERED => $admins(),
        };
    }

    protected function message(NotificationScenario $scenario, string $locale): string
    {
        return match ($scenario) {
            NotificationScenario::USER_REGISTERED => __('A new user has registered', [], $locale),
        };
    }
}
