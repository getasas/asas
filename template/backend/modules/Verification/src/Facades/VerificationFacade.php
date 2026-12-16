<?php

namespace Modules\Verification\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static send(string $string, mixed $login, string $token, ?string $phone_code = null, ?string $purpose = null)
 * @method static resend(string $token, ?string $target = null)
 * @method static void countSend(string $type, string $target)
 * @method static array verify(string $type, string $code, string $token, string $target, ?string $purpose = null)
 * @method static getUserByToken(mixed $token)
 * @method static delete(mixed $token)
 */
class VerificationFacade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'verification_facade';
    }
}
