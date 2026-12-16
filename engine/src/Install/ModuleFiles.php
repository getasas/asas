<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\KitException;
use Kit\Support\Ps;

/**
 * A module's files, links, env keys and test pins in a project: port of Install-KitModuleFiles, Copy-KitNewFiles,
 * Add-KitLinks, Write-KitModuleEnv and Write-KitModuleTestPins (the PowerShell library), with the same results.
 * The regexes match ignoring case, as PowerShell's -match and -replace do; (*LF) makes ^ and $ work on LF only, as .NET.
 */
final class ModuleFiles
{
    /** A module's walk through its first use, and the name it has in .docs/modules/ after <module>. */
    public const FIRST_STEPS = 'FIRST-STEPS.md';

    public const FIRST_STEPS_SUFFIX = '-first-steps.md';

    /** Where a module's own files (and its links) land: backend/ for copy-in, backend/modules/<Studly> for a package. */
    public static function target(string $backend, string $type, string $studly): string
    {
        return $type === 'copy-in' ? $backend : $backend.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$studly;
    }

    /**
     * Puts one module's files into the project and copies its README to $docsDir/<name>.md. A module with a
     * FIRST-STEPS.md (a short walk through its first use) also gets it as $docsDir/<name>-first-steps.md.
     */
    public static function install(string $backend, ResolvedModule $module, string $docsDir, ?callable $tick = null): void
    {
        if ($module->type === 'copy-in') {
            $files = $module->dir.DIRECTORY_SEPARATOR.'files';
            if (! file_exists($files)) {
                throw new KitException("Copy-in module {$module->name} has no files\\ folder");
            }
            self::copyNew($files, $backend);
        } else {
            $target = self::target($backend, $module->type, $module->studly);
            Fs::mkdir($target);
            Fs::copyTree($module->dir, $target, ['vendor', 'node_modules', '.git'], [], [$module->dir.DIRECTORY_SEPARATOR.'links'], $tick);
        }
        $readme = $module->dir.DIRECTORY_SEPARATOR.'README.md';
        if ($docsDir !== '' && file_exists($readme)) {
            Fs::mkdir($docsDir);
            if (! @copy($readme, $docsDir.DIRECTORY_SEPARATOR.$module->name.'.md')) {
                throw new KitException("Cannot copy $readme");
            }
        }
        $steps = $module->dir.DIRECTORY_SEPARATOR.self::FIRST_STEPS;
        if ($docsDir !== '' && file_exists($steps)) {
            Fs::mkdir($docsDir);
            if (! @copy($steps, $docsDir.DIRECTORY_SEPARATOR.$module->name.self::FIRST_STEPS_SUFFIX)) {
                throw new KitException("Cannot copy $steps");
            }
        }
    }

    /** Copies every file of $source into $target; refuses, before copying anything, when a target file exists. */
    public static function copyNew(string $source, string $target): void
    {
        $source = rtrim($source, '/\\');
        $pairs = [];
        foreach (Fs::files($source) as $file) {
            $rel = ltrim(substr($file, strlen($source)), '/\\');
            $pairs[$file] = $target.DIRECTORY_SEPARATOR.$rel;
        }
        $clash = array_values(array_filter($pairs, fn ($dest) => file_exists($dest)));
        if ($clash !== []) {
            throw new KitException("Refusing to overwrite existing files:\n".implode("\n", $clash));
        }
        foreach ($pairs as $file => $dest) {
            Fs::mkdir(dirname($dest));
            if (! @copy($file, $dest)) {
                throw new KitException("Cannot copy $file to $dest");
            }
        }
    }

    /**
     * Copies the links whose two sides are installed and that are not applied yet. Returns the new link keys
     * ("<module>+<other-module>"), in the order the PowerShell installer applies them.
     *
     * @param  list<string>  $installed  module names in install order
     * @param  list<string>  $applied
     * @return list<string>
     */
    public static function links(string $backend, Catalog $catalog, array $installed, array $applied = []): array
    {
        $added = [];
        foreach ($installed as $name) {
            if (! $catalog->has($name)) {
                continue;
            }
            $linksDir = $catalog->dir($name).DIRECTORY_SEPARATOR.'links';
            if (! is_dir($linksDir)) {
                continue;
            }
            $links = array_values(array_filter(scandir($linksDir) ?: [], fn ($e) => $e !== '.' && $e !== '..' && is_dir($linksDir.DIRECTORY_SEPARATOR.$e)));
            usort($links, fn ($a, $b) => strcasecmp($a, $b) ?: strcmp($a, $b));
            foreach ($links as $link) {
                $key = "$name+$link";
                if (! Ps::contains($installed, $link) || Ps::contains($applied, $key)) {
                    continue;
                }
                $type = Catalog::type($catalog->rawInfo($name));
                self::copyNew($linksDir.DIRECTORY_SEPARATOR.$link, self::target($backend, $type, Catalog::studly($name)));
                $added[] = $key;
            }
        }

        return $added;
    }

