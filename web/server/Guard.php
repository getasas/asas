<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Program.php';

/**
 * A refusal the page can read: an error code from web/README.md (E_PATH, E_FILE, E_EXISTS, E_JSON, E_PLAN, E_ENGINE)
 * and a plain English message.
 */
final class UiError extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}

/**
 * The checks every request passes before anything is served (web/README.md, "Security"): Host allowlist with the port,
 * loopback client, Origin when sent, the token cookie, and on POST the X-Kit-UI header, a JSON content type and the
 * body size. Pure logic: it reads the $_SERVER-style array it is given, so tests need no server.
 */
final class Guard
{
    public const MAX_BODY = 1048576;

    public const SECURITY_HEADERS = [
        'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'no-referrer',
        'Cache-Control' => 'no-store',
    ];

    public function __construct(private readonly string $token, private readonly int $port)
    {
        if (strlen($token) < 32) {
            throw new \InvalidArgumentException('The page token must be at least 32 characters.');
        }
    }

    public function port(): int
    {
        return $this->port;
    }

    public function cookieName(): string
    {
        return 'kit_ui_'.$this->port;
    }

    /** The header line the ?t=<token> login answers with. */
    public function cookieHeader(): string
    {
        return 'Set-Cookie: '.$this->cookieName().'='.$this->token.'; Path=/; HttpOnly; SameSite=Strict';
    }

    public function tokenMatches(mixed $given): bool
    {
        return is_string($given) && hash_equals($this->token, $given);
    }

    /**
     * Host, loopback and Origin: the checks that come before the token (the ?t= login passes them too).
     *
     * @param  array<string,mixed>  $server  $_SERVER-style keys: HTTP_HOST, REMOTE_ADDR, HTTP_ORIGIN
     * @return array{0:int,1:string,2:string}|null [status, code, message], or null when the request may go on
     */
    public function checkConnection(array $server): ?array
    {
        $host = $server['HTTP_HOST'] ?? null;
        if (! is_string($host) || $host === '') {
            return [403, 'E_HOST', 'The request has no Host header.'];
        }
        $allowed = ['127.0.0.1:'.$this->port, 'localhost:'.$this->port];
        if (! in_array(strtolower($host), $allowed, true)) {
            return [403, 'E_HOST', 'Host not allowed: use http://127.0.0.1:'.$this->port.'/ (the link '.Program::name().' ui printed).'];
        }
        $remote = $server['REMOTE_ADDR'] ?? null;
        if (! in_array($remote, ['127.0.0.1', '::1'], true)) {
            return [403, 'E_HOST', 'Only this computer may use '.Program::name().' ui.'];
        }
        if (array_key_exists('HTTP_ORIGIN', $server)) {
            $origin = $server['HTTP_ORIGIN'];
            $origins = ['http://127.0.0.1:'.$this->port, 'http://localhost:'.$this->port];
            if (! is_string($origin) || ! in_array(strtolower($origin), $origins, true)) {
                return [403, 'E_ORIGIN', 'Requests from another site are refused.'];
            }
        }

        return null;
    }

    /**
     * @param  array<string,mixed>  $cookies  $_COOKIE
     * @return array{0:int,1:string,2:string}|null
     */
    public function checkToken(array $cookies): ?array
    {
        $given = $cookies[$this->cookieName()] ?? null;
        if ($given === null) {
            return [403, 'E_TOKEN', 'No '.Program::name().' ui session: open the link '.Program::name().' ui printed (it holds the token).'];
        }
        if (! $this->tokenMatches($given)) {
            return [403, 'E_TOKEN', 'Wrong '.Program::name().' ui session: open the link the running '.Program::name().' ui printed.'];
        }

        return null;
    }

    /**
     * The extra checks of an API POST: the X-Kit-UI header, a JSON content type, and the declared body size.
     *
     * @param  array<string,mixed>  $server  HTTP_X_KIT_UI, CONTENT_TYPE (or HTTP_CONTENT_TYPE), CONTENT_LENGTH
     * @return array{0:int,1:string,2:string}|null
     */
    public function checkPost(array $server): ?array
    {
        if (($server['HTTP_X_KIT_UI'] ?? null) !== '1') {
            return [403, 'E_ORIGIN', 'API calls need the header X-Kit-UI: 1.'];
        }
        $type = $server['CONTENT_TYPE'] ?? $server['HTTP_CONTENT_TYPE'] ?? '';
        $mime = strtolower(trim(explode(';', is_string($type) ? $type : '')[0]));
        if ($mime !== 'application/json') {
            return [400, 'E_BODY', 'API calls need Content-Type: application/json.'];
        }
        $length = $server['CONTENT_LENGTH'] ?? null;
        if ($length !== null && $length !== '' && (! ctype_digit((string) $length) || (int) $length > self::MAX_BODY)) {
            return [400, 'E_BODY', 'The request body is over 1 MB.'];
        }

        return null;
    }

    /**
     * All the checks for a normal request (not the ?t= login): connection, token, then the POST checks.
     *
     * @return array{0:int,1:string,2:string}|null
     */
    public function check(array $server, array $cookies, string $method): ?array
    {
        return $this->checkConnection($server)
            ?? $this->checkToken($cookies)
            ?? ($method === 'POST' ? $this->checkPost($server) : null);
    }
}
