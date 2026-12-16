<?php

declare(strict_types=1);

namespace Kit\Plan;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\Program;
use Kit\Support\Ps;

/** Port of Resolve-KitOptions and Get-KitOptionWarnings (the PowerShell library). */
final class Options
{
    /**
     * Effective option values for the resolved modules: defaults, then $requested (id => value) on top.
     *
     * @param  list<ResolvedModule>  $modules
     * @param  array<string,string>  $requested
     * @return array{values: array<string,string>, env: array<string,string>, errors: list<string>}
     */
    public static function resolve(array $modules, array $requested = []): array
    {
        $values = [];
        $env = [];
        $errors = [];
        $known = [];
        foreach ($modules as $m) {
            $known[mb_strtolower($m->name)] = $m;
            foreach ($m->options as $o) {
                $values["{$m->name}.".Ps::str($o->key)] = Ps::str($o->default);
                if (Ps::truthy($o->env ?? null)) { // a piece's option has no env key
                    $env[Ps::str($o->env)] = Ps::str($o->default);
                }
            }
        }

        foreach (Ps::sort(array_map('strval', array_keys($requested))) as $id) {
            $parts = preg_split('/\./', $id);
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                $errors[] = "option '$id' must look like module.key";
                continue;
            }
            [$module, $key] = $parts;
            if (! isset($known[mb_strtolower($module)])) {
                $errors[] = "option '$id': module '$module' is not being installed";
                continue;
            }
            $m = $known[mb_strtolower($module)];
            $matches = array_values(array_filter($m->options, fn ($o) => Ps::eq($o->key, $key)));
            if ($matches === []) {
                $ids = array_map(fn ($o) => "$module.".Ps::str($o->key), $m->options);
                $errors[] = "option '$id' does not exist. Options of $module: ".($ids ? implode(', ', $ids) : 'none');
                continue;
            }
            $option = $matches[0];
            $value = (string) $requested[$id];
            if (Catalog::optionType($option) === 'text') {
                if (preg_match('/'.str_replace('/', '\\/', Ps::str($option->pattern ?? null)).'/', $value) !== 1) {
                    $errors[] = "option '$id' cannot be '$value'. It must match ".Ps::str($option->pattern ?? null);
                    continue;
                }
            } elseif (! Ps::contains(Ps::list($option->choices), $value)) {
                $errors[] = "option '$id' cannot be '$value'. Choices: ".implode(', ', array_map(fn ($c) => Ps::str($c), Ps::list($option->choices)));
                continue;
            }
            // As an ordered PowerShell dictionary does, the id takes the spelling it was requested with, in its place.
            $canonical = mb_strtolower("{$m->name}.".Ps::str($option->key));
            $rekeyed = [];
            foreach ($values as $k => $v) {
                $rekeyed[mb_strtolower((string) $k) === $canonical ? $id : $k] = mb_strtolower((string) $k) === $canonical ? $value : $v;
            }
            $values = $rekeyed;
            if (Ps::truthy($option->env ?? null)) {
                $env[Ps::str($option->env)] = $value;
            }
        }

        foreach ($values as $id => $value) {
            if (mb_strtolower((string) $id) === 'identity.user-types') {
                $errors = [...$errors, ...self::userTypeErrors((string) $id, $value, isset($known['admin']), isset($known['identity']))];
            }
        }

