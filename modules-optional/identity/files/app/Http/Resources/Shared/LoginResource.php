<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared;

use App\Enums\UserType;
use App\Support\Auth\UserTypes;
use App\Support\EnumLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;
use Modules\Geo\Models\Country;

/**
 * Shared login/auth resource — single source of truth for user payload.
 *
 * Used consistently across admin login, client login, verify, and register
 * responses to guarantee every consumer receives the same user structure.
 * Includes token and permissions when set on the model.
 *
 * @package App\Http\Resources\Shared
 */
class LoginResource extends JsonResource
{
    # ── Cache ─────────────────────────────────────────────────────────────────

    /** @var array In-memory cache for country lookups within a single request */
    private static array $countryPayloadCache = [];

    # ── Transform ─────────────────────────────────────────────────────────────

    /**
     * Transform the resource into a consistent user payload.
     *
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $country     = $this->resolveCountryPayload();
        $permissions = ! in_array($this->user_type, [UserType::CLIENT->value, UserType::GUEST->value, ...UserTypes::app()], true)
            ? $this->resolvePermissionsPayload()
            : null;

        return [
            'id'           => $this->id,
            'name'         => $this->full_name,
            'email'        => $this->email,
            'phone_code'   => $this->phone_code,
            'phone'        => $this->phone,
            'country'      => $country,
            'image'        => $this->image ?? $this->getDefaultImage(),
            'user_type'    => EnumLabel::from($this->user_type, UserType::class),
            'is_active'    => (bool) $this->is_active,
            'is_verified'  => (bool) ($this->email_verified_at || $this->phone_verified_at),
            'is_banned'    => (bool) $this->is_ban,
            'is_suspended' => ($this->role && ! $this->role->is_active),
            'settings'     => [
                'locale'              => $this->locale ?? config('app.locale'),
                'allow_notifications' => (bool) ($this->allow_notifications ?? true),
            ],
            'location' => [
                'lat' => (float) ($this->lat ?? 0),
                'lng' => (float) ($this->lng ?? 0),
            ],
        ] + [
            'token'              => $this->token              ?? null,
            'verification_token' => $this->verification_token ?? null,
        ]
        + ($permissions !== null ? ['permissions' => $permissions] : []);
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Resolve country payload from user's phone_code.
     *
     * @return array|null
     */
    private function resolveCountryPayload(): ?array
    {
        # Countries belong to the optional geo module; without it the payload is null.
        if (! class_exists(Country::class)) {
            return null;
        }

        $phoneCode = trim((string) ($this->phone_code ?? ''));
        if ($phoneCode === '') {
            return null;
        }

        if (array_key_exists($phoneCode, self::$countryPayloadCache)) {
            return self::$countryPayloadCache[$phoneCode];
        }

        $cacheKey = "login_resource_country_{$phoneCode}_".app()->getLocale();

        return self::$countryPayloadCache[$phoneCode] = Cache::remember($cacheKey, now()->addMinutes(30), function () use ($phoneCode) {
            $country = Country::query()
                ->with(['translations', 'media'])
                ->where('phone_code', $phoneCode)
                ->first();

            if (! $country) {
                return null;
            }

            return [
                'id'                    => $country->id,
                'name'                  => $country->name,
                'code'                  => $country->phone_code,
                'flag'                  => $country->flag ?? $country->flag_url ?? null,
                'phone_length'          => $country->phone_length,
                'phone_starting_number' => $country->phone_starting_number,
            ];
        });
    }

    /**
     * Resolve permissions payload for admin users.
     *
     * @return array
     */
    private function resolvePermissionsPayload(): array
    {
        # TODO: Enable grouped permissions when RBAC is fully seeded
        return [];
    }

    /**
     * Get default user image placeholder.
     *
     * @return string|null
     */
    private function getDefaultImage(): ?string
    {
        return null;
    }
}