    /**
     * Appends the module's env keys that are missing to .env and .env.example; $overrides (ENV_KEY => value, keys
     * matched ignoring case) win over the manifest defaults.
     *
     * @param  array<string,string>  $overrides
     */
    public static function env(string $backend, ResolvedModule $module, array $overrides = []): void
    {
        if ($module->env === []) {
            return;
        }
        foreach (['.env', '.env.example'] as $f) {
            $path = $backend.DIRECTORY_SEPARATOR.$f;
            if (! file_exists($path)) {
                continue;
            }
            $text = Fs::read($path);
            $lines = [];
            foreach ($module->env as $e) {
                $key = Ps::str(Ps::prop($e, 'key'));
                if (preg_match('/(*LF)^'.preg_quote($key, '/').'=/mi', $text) === 1) {
                    continue;
                }
                $value = Ps::lookup($overrides, $key) ?? Ps::str(Ps::prop($e, 'default'));
                if (Ps::truthy(Ps::prop($e, 'description'))) {
                    $lines[] = '# '.Ps::str(Ps::prop($e, 'description'));
                }
                $lines[] = "$key=$value";
            }
            if ($lines !== []) {
                $block = "\r\n# --- module: {$module->name} ---\r\n".implode("\r\n", $lines)."\r\n";
                Fs::write($path, self::trimEnd($text).$block);
            }
        }
    }

    /** Pins the module's option envs to their defaults in phpunit.xml and phpunit.mysql.xml (force="true"). */
    public static function testPins(string $backend, ResolvedModule $module): void
    {
        if ($module->options === []) {
            return;
        }
        foreach (['phpunit.xml', 'phpunit.mysql.xml'] as $file) {
            $path = $backend.DIRECTORY_SEPARATOR.$file;
            if (! file_exists($path)) {
                continue;
            }
            $text = Fs::read($path);
            $pinned = self::pinText($text, $module->name, $module->options);
            if ($pinned !== $text) {
                Fs::write($path, $pinned);
            }
        }
    }

    /**
     * The text of a phpunit file with the option envs of one module pinned (the ones it does not name yet). The
     * same text testPins() writes; `kit add` and `kit update` use it for a phpunit file a piece installs later.
     *
     * @param  list<\stdClass>  $options  the module's options (module.json)
     */
    public static function pinText(string $text, string $name, array $options): string
    {
        $lines = [];
        foreach ($options as $o) {
            $env = Ps::prop($o, 'env');
            if (! Ps::truthy($env)) {
                continue;
            }
            if (preg_match('/name="'.preg_quote(Ps::str($env), '/').'"/i', $text) === 1) {
                continue;
            }
            $lines[] = '        <env name="'.Ps::str($env).'" value="'.self::xmlEscape(Ps::str(Ps::prop($o, 'default'))).'" force="true"/>';
        }
        if ($lines === []) {
            return $text;
        }
        $nl = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $block = "        <!-- option envs of module {$name}, pinned to their defaults (tests set other values with config()) -->".$nl.implode($nl, $lines).$nl;

        return (string) preg_replace_callback('/(*LF)^(\s*)<\/php>/mi', fn ($m) => $block.$m[1].'</php>', $text);
    }

    /** [Security.SecurityElement]::Escape */
    public static function xmlEscape(string $s): string
    {
        return strtr($s, ['<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&apos;', '&' => '&amp;']);
    }

    /** .NET String.TrimEnd(): every trailing white-space character. */
    public static function trimEnd(string $s): string
    {
        return preg_replace('/[\s\x{85}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]+$/u', '', $s) ?? rtrim($s, " \t\n\r\x0B\f");
    }
}
