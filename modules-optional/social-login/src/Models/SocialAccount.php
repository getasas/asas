<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\SocialLogin\Enums\Provider;

/**
 * One provider identity of a user.
 *
 * @property int $user_id
 * @property Provider $provider
 * @property string $subject
 * @property ?string $email
 * @property ?string $client_id
 * @property ?string $refresh_token Apple only
 */
class SocialAccount extends Model
{
    protected $guarded = [];

    protected $hidden = ['subject', 'client_id', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'provider'      => Provider::class,
            'refresh_token' => 'encrypted',
            'last_used_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
