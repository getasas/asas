<?php

declare(strict_types=1);

namespace KitUi;

/**
 * Mirrors a Claude Code run in the page (lead, 2026-12-14: "Mirror in the page"). Claude Code keeps a log of each
 * session, one JSON event per line, in <config>/projects/<kit folder with every other character as "-">/<id>.jsonl.
 * find() picks the session whose first message is `/brd-to-plan <document>`; steps() turns the end of its log into
 * short lines: what Claude said, the tools it used, and whether it waits for an answer. Reads only; never writes there.
 */
final class ClaudeLog
{
    /** How much of the end of the log steps() reads. */
    private const TAIL = 524288;

    /** The most steps returned. */
    public const STEPS = 30;

    /** The folder of the sessions started in $workFolder (the document's folder), or null when Claude Code keeps none there. */
    public static function folder(string $workFolder, ?string $home): ?string
    {
        $config = getenv('CLAUDE_CONFIG_DIR');
        $base = is_string($config) && $config !== '' ? $config : ($home !== null && $home !== '' ? $home.DIRECTORY_SEPARATOR.'.claude' : null);
        if ($base === null) {
            return null;
        }
        $dir = rtrim($base, '\\/').DIRECTORY_SEPARATOR.'projects'.DIRECTORY_SEPARATOR.preg_replace('/[^A-Za-z0-9]/', '-', rtrim($workFolder, '\\/'));

        return is_dir($dir) ? $dir : null;
    }

    /** The newest log of a session on $doc changed after $since less 30 minutes (a watch started late still finds it), or null. */
    public static function find(string $folder, string $doc, int $since): ?string
    {
        $args = '<command-args>'.substr((string) json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1);
        $best = null;
        $bestTime = 0;
        foreach (@scandir($folder) ?: [] as $name) {
            if (! str_ends_with($name, '.jsonl')) {
                continue;
            }
            $file = $folder.DIRECTORY_SEPARATOR.$name;
            $time = (int) @filemtime($file);
            if ($time < $since - 1800 || $time <= $bestTime || ! self::startsWith($file, $args)) {
                continue;
            }
            [$best, $bestTime] = [$file, $time];
        }

        return $best;
    }

    /** Whether the first message of the log is /brd-to-plan with these arguments. */
    private static function startsWith(string $file, string $args): bool
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            for ($i = 0; $i < 40 && ($line = fgets($handle, 262144)) !== false; $i++) {
                if (! str_contains($line, '"type":"user"')) {
                    continue;
                }

                return str_contains($line, '<command-name>/brd-to-plan</command-name>') && str_contains($line, $args);
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    /**
     * @return array{steps: list<array{kind: string, text: string}>, asking: bool, idle: bool}
     *         kind: say (Claude's words), tool (what it did) or ask (a question for the user); asking: the last step is
     *         a question not yet answered; idle: Claude ended its turn (it waits for the user, or it is done)
     */
    public static function steps(string $file): array
    {
        $size = (int) @filesize($file);
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return ['steps' => [], 'asking' => false, 'idle' => false];
        }
        if ($size > self::TAIL) {
            fseek($handle, $size - self::TAIL);
            fgets($handle); // a cut line
        }
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        $steps = [];
        $asking = false;
        $idle = false;
        foreach (explode("\n", $text) as $line) {
            if ($line === '' || (! str_contains($line, '"type":"assistant"') && ! str_contains($line, '"type":"user"'))) {
                continue;
            }
            $event = json_decode($line, true);
            if (! is_array($event) || ($event['isSidechain'] ?? false) === true || ! is_array($event['message'] ?? null)) {
                continue;
            }
            $content = $event['message']['content'] ?? null;
            if ($event['type'] === 'user') {
                // An answer (tool result) or a new message from the user: a question before it is answered.
                $asking = false;
                $idle = false;
                continue;
            }
            if ($event['type'] !== 'assistant' || ! is_array($content)) {
                continue;
            }
            $idle = ($event['message']['stop_reason'] ?? null) === 'end_turn';
            foreach ($content as $part) {
                $step = is_array($part) ? self::step($part) : null;
                if ($step !== null) {
                    $steps[] = $step;
                    $asking = $step['kind'] === 'ask';
                }
            }
        }

        return ['steps' => array_slice($steps, -self::STEPS), 'asking' => $asking, 'idle' => $idle];
    }

    /** @return ?array{kind: string, text: string} */
    private static function step(array $part): ?array
    {
        if (($part['type'] ?? '') === 'text') {
            $text = trim((string) ($part['text'] ?? ''));

            return $text === '' ? null : ['kind' => 'say', 'text' => self::cut($text, 400)];
        }
        if (($part['type'] ?? '') !== 'tool_use') {
            return null;
        }
        $name = (string) ($part['name'] ?? '');
        $in = is_array($part['input'] ?? null) ? $part['input'] : [];
        $file = fn (string $key) => self::base((string) ($in[$key] ?? ''));

        return match ($name) {
            'AskUserQuestion' => ['kind' => 'ask', 'text' => 'Claude asks: '.self::cut((string) ($in['questions'][0]['question'] ?? 'a question'), 300)],
            'Read' => ['kind' => 'tool', 'text' => 'Read '.$file('file_path')],
            'Write' => ['kind' => 'tool', 'text' => 'Wrote '.$file('file_path')],
            'Edit', 'MultiEdit' => ['kind' => 'tool', 'text' => 'Edited '.$file('file_path')],
            'Bash', 'PowerShell' => ['kind' => 'tool', 'text' => 'Ran: '.self::cut((string) (($in['description'] ?? '') !== '' ? $in['description'] : ($in['command'] ?? '')), 160)],
            'Grep', 'Glob' => ['kind' => 'tool', 'text' => 'Searched for '.self::cut((string) ($in['pattern'] ?? ''), 80)],
            'Skill' => ['kind' => 'tool', 'text' => 'Loaded the skill '.(string) ($in['skill'] ?? '')],
            'Agent', 'Task' => ['kind' => 'tool', 'text' => 'Started a helper: '.self::cut((string) ($in['description'] ?? ''), 120)],
            '' => null,
            default => ['kind' => 'tool', 'text' => 'Used '.$name],
        };
    }

    private static function base(string $path): string
    {
        $parts = preg_split('#[\\\\/]#', $path) ?: [];

        return (string) end($parts);
    }

    private static function cut(string $text, int $max): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1).'…' : $text;
    }
}
