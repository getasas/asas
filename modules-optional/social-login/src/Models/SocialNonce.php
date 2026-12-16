<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Models;

use Illuminate\Database\Eloquent\Model;

/** A nonce waiting to be used, or a token already used. Only hashes are stored. */
class SocialNonce extends Model
{
    public const SIGN_IN = 'signin';

    public const LINK = 'link';

    public const SPENT = 'spent';

    public $timestamps = false;

    protected $table = 'social_nonces';

    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime'];
}
