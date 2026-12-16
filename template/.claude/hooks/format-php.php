<?php

// PostToolUse (Edit|Write|MultiEdit): formats the PHP file the agent just changed under backend/ with Pint.
// Never blocks: a formatting problem must not stop the work.

// A leading UTF-8 BOM (some Windows pipes add one) would make the JSON unreadable and the hook do nothing.
$input = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) stream_get_contents(STDIN)), true);
$file = $input['tool_input']['file_path'] ?? '';

if (! is_string($file) || ! str_ends_with($file, '.php') || ! is_file($file)) {
    exit(0);
}

$root = getenv('CLAUDE_PROJECT_DIR') ?: ($input['cwd'] ?? getcwd());
$backend = rtrim(str_replace('\\', '/', $root), '/').'/backend';
$path = str_replace('\\', '/', $file);

// Only the project's own code. Drive letters differ in case on Windows.
if (stripos($path, $backend.'/') !== 0 || preg_match('#/(vendor|storage|bootstrap/cache)/#', $path)) {
    exit(0);
}

$pint = $backend.'/vendor/bin/pint';

if (! is_file($pint)) {
    exit(0);
}

$config = is_file($backend.'/pint.json') ? ' --config='.escapeshellarg($backend.'/pint.json') : '';

exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($pint).' '.escapeshellarg($file).$config.' --quiet 2>&1');
exit(0);
