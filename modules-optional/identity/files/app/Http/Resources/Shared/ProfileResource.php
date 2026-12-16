<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared;

use App\Enums\UserType;
use App\Support\EnumLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;
use Modules\Geo\Models\Country;

/**
 * Shared profile resource — used for profile show/update responses.
 *
 * Returns the same core user shape as LoginResource but without
 * token/verification_token fields. Used by both admin and client profile.
 *
 * @package App\Http\Resources\Shared
 */
class ProfileResource extends JsonResource
{
    # ── Transform ─────────────────────────────────────────────────────────────

    /**
     * Transform the resource into a profile payload.
     *
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $country = $this->resolveCountryPayload();

        return [
            'id'           => $this->id,
            'role'         => $this->role ? $this->role->only(['id', 'name']) : null,
            'name'         => $this->full_name,
            'email'        => $this->email,
            'phone_code'   => $this->phone_code,
            'phone'        => $this->phone,
            'country'      => $country,
            'image'        => $this->image ?? $this->getDefaultImage(),
            'gender'       => $this->gender,
            'birth_date'   => $this->birth_date,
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
        ];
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

        $cacheKey = "profile_resource_country_{$phoneCode}_".app()->getLocale();

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($phoneCode) {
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
     * Get default user image placeholder.
     *
     * @return string|null
     */
    private function getDefaultImage(): ?string
    {
        return null;
    }
}
