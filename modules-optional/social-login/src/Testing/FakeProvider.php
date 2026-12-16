<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Testing;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;

/** A provider's signing key made for one test run: it signs ID tokens and publishes its public half as a JWKS. */
final class FakeProvider
{
    private function __construct(
        public readonly string $kid,
        private readonly OpenSSLAsymmetricKey $key,
        private readonly string $pem,
    ) {}

    public static function make(string $kid): self
    {
        [$key, $pem] = self::keyPair(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        return new self($kid, $key, $pem);
    }

    /** An EC P-256 private key in PEM: what an Apple .p8 file holds. */
    public static function appleKeyPem(): string
    {
        return self::keyPair(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])[1];
    }

    /** @param  array<string, mixed>  $claims */
    public function sign(array $claims, string $alg = 'RS256', ?string $kid = null): string
    {
        return JWT::encode($claims, $this->pem, $alg, $kid ?? $this->kid);
    }

    /** @return array<string, string> */
    public function jwk(): array
    {
        $details = openssl_pkey_get_details($this->key) ?: throw new RuntimeException('No key details.');

        return [
            'kty' => 'RSA',
            'kid' => $this->kid,
            'alg' => 'RS256',
            'use' => 'sig',
            'n'   => JWT::urlsafeB64Encode($details['rsa']['n']),
            'e'   => JWT::urlsafeB64Encode($details['rsa']['e']),
        ];
    }

    public function publicPem(): string
    {
        return (openssl_pkey_get_details($this->key) ?: throw new RuntimeException('No key details.'))['key'];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{OpenSSLAsymmetricKey, string}
     */
    private static function keyPair(array $options): array
    {
        # PHP on Windows finds no openssl.cnf by itself; a two-line one is enough to make a key.
        $config = (string) tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n");

        try {
            $key = openssl_pkey_new($options + ['config' => $config]);

            if ($key === false || ! openssl_pkey_export($key, $pem, null, ['config' => $config])) {
                throw new RuntimeException('A test key could not be made: '.openssl_error_string());
            }

            return [$key, $pem];
        } finally {
            @unlink($config);
        }
    }
}
