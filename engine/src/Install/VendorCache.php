<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\KitException;

/**
 * The vendor cache of `kit new`: a copy of backend/vendor built from one composer.json and composer.lock, kept in the
 * user's own cache folder (never inside the kit folder: Composer replaces that at every update). A cache problem never
 * fails an install: reading and saving report it as text and the install goes on without the cache.
 */
final class VendorCache
{
    /** @param  string|null  $root  the cache folder; null when none could be found */
    public function __construct(private readonly ?string $root)
    {
    }

    /**
     * KIT_CACHE when set; else %LOCALAPPDATA%\Asas\cache on Windows, $XDG_CACHE_HOME/asas (only when it is an
     * absolute path) or ~/.cache/asas elsewhere. Null when the system gives no base folder.
     *
     * @param  array<string,string>|null  $env  getenv()
     */
    public static function defaultRoot(?array $env = null, string $osFamily = PHP_OS_FAMILY): ?string
    {
        $env ??= getenv() ?: [];
        $get = static function (string $name) use ($env): string {
            foreach ($env as $key => $value) {
                if (strcasecmp((string) $key, $name) === 0 && is_string($value)) {
                    return $value;
                }
            }

            return '';
        };

        if ($get('KIT_CACHE') !== '') {
            $root = rtrim($get('KIT_CACHE'), '\\/');

            return $root === '' ? null : ($osFamily === 'Windows' ? str_replace('/', '\\', $root) : $root);
        }
        if ($osFamily === 'Windows') {
            $base = $get('LOCALAPPDATA') !== '' ? $get('LOCALAPPDATA') : ($get('USERPROFILE') !== '' ? $get('USERPROFILE').'\\AppData\\Local' : '');

            return rtrim($base, '\\/') === '' ? null : rtrim($base, '\\/').'\\Asas\\cache';
        }
        $xdg = $get('XDG_CACHE_HOME');
        if (str_starts_with($xdg, '/') && rtrim($xdg, '/') !== '') {
            return rtrim($xdg, '/').'/asas';
        }

        return rtrim($get('HOME'), '/') === '' ? null : rtrim($get('HOME'), '/').'/.cache/asas';
    }

    public function root(): ?string
    {
        return $this->root;
    }

    /** The key of a backend: the hashes of its composer.lock and composer.json (the same key the PowerShell installer wrote). */
    public static function keyOf(string $backend): string
    {
        return strtoupper((string) hash_file('sha256', $backend.DIRECTORY_SEPARATOR.'composer.lock')).strtoupper((string) hash_file('sha256', $backend.DIRECTORY_SEPARATOR.'composer.json'));
    }

    private function vendor(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'vendor';
    }

    private function keyFile(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'vendor.key';
    }

    /** True when the cache holds a vendor folder built for this key. Never throws. */
    public function has(string $key): bool
    {
        if ($this->root === null) {
            return false;
        }
        try {
            return is_file($this->keyFile()) && trim((string) @file_get_contents($this->keyFile())) === $key && is_file($this->vendor().DIRECTORY_SEPARATOR.'autoload.php');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Copies the cached vendor into the backend. Returns null when done, or the reason when it could not be copied (the
     * half-copied vendor folder is removed). Cancelled still goes up.
     *
     * @param  callable():void|null  $tick
     */
    public function restore(string $backend, ?callable $tick = null): ?string
    {
        $target = $backend.DIRECTORY_SEPARATOR.'vendor';
        try {
            Fs::copyTree($this->vendor(), $target, [], [], [], $tick);

            return null;
        } catch (KitException $e) {
            try {
                if (file_exists($target)) {
                    Fs::removeTree($target);
                }
            } catch (KitException) {
                // composer install goes on over what is left
            }

            return $e->getMessage();
        }
    }

    /**
     * Saves the backend's vendor folder. Returns null when saved, or the reason when it was not (no folder, not
     * writable, full disk). Cancelled still goes up.
     *
     * @param  callable():void|null  $tick
     */
    public function save(string $backend, string $key, ?callable $tick = null): ?string
    {
        if ($this->root === null) {
            return 'no cache folder was found (set KIT_CACHE to one)';
        }
        try {
            Fs::mkdir($this->root);
            // The key goes first: a save that stops halfway must never leave a key that matches half a vendor folder.
            if (is_file($this->keyFile()) && ! @unlink($this->keyFile())) {
                throw new KitException('Cannot delete '.$this->keyFile());
            }
            if (file_exists($this->vendor())) {
                Fs::removeTree($this->vendor());
            }
            Fs::copyTree($backend.DIRECTORY_SEPARATOR.'vendor', $this->vendor(), [], [], [], $tick);
            if (@file_put_contents($this->keyFile(), $key."\r\n") === false) {
                throw new KitException('Cannot write '.$this->keyFile());
            }

            return null;
        } catch (KitException $e) {
            return $e->getMessage();
        }
    }
}
