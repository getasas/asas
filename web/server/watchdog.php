<?php

/*
 * The kit ui watchdog: `php watchdog.php <serverPid>`, started by `kit ui` right after its php -S server, with a stdin
 * pipe from kit ui. It blocks reading that pipe:
 *   - a line "stop": kit ui stops normally (and stops the server itself); exit quietly;
 *   - end of input: kit ui is gone (a hard kill, a crash): kill the server and its children, so no orphan php -S keeps
 *     the port and the token alive.
 * It never touches a `kit new` run: kit ui starts those, not the server.
 */

declare(strict_types=1);

require_once __DIR__.'/Runs.php';

use KitUi\Runs;

$pid = (int) ($argv[1] ?? 0);
if ($pid < 1) {
    fwrite(STDERR, "Usage: php watchdog.php <server pid>\n");
    exit(2);
}

while (($line = fgets(STDIN)) !== false) {
    if (trim($line) === 'stop') {
        exit(0);
    }
}

// End of input: kit ui is gone. Kill the server only while it still is a PHP process (not a reused pid).
if (Runs::pidAlive($pid)) {
    Runs::killTree($pid);
}
exit(0);
