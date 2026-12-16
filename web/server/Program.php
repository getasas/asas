<?php

declare(strict_types=1);

namespace KitUi;

/**
 * What the program is called and how the user types it, for the page's texts. `ui` starts the server with
 * KIT_PROGRAM (asas or kit) and KIT_UI_COMMAND (what to type to run it from any folder: `asas`, or in our own
 * repository `php "<path>/engine/bin/kit"`). Without them (the engine's own process, old tests) the engine's own
 * Kit\Program answers when it is loaded, else `kit` and `php engine/bin/kit`.
 */
final class Program
{
    public static function name(): string
    {
        $env = getenv('KIT_PROGRAM');
        if (is_string($env) && in_array($env, ['asas', 'kit'], true)) {
            return $env;
        }

        return class_exists(\Kit\Program::class, false) ? \Kit\Program::name() : 'kit';
    }

    /** Whether the command is known (else command() is only the old fallback and says "run it in the kit folder"). */
    public static function known(): bool
    {
        $env = getenv('KIT_UI_COMMAND');

        return (is_string($env) && $env !== '') || class_exists(\Kit\Program::class, false);
    }

    /** What to type to run a sub-command, for example `asas new`. */
    public static function command(string $sub = '', ?bool $windows = null): string
    {
        $env = getenv('KIT_UI_COMMAND');
        if (is_string($env) && $env !== '') {
            $prefix = $env;
        } elseif (class_exists(\Kit\Program::class, false)) {
            $prefix = \Kit\Program::command();
        } else {
            $prefix = 'php engine'.($windows ?? PHP_OS_FAMILY === 'Windows' ? '\\bin\\' : '/bin/').'kit';
        }
        $sub = trim($sub);

        return $sub === '' ? $prefix : $prefix.' '.$sub;
    }
}
