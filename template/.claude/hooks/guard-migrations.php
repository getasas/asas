<?php

// PreToolUse (Edit|Write|MultiEdit): blocks editing a migration under
// backend/database/migrations/ or backend/modules/<module>/database/migrations/
// that git already tracks, but only once the repository has at least one tag
// (first release). With no tags, everything is allowed.
// If git cannot run or fails, the edit is allowed (the guard fails open, it never blocks work).

// A leading UTF-8 BOM (some Windows pipes add one) would make the JSON unreadable and the hook do nothing.
$input = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) stream_get_contents(STDIN)), true);
$file = $input['tool_input']['file_path'] ?? '';

if (! is_string($file) || $file === '') {
    exit(0);
}

$normalised = str_replace('\\', '/', $file);

if (! preg_match('#(^|/)backend/(modules/[^/]+/)?database/migrations/[^/]+\.php$#', $normalised)) {
    exit(0);
}

$root = getenv('CLAUDE_PROJECT_DIR') ?: ($input['cwd'] ?? getcwd());
$git = 'git -C '.escapeshellarg($root);

exec($git.' tag --list 2>&1', $tags, $tagCode);

if ($tagCode !== 0 || trim(implode('', $tags)) === '') {
    exit(0); // no release yet (or not a git repo): migrations may still be edited
}

exec($git.' ls-files --error-unmatch -- '.escapeshellarg($file).' 2>&1', $out, $code);

if ($code !== 0) {
    exit(0); // untracked: a migration still being written
}

echo json_encode([
    'hookSpecificOutput' => [
        'hookEventName' => 'PreToolUse',
        'permissionDecision' => 'deny',
        'permissionDecisionReason' => basename($file).' is already committed and the project has a release tag, '
            .'so it may be deployed. Do not edit or delete it: create a NEW migration that makes the change.',
    ],
]);
exit(0);
