<?php

declare(strict_types=1);

namespace Modules\Sliders\Models;

use App\Contracts\Cache\SmartCacheInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Media\Traits\HasMedia;

/** A banner. `status` is the approval gate of a provider's banner; the admin's own are always `active`. */
class Slider extends Model
{
    use HasMedia;

    public const ALL = 'all';

    public const GUESTS = 'guests';

    public const CLIENTS = 'clients';

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const REJECTED = 'rejected';

    protected $table = 'sliders';

    protected $guarded = [];

    protected array $media_keys = [
        'image' => [
            'multiple' => false,
            'max_width' => 1920,
            'max_height' => 800,
            'max_size_kb' => 5120,
            'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            'placeholder' => 'https://ui-avatars.com/api/?name=S&background=e0e7ff&color=4f46e5&size=400',
        ],
        // A provider's new image while it waits for approval: never shown, and not an orphan upload.
        'pending_image' => [
            'multiple' => false,
            'max_size_kb' => 5120,
            'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            'placeholder' => null,
        ],
    ];

    /** One alias for the slide and every subclass of it, so their images are the same rows. */
    public function getMorphClass(): string
    {
        return 'slider';
    }

    protected static function booted(): void
    {
        $changed = static fn () => self::forgetPublicList();

        static::saved($changed);
        static::deleted($changed);
    }

    /** The public list is cached; after a commit, the next request reads the table again. */
    public static function forgetPublicList(): void
    {
        DB::afterCommit(static fn () => app(SmartCacheInterface::class)->bumpVersion('sliders'));
    }

    /** A date from a request (any offset) as the database stores it: the app's timezone. */
    public static function storedDate(DateTimeInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $zone = (string) config('app.timezone', 'UTC');

        return Carbon::parse($value, $zone)->setTimezone($zone)->format('Y-m-d H:i:s');
    }

    public function setStartsAtAttribute(DateTimeInterface|string|null $value): void
    {
        $this->attributes['starts_at'] = self::storedDate($value);
    }

    public function setEndsAtAttribute(DateTimeInterface|string|null $value): void
    {
        $this->attributes['ends_at'] = self::storedDate($value);
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'target_id' => 'integer',
            'provider_id' => 'integer',
        ];
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }
}
