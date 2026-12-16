<?php

declare(strict_types=1);

namespace Modules\Providers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderMember extends Model
{
    public const OWNER = 'owner';

    public const MANAGER = 'manager';

    public const STAFF = 'staff';

    public const ROLES = [self::OWNER, self::MANAGER, self::STAFF];

    protected $guarded = ['*'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOwner(): bool
    {
        return $this->role === self::OWNER;
    }
}