        return ['values' => $values, 'env' => $env, 'errors' => $errors];
    }

    /** Names an extra user type cannot take: the same list as identity's App\Support\Auth\UserTypes::RESERVED. */
    private const RESERVED_USER_TYPES = [
        'none', 'admin', 'api', 'auth', 'client', 'config', 'files', 'guest', 'health', 'media', 'notifications',
        'profile', 'provider', 'providers', 'shared', 'super-admin', 'supervisor', 'supervisors', 'user', 'users', 'webhooks',
    ];

    /**
     * What a pattern cannot say about identity.user-types ("driver:self,manager:staff", already pattern-checked):
     * no reserved or repeated name, and a type only the admin panel can create needs the admin module.
     *
     * @return list<string>
     */
    private static function userTypeErrors(string $id, string $value, bool $hasAdmin, bool $identityHere): array
    {
        if ($value === '' || $value === 'none' || ! $identityHere) {
            return [];
        }

        $errors = [];
        $seen = [];
        foreach (explode(',', $value) as $entry) {
            [$name, $by] = explode(':', $entry) + [1 => ''];
            if (in_array($name, self::RESERVED_USER_TYPES, true)) {
                $errors[] = "option '$id' cannot name a type '$name': it is a built-in type or a name routes already use";
            } elseif (isset($seen[$name])) {
                $errors[] = "option '$id' lists '$name' twice";
            } elseif (($by === 'admin' || $by === 'staff') && ! $hasAdmin) {
                $errors[] = "option '$id': '$entry' needs the admin module (its accounts are created in the admin panel). Add admin, or use $name:self";
            }
            $seen[$name] = true;
        }

        return $errors;
    }

    /**
     * The placeholders the options fill: VAR => value, for every option that has "var" (a piece's text or choice
     * option), with the effective value.
     *
     * @param  list<ResolvedModule>  $modules
     * @param  array<string,string>  $values  option id => effective value
     * @return array<string,string>
     */
    public static function vars(array $modules, array $values): array
    {
        $vars = [];
        foreach ($modules as $m) {
            foreach ($m->options as $o) {
                if (Ps::truthy($o->var ?? null)) {
                    $vars[Ps::str($o->var)] = Ps::lookup($values, "{$m->name}.".Ps::str($o->key)) ?? Ps::str($o->default);
                }
            }
        }

        return $vars;
    }

    /**
     * The pieces of a workspace preset (profiles/workspace/<name>.json, "pieces"). An empty list when the kit has no
     * such file; null when $name is not a usable name.
     *
     * @return list<string>|null
     */
    public static function workspacePieces(string $profilesRoot, string $name): ?array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $name) !== 1) {
            return null;
        }
        $file = $profilesRoot.DIRECTORY_SEPARATOR.'workspace'.DIRECTORY_SEPARATOR."$name.json";
        if (! is_file($file)) {
            return $name === self::DEFAULT_WORKSPACE ? [] : null;
        }

        return array_values(array_map('strval', array_filter(Ps::list(Ps::prop(\Kit\Support\Json::read($file), 'pieces')), fn ($p) => Ps::truthy($p))));
    }

    /**
     * The workspace pieces that stay when some names are left out: a piece that needs a left-out name (directly or
     * through another piece) is a default too, so it goes with it instead of blocking the choice.
     *
     * @param  list<string>  $pieces  workspace pieces
     * @param  list<string>  $without  names left out
     * @return array{keep: list<string>, dropped: array<string,string>} dropped: piece => the left-out name it needs
     */
    public static function withoutDependants(Catalog $catalog, array $pieces, array $without): array
    {
        $gone = array_map('mb_strtolower', $without);
        $dropped = [];
        $keep = array_values(array_filter($pieces, fn ($p) => ! in_array(mb_strtolower($p), $gone, true)));
        do {
            $changed = false;
            foreach ($keep as $i => $piece) {
                if (! $catalog->has($piece)) {
                    continue;
                }
                foreach (Ps::list(Ps::prop($catalog->rawInfo($piece), 'depends')) as $dep) {
                    if (in_array(mb_strtolower(Ps::str($dep)), $gone, true)) {
                        $dropped[$piece] = Ps::str($dep);
                        $gone[] = mb_strtolower($piece);
                        unset($keep[$i]);
                        $changed = true;

                        continue 2;
                    }
                }
            }
            $keep = array_values($keep);
        } while ($changed);

        return ['keep' => $keep, 'dropped' => $dropped];
    }

    /** @return list<string> the workspace preset names the kit has */
    public static function workspaces(string $profilesRoot): array
    {
        $names = array_map(fn ($f) => pathinfo($f, PATHINFO_FILENAME), glob($profilesRoot.'/workspace/*.json') ?: []);
        usort($names, fn ($a, $b) => strcasecmp($a, $b));

        return $names;
    }

    public const DEFAULT_WORKSPACE = 'full';

    /**
     * Advice for option choices that only work with another module present. Plain warning lines, never errors.
     *
     * @param  array<string,string>  $values
     * @param  list<string>  $installed
     * @return list<string>
     */
    public static function warnings(array $values, array $installed): array
    {
        $w = [];
        if (Ps::eq(Ps::lookup($values, "notifications.push"), "fcm") && ! Ps::contains($installed, 'devices')) {
            $w[] = 'W_PUSH_NO_DEVICES  notifications.push = fcm sends to the tokens stored by the devices module, which is not installed. Fix: add the devices module ('.Program::command('add devices').') or leave push as none';
        }

        if (Ps::eq(Ps::lookup($values, 'identity.signup'), 'code') && Ps::eq(Ps::lookup($values, 'identity.code-signin'), 'on')) {
            $w[] = 'W_CODE_SIGNIN_REDUNDANT  identity.signup = code already signs people in by code, so identity.code-signin = on adds nothing. Fix: leave code-signin off';
        }

        if (Ps::eq(Ps::lookup($values, 'identity.admin-login'), 'code') && (Ps::eq(Ps::lookup($values, 'identity.sms-driver'), 'log') || Ps::eq(Ps::lookup($values, 'identity.sms-driver'), 'fake'))) {
            $w[] = 'W_ADMIN_CODE_NO_SMS  identity.admin-login = code gives the admin panel no password, but identity.sms-driver is log or fake: no code reaches a phone, and an admin with no email gets none. Fix: pick a real SMS provider (and check the mail sender), or use admin-login = both';
        }

        $countries = Ps::lookup($values, 'identity.phone-countries');
        if ($countries !== null && $countries !== '966' && Ps::eq(Ps::lookup($values, 'identity.sms-driver'), 'taqnyat')) {
            $w[] = 'W_PHONE_COUNTRIES_TAQNYAT  identity.phone-countries accepts numbers outside Saudi Arabia but identity.sms-driver is taqnyat, a Saudi provider with a CST-registered sender: codes may not reach those countries. Fix: check with Taqnyat first, or add an SMS provider that reaches them';
        }

        return $w;
    }
}
