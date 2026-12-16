<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Enums;

use Modules\SocialLogin\Exceptions\SocialLoginException;

enum Provider: string
{
    case Google = 'google';
    case Apple  = 'apple';

    /** The brand name: the same in every language. */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return list<string> the token audiences this project accepts */
    public function clientIds(): array
    {
        return array_values((array) config("social-login.{$this->value}.client_ids", []));
    }

    /** Chosen by the providers option. */
    public function isChosen(): bool
    {
        return in_array(config('social-login.providers'), [$this->value, 'both'], true);
    }

    /** Usable: chosen, and with at least one client id. No client id never means "accept any". */
    public function isOn(): bool
    {
        return $this->isChosen() && $this->clientIds() !== [];
    }

    public function assertOn(): void
    {
        if (! $this->isOn()) {
            throw SocialLoginException::providerOff();
        }
    }

    /** @return list<string> */
    public static function on(): array
    {
        return array_values(array_map(fn (self $p) => $p->value, array_filter(self::cases(), fn (self $p) => $p->isOn())));
    }
}
