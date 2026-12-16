<?php

declare(strict_types=1);

namespace Modules\Offers\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Approvals\Concerns\RequiresApproval;
use Modules\Approvals\Contracts\Approvable;
use Modules\Offers\Exceptions\OfferException;
use Modules\Providers\Models\Provider;

/**
 * A provider's discount on some of its bookable services for a period. `status` is the admin's gate (pending until
 * approved), `is_active` is the provider's own switch. Approving writes `status` through the approvals module.
 */
class Offer extends Model implements Approvable
{
    use RequiresApproval, SoftDeletes;

    public const PERCENT = 'percent';

    public const FIXED = 'fixed';

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const REJECTED = 'rejected';

    public const DISABLED = 'disabled';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'starts_at'    => 'datetime',
            'ends_at'      => 'datetime',
            'is_active'    => 'boolean',
            'percent_bp'   => 'integer',
            'amount_minor' => 'integer',
            'max_uses'     => 'integer',
        ];
    }

    public function approvableFields(): array
    {
        return ['status'];
    }

    /** @param  array<string, mixed>  $values */
    public function applyApproved(array $values): void
    {
        if (($values['status'] ?? null) === self::ACTIVE && ! $this->services()->exists()) {
            throw OfferException::noServices(); // inside the approval's transaction: nothing is written
        }

        $this->forceFill($values + ['reject_reason' => null])->save();
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(OfferService::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(OfferRedemption::class);
    }

    /** Offers the admin approved, the provider keeps on, and whose period covers $now. */
    public function scopeLive(Builder $query, CarbonInterface $now): Builder
    {
        return $query->where('status', self::ACTIVE)->where('is_active', true)->where('starts_at', '<=', $now)->where('ends_at', '>', $now);
    }

    public function isLive(CarbonInterface $now): bool
    {
        return $this->deleted_at === null && $this->status === self::ACTIVE && $this->is_active && $this->starts_at <= $now && $this->ends_at > $now;
    }

    /** Uses taken now: bookings that hold the offer and were not cancelled or rejected. */
    public function openUses(): int
    {
        return $this->redemptions()->whereNull('released_at')->count();
    }

    /**
     * What this offer takes off one service line: an integer in minor units, never more than the line's price and
     * never more than `offers.max_discount_percent` of it. Percent rounds half up on the line.
     */
    public function discountFor(int $listMinor): int
    {
        if ($listMinor <= 0) {
            return 0;
        }

        $raw = $this->discount_type === self::PERCENT
            ? intdiv($listMinor * (int) $this->percent_bp + 5000, 10000)
            : (int) $this->amount_minor;

        $cap = intdiv($listMinor * (int) config('offers.max_discount_percent', 70), 100);

        return max(0, min($raw, $listMinor, $cap));
    }

    /** "12.5" for 1250 hundredths; null for a fixed offer. */
    public function percentString(): ?string
    {
        if ($this->discount_type !== self::PERCENT) {
            return null;
        }

        $bp = (int) $this->percent_bp;

        return $bp % 100 === 0 ? (string) intdiv($bp, 100) : rtrim(number_format($bp / 100, 2, '.', ''), '0');
    }
}
