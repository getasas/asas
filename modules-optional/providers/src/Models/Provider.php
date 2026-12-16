<?php

declare(strict_types=1);

namespace Modules\Providers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Modules\Approvals\Concerns\RequiresApproval;
use Modules\Approvals\Contracts\Approvable;
use Modules\Approvals\Contracts\PresentsApproval;
use Modules\Media\Traits\HasMedia;
use Modules\Providers\Exceptions\ProviderConflict;

/**
 * A business that sells through the platform. Its profile changes go through approvals; the bank details are
 * encrypted at rest (also inside the approval request, which holds the ciphertext).
 */
class Provider extends Model implements Approvable, PresentsApproval
{
    use HasMedia, RequiresApproval {
        applyApproved as private applyApprovedValues;
    }

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const SUSPENDED = 'suspended';

    public const CLOSED = 'closed';

    public const BANK_FIELD = 'bank_details';

    protected $guarded = ['*'];

    protected $hidden = ['bank_details'];

    protected array $media_keys = [
        'logo' => [
            'multiple'    => false,
            'max_width'   => 800,
            'max_height'  => 800,
            'max_size_kb' => 2048,
            'extensions'  => ['jpg', 'jpeg', 'png', 'webp'],
            'placeholder' => null,
        ],
    ];

    protected function casts(): array
    {
        return [
            'approved_at'     => 'datetime',
            'closed_at'       => 'datetime',
            'debt_alerted_at' => 'datetime',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProviderMember::class);
    }

    public function invites(): HasMany
    {
        return $this->hasMany(ProviderInvite::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** @return array{iban?: string, account_name?: string, bank_name?: string}|null */
    public function bankDetails(): ?array
    {
        return $this->decryptBank($this->getRawOriginal(self::BANK_FIELD));
    }

    /** @param  array<string, mixed>  $details */
    public static function encryptBank(array $details): string
    {
        return Crypt::encryptString(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function decryptBank(?string $cipher): ?array
    {
        if ($cipher === null || $cipher === '') {
            return null;
        }

        return json_decode(Crypt::decryptString($cipher), true, 512, JSON_THROW_ON_ERROR);
    }

    # ## Approvable ###
    public function approvableFields(): array
    {
        return array_values(array_unique(array_merge((array) config('providers.approval_fields'), [self::BANK_FIELD, 'status'])));
    }

    /** @param  array<string, mixed>  $values  bank_details arrives as ciphertext, never as plain details */
    public function applyApproved(array $values): void
    {
        // Only an application (pending) becomes active by approval: a closed or suspended provider is never reopened this way.
        if (($values['status'] ?? null) === self::ACTIVE && $this->status !== self::PENDING) {
            throw new ProviderConflict('PROVIDER_STATUS_CONFLICT', __('Only a pending application can be approved into an active provider.'));
        }

        if (($values['status'] ?? null) === self::ACTIVE && $this->approved_at === null) {
            $values['approved_at'] = now();
        }

        $this->applyApprovedValues($values);
    }

    /** What the admin sees in the approvals inbox: the bank details readable, the rest as stored. */
    public function presentApprovalValue(string $field, mixed $value): mixed
    {
        return $field === self::BANK_FIELD && is_string($value) ? $this->decryptBank($value) : $value;
    }
}
