<?php

declare(strict_types=1);

namespace Kit\Catalog;

/**
 * The "one number per module" check of `kit catalog --lint`: module.json is where a module's version lives (what
 * `kit catalog`, the web page and `kit status` show) and a package module's composer.json repeats it (what the Composer
 * log shows). The two drifted until 2026-12-16, so a user saw two numbers for one module.
 *
 *   L_VERSION   a package module of modules-optional/ has a composer.json whose "version" is missing or is not the
 *               version of its module.json
 *
 * Copy-in modules have no composer.json and are not checked.
 */
final class VersionLint
{
    public function __construct(private readonly string $kitRoot) {}

    /** @return list<string> one line per problem: "L_VERSION  <what is wrong>" */
    public function run(): array
    {
        $problems = [];
        $optional = $this->kitRoot.'/modules-optional';
        foreach ([...(glob($optional.'/*/module.json') ?: []), ...(glob($optional.'/*/*/module.json') ?: [])] as $manifest) {
            $dir = dirname($manifest);
            $composer = $dir.'/composer.json';
            $module = json_decode((string) file_get_contents($manifest), true);
            if (! is_array($module) || ! is_file($composer)) {
                continue;
            }
            $name = is_string($module['name'] ?? null) ? $module['name'] : basename($dir);
            $want = is_string($module['version'] ?? null) ? $module['version'] : null;
            $json = json_decode((string) file_get_contents($composer), true);
            $have = is_array($json) && is_string($json['version'] ?? null) ? $json['version'] : null;
            $where = str_replace('\\', '/', substr($composer, strlen(rtrim(str_replace('\\', '/', $this->kitRoot), '/')) + 1));
            if ($want === null) {
                $problems[] = "L_VERSION  $name: module.json has no \"version\" (composer.json is $where)";
            } elseif ($have === null) {
                $problems[] = "L_VERSION  $name: $where has no \"version\"; set it to $want, the version of module.json";
            } elseif ($have !== $want) {
                $problems[] = "L_VERSION  $name: $where says $have but module.json says $want. Set composer.json to $want";
            }
        }

        return $problems;
    }
}
