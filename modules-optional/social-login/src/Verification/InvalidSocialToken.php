<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Verification;

use RuntimeException;

/** Why a token is not believed. For the log only: the client gets one answer for every reason. */
final class InvalidSocialToken extends RuntimeException {}
