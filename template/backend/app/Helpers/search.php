<?php

if (! function_exists('escape_like')) {
    /**
     * Escape the LIKE wildcards of a user's search text, so "50%" or "a_b" is matched as typed.
     * The escape character is "!": use it as `column LIKE ? ESCAPE '!'` (same on MySQL and SQLite).
     */
    function escape_like(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
