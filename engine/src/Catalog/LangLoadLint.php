<?php

declare(strict_types=1);

namespace Kit\Catalog;

/**
 * The "is it loaded" check of `kit catalog --lint`: a `lang` folder nothing loads is dead text. The module's Arabic
 * lines are written and checked (TranslationLint) but users still get English.
 *
 * Found in the first real project (2026-12-14): payments and wallet extended the plain ServiceProvider, so their
 * lang/ar.json was never loaded.
 *
 *   L_LANG_UNLOADED   a module has a lang folder and none of its service providers loads it
 *
 * Who loads what:
 *   a package module (modules-optional/<name>/lang, template/backend/modules/<Name>/lang)
 *       a provider under src/ that extends ModuleServiceProvider (and does not replace boot() without calling
 *       parent::boot()), or that calls loadJsonTranslationsFrom() or loadTranslationsFrom() itself
 *   a copy-in module (modules-optional/<name>/files/lang/modules/<name>)
 *       CoreServiceProvider of the shell, which loads every folder of lang/modules/ (checked once)
 */
final class LangLoadLint
{
    public function __construct(private readonly string $kitRoot) {}

    /** @return list<string> one line per problem: "L_LANG_UNLOADED  <what is wrong>" */
    public function run(): array
    {
        $problems = [];
        $backend = $this->kitRoot.'/template/backend';

        foreach (glob($backend.'/modules/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $this->checkPackage($dir, 'shell module '.basename($dir), $problems);
        }

        $optional = $this->kitRoot.'/modules-optional';
        $copyInLang = false;
        foreach ([...(glob($optional.'/*/module.json') ?: []), ...(glob($optional.'/*/*/module.json') ?: [])] as $manifest) {
            $json = json_decode((string) file_get_contents($manifest), true);
            $dir = dirname($manifest);
            $name = is_array($json) && is_string($json['name'] ?? null) ? $json['name'] : basename($dir);
            if (is_array($json) && ($json['type'] ?? '') === 'copy-in') {
                $copyInLang = $copyInLang || is_dir($dir.'/files/lang/modules');

                continue;
            }
            $this->checkPackage($dir, $name, $problems);
        }

        if ($copyInLang && ! $this->shellLoadsCopyInLang($backend.'/app/Providers/CoreServiceProvider.php')) {
            $problems[] = 'L_LANG_UNLOADED  copy-in modules bring lang/modules/<name>/ar.json but template/backend/app/Providers/CoreServiceProvider.php does not load the folders of lang/modules/ (glob(lang_path(\'modules/*\')) with loadJsonTranslationsFrom)';
        }

        return $problems;
    }

    /** @param  list<string>  $problems */
    private function checkPackage(string $dir, string $name, array &$problems): void
    {
        if (! is_dir($dir.'/lang')) {
            return;
        }

        foreach ($this->providers($dir) as $file) {
            if (self::loadsLang((string) file_get_contents($file))) {
                return;
            }
        }

        $where = str_replace('\\', '/', substr($dir, strlen(rtrim(str_replace('\\', '/', $this->kitRoot), '/')) + 1));
        $problems[] = "L_LANG_UNLOADED  $name: $where/lang is loaded by no service provider (extend ModuleServiceProvider, or call loadJsonTranslationsFrom() in boot())";
    }

    /** Does a provider's source load the module's lang folder? */
    public static function loadsLang(string $php): bool
    {
        if (preg_match('/\bload(Json)?TranslationsFrom\s*\(/', $php) === 1) {
            return true;
        }

        if (preg_match('/\bextends\s+ModuleServiceProvider\b/', $php) !== 1) {
            return false;
        }

        // A boot() of its own must call the parent's, which loads lang/.
        return preg_match('/function\s+boot\s*\(/', $php) !== 1 || preg_match('/parent::boot\s*\(/', $php) === 1;
    }

    /** @return list<string> */
    private function providers(string $dir): array
    {
        if (! is_dir($dir.'/src')) {
            return [];
        }
        $files = [];
        $walker = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir.'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($walker as $file) {
            if (str_ends_with($file->getFilename(), 'ServiceProvider.php')) {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }
        sort($files);

        return $files;
    }

    private function shellLoadsCopyInLang(string $file): bool
    {
        if (! is_file($file)) {
            return false;
        }
        $php = (string) file_get_contents($file);

        return str_contains($php, "lang_path('modules/*')") && preg_match('/\bloadJsonTranslationsFrom\s*\(/', $php) === 1;
    }
}
