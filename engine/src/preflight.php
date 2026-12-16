<?php

/*
 * Startup check. Plain PHP on purpose (no types, no new syntax): it must parse and run on a PHP older than the
 * engine needs, so the user gets a clear message instead of a parse error.
 */

if (! function_exists('kit_preflight_problems')) {
    /**
     * @param  int  $phpVersionId  PHP_VERSION_ID
     * @param  array  $loadedExtensions  get_loaded_extensions()
     * @return array plain-text problems; empty when the engine can run
     */
    function kit_preflight_problems($phpVersionId, $loadedExtensions)
    {
        $problems = array();
        if ($phpVersionId < 80300) {
            $found = (int) ($phpVersionId / 10000).'.'.(int) (($phpVersionId % 10000) / 100);
            $problems[] = 'The kit needs PHP 8.3 or newer; this is PHP '.$found.'. Fix: install PHP 8.3+ (on Windows Herd or the official build) and make sure `php` on the PATH is that one.';
        }
        $have = array();
        foreach ($loadedExtensions as $ext) {
            $have[strtolower($ext)] = true;
        }
        foreach (array('json', 'mbstring') as $ext) {
            if (! isset($have[$ext])) {
                $problems[] = 'The PHP extension "'.$ext.'" is not enabled. Fix: enable extension='.$ext.' in php.ini.';
            }
        }

        return $problems;
    }
}
