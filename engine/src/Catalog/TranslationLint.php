<?php

declare(strict_types=1);

namespace Kit\Catalog;

/**
 * The Arabic check of `kit catalog --lint` (docs/MODULE-CONVENTIONS.md, "Messages in Arabic and English").
 *
 * A message is written as __('English sentence') and the English sentence is the key. Every owner keeps the Arabic
 * of its own messages in its own ar.json, never merged into another owner's file:
 *
 *   the shell              template/backend/lang/ar.json                      code: app/ and bootstrap/app.php
 *   a shell module         template/backend/modules/<Name>/lang/ar.json       code: the module folder
 *   a package module       modules-optional/<name>/lang/ar.json               code: the module folder (links included)
 *   a copy-in module       modules-optional/<name>/files/lang/modules/<name>/ar.json   code: files/app and files/bootstrap/app.php
 *
 *   L_TR_MISSING      a message has no Arabic line in its owner's file, the shell's, or a module it depends on
 *   L_TR_ORPHAN       an Arabic line no code of its owner uses
 *   L_TR_EMPTY        an Arabic line that is empty or equal to its English key
 *   L_TR_PLACEHOLDER  the :placeholders of a key and of its Arabic line differ
 *   L_TR_NONLITERAL   __() is called with something else than one plain string (a variable, a ternary, "{$x}")
 *   L_TR_CLASH        one key has two different Arabic lines in two owners (one project would show either)
 *   L_TR_BARE         a plain string goes to json() or withMessages() without __()
 *   L_TR_FILE         an ar.json is not a JSON object of strings
 *   L_TR_ALLOW        UNTRANSLATED names a module that is translated (it has an ar.json) or does not exist
 *
 * Limits: it reads PHP tokens, not meaning. A message built in a variable first, a literal in an exception that
 * reaches the client, and Blade files are not seen. Tests and vendor folders are not scanned.
 */
final class TranslationLint
{
    /**
     * Modules whose messages are not translated yet. The lint skips them. This list only shrinks: translate a
     * module, remove its name here (and in the project-side test, template/backend/tests/Feature/TranslationsCompleteTest.php).
     */
    public const UNTRANSLATED = [];

    /** Sentences the framework itself translates (validation summary, mail greeting and footer): allowed in the shell's file with no code of ours using them. */
    public const FRAMEWORK_KEYS = [
        '(and :count more error)|(and :count more errors)',
        'All rights reserved.',
        'Hello!',
        'Regards,',
        'Whoops!',
    ];

    private const CALLS = ['__', 'trans', 'trans_choice'];

    /** @var list<string> */
    private readonly array $untranslated;

    /** @param  list<string>|null  $untranslated  only for tests; the kit uses UNTRANSLATED */
    public function __construct(private readonly string $kitRoot, ?array $untranslated = null)
    {
        $this->untranslated = $untranslated ?? self::UNTRANSLATED;
    }

    /** @return list<string> one line per problem: "<CODE>  <what is wrong>" */
    public function run(): array
    {
        $problems = [];
        $owners = $this->owners($problems);
        $base = [];
        foreach ($owners as $owner) {
            if ($owner['base']) {
                $base += $owner['lines'];
            }
        }

        $seen = [];
        foreach ($owners as $name => $owner) {
            if ($owner['skip']) {
                continue;
            }
            $known = $base + $owner['lines'];
            foreach ($this->dependsOf($name, $owners) as $dep) {
                $known += $owners[$dep]['lines'];
            }
            $used = [];
            foreach ($owner['code'] as $file) {
                $scan = self::scan((string) file_get_contents($file));
                $where = $name.': '.$this->relative($file);
                foreach ($scan['keys'] as [$key, $line]) {
                    $used[$key] = true;
                    if (! isset($known[$key])) {
                        $problems[] = "L_TR_MISSING  $where:$line has no Arabic line for '$key' (add it to {$this->relative($owner['file'])})";
                    }
                }
                foreach ($scan['problems'] as [$code, $line, $detail]) {
                    $problems[] = "$code  $where:$line $detail";
                }
            }
            foreach ($owner['lines'] as $key => $arabic) {
                $key = (string) $key;
                $file = $this->relative($owner['file']);
                if (! isset($used[$key]) && ! ($name === 'shell' && in_array($key, self::FRAMEWORK_KEYS, true))) {
                    $problems[] = "L_TR_ORPHAN  $name: '$key' in $file is used by no code of this owner";
                }
                if (trim($arabic) === '' || $arabic === $key) {
                    $problems[] = "L_TR_EMPTY  $name: '$key' in $file has no Arabic text";
                } elseif (self::placeholders($key) !== self::placeholders($arabic)) {
                    $problems[] = "L_TR_PLACEHOLDER  $name: '$key' in $file: the Arabic line must keep exactly ".(implode(' ', self::placeholders($key)) ?: 'no placeholder');
                }
                if (isset($seen[$key]) && $seen[$key][1] !== $arabic) {
                    $problems[] = "L_TR_CLASH  '$key' has two Arabic lines: one in {$seen[$key][0]}, another in $name";
                }
                $seen[$key] ??= [$name, $arabic];
            }
        }

        return $problems;
    }

    /**
     * How many different messages each owner has, the untranslated modules included (for planning the next wave).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $ignored = [];
        $counts = [];
        foreach ($this->owners($ignored) as $name => $owner) {
            $keys = [];
            foreach ($owner['code'] as $file) {
                foreach (self::scan((string) file_get_contents($file))['keys'] as [$key]) {
                    $keys[$key] = true;
                }
            }
            $counts[$name] = count($keys);
        }

        return $counts;
    }

    /**
     * Reads one PHP file: the message keys it uses and what is wrong in how it uses them.
     *
     * @return array{keys: list<array{0:string, 1:int}>, problems: list<array{0:string, 1:int, 2:string}>}
     */
    public static function scan(string $php): array
    {
        $tokens = [];
        $line = 1;
        foreach (token_get_all($php) as $token) {
            if (is_array($token)) {
                $line = $token[2];
                if (! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $tokens[] = [$token[0], $token[1], $line];
                }
            } else {
                $tokens[] = [null, $token, $line];
            }
        }

        $keys = [];
        $problems = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            [$id, $text, $line] = $tokens[$i];
            if ($id !== T_STRING || ($tokens[$i + 1][1] ?? '') !== '(' || ! self::isFunctionCall($tokens, $i, $text)) {
                continue;
            }
            if (in_array($text, self::CALLS, true)) {
                $first = $tokens[$i + 2] ?? [null, ')', $line];
                $after = $tokens[$i + 3][1] ?? '';
                if ($first[0] === T_CONSTANT_ENCAPSED_STRING && ($after === ',' || $after === ')')) {
                    $keys[] = [self::literal($first[1]), $line];
                } elseif ($first[1] !== ')' && $first[0] !== T_ELLIPSIS) {
                    $problems[] = ['L_TR_NONLITERAL', $line, "$text() must get one plain 'English sentence' (use :placeholders, or match for a choice)"];
                }
            } elseif ($text === 'json') {
                foreach (self::arguments($tokens, $i + 1) as $n => $argument) {
                    $named = count($argument) === 3 && $argument[0][0] === T_STRING && $argument[1][1] === ':' ? $argument[0][1] : null;
                    $value = $named === null ? $argument : [$argument[2]];
                    if (count($value) === 1 && $value[0][0] === T_CONSTANT_ENCAPSED_STRING && self::literal($value[0][1]) !== ''
                        && ($named === 'message' || $named === 'data' || ($named === null && $n < 2))) {
                        $problems[] = ['L_TR_BARE', $value[0][2], 'json() gets the plain string '.$value[0][1].': wrap it in __()'];
                    }
                }
            } elseif ($text === 'withMessages') {
                $depth = 0;
                for ($j = $i + 1; $j < $count; $j++) {
                    $depth += $tokens[$j][1] === '(' ? 1 : ($tokens[$j][1] === ')' ? -1 : 0);
                    if ($depth === 0) {
                        break;
                    }
                    if ($tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING && $tokens[$j - 1][0] === T_DOUBLE_ARROW
                        && in_array($tokens[$j + 1][1] ?? '', [',', ']', ')'], true) && self::literal($tokens[$j][1]) !== '') {
                        $problems[] = ['L_TR_BARE', $tokens[$j][2], 'withMessages() gets the plain string '.$tokens[$j][1].': wrap it in __()'];
                    }
                }
            }
        }

        return ['keys' => $keys, 'problems' => $problems];
    }

    /**
     * The :placeholders of a sentence, sorted, each once.
     *
     * @return list<string>
     */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $found);
        $names = array_values(array_unique($found[0]));
        sort($names);

        return $names;
    }

    /** `__` and `json` as plain function calls; `withMessages` as a method call. Not a declaration, not another object's method. */
    private static function isFunctionCall(array $tokens, int $i, string $name): bool
    {
        $before = $tokens[$i - 1][0] ?? null;
        if ($name === 'withMessages') {
            return true;
        }

        return in_array($name, [...self::CALLS, 'json'], true)
            && ! in_array($before, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true);
    }

    /**
     * The arguments of the call whose "(" is at $open, each as its list of tokens.
     *
     * @return list<list<array{0:?int, 1:string, 2:int}>>
     */
    private static function arguments(array $tokens, int $open): array
    {
        $arguments = [];
        $current = [];
        $depth = 0;
        for ($j = $open, $count = count($tokens); $j < $count; $j++) {
            $text = $tokens[$j][1];
            if (in_array($text, ['(', '[', '{'], true)) {
                if ($depth++ === 0) {
                    continue;
                }
            } elseif (in_array($text, [')', ']', '}'], true)) {
                if (--$depth === 0) {
                    break;
                }
            } elseif ($text === ',' && $depth === 1) {
                $arguments[] = $current;
                $current = [];

                continue;
            }
            $current[] = $tokens[$j];
        }
        if ($current !== []) {
            $arguments[] = $current;
        }

        return $arguments;
    }

    /** The value of a quoted PHP string with no variable in it. */
    private static function literal(string $quoted): string
    {
        $body = substr($quoted, 1, -1);

        return $quoted[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $body) : stripcslashes($body);
    }

    /**
     * Every owner: where its Arabic file is, its lines, the PHP files that are its code.
     *
     * @param  list<string>  $problems
     * @return array<string, array{file:string, lines:array<string,string>, code:list<string>, base:bool, skip:bool, depends:list<string>}>
     */
    private function owners(array &$problems): array
    {
        $backend = $this->kitRoot.'/template/backend';
        $owners = ['shell' => $this->owner($backend.'/lang/ar.json', [...$this->phpFiles($backend.'/app'), ...array_filter([$backend.'/bootstrap/app.php'], 'is_file')], true, $problems)];
        foreach (glob($backend.'/modules/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $owners['shell module '.basename($dir)] = $this->owner($dir.'/lang/ar.json', $this->phpFiles($dir), true, $problems);
        }

        $optional = $this->kitRoot.'/modules-optional';
        $found = [];
        foreach ([...(glob($optional.'/*/module.json') ?: []), ...(glob($optional.'/*/*/module.json') ?: [])] as $manifest) {
            $json = json_decode((string) file_get_contents($manifest), true);
            $dir = dirname($manifest);
            $name = is_array($json) && is_string($json['name'] ?? null) ? $json['name'] : basename($dir);
            $found[] = $name;
            $copyIn = is_array($json) && ($json['type'] ?? '') === 'copy-in';
            $file = $copyIn ? "$dir/files/lang/modules/$name/ar.json" : "$dir/lang/ar.json";
            $skip = in_array($name, $this->untranslated, true);
            if ($skip && is_file($file)) {
                $problems[] = "L_TR_ALLOW  $name has {$this->relative($file)}: remove '$name' from TranslationLint::UNTRANSLATED";
            }
            $code = $copyIn
                ? [...$this->phpFiles($dir.'/files/app'), ...array_filter([$dir.'/files/bootstrap/app.php'], 'is_file')]
                : $this->phpFiles($dir);
            $owners[$name] = $this->owner($file, $code, false, $problems);
            $owners[$name]['skip'] = $skip;
            $owners[$name]['depends'] = is_array($json) ? array_values(array_filter((array) ($json['depends'] ?? []), 'is_string')) : [];
        }
        foreach (array_diff($this->untranslated, $found) as $name) {
            $problems[] = "L_TR_ALLOW  TranslationLint::UNTRANSLATED names '$name', which is not a module";
        }

        return $owners;
    }

    /** @param  list<string>  $problems */
    private function owner(string $file, array $code, bool $base, array &$problems): array
    {
        $lines = [];
        if (is_file($file)) {
            $json = json_decode((string) file_get_contents($file), true);
            if (! is_array($json) || array_filter($json, fn ($v) => ! is_string($v)) !== []) {
                $problems[] = "L_TR_FILE  {$this->relative($file)} must be one JSON object: English sentence to Arabic sentence";
            } else {
                $lines = $json;
            }
        }

        return ['file' => $file, 'lines' => $lines, 'code' => array_values($code), 'base' => $base, 'skip' => false, 'depends' => []];
    }

    /**
     * The modules a module depends on, directly or through another.
     *
     * @return list<string>
     */
    private function dependsOf(string $name, array $owners): array
    {
        $all = [];
        $queue = $owners[$name]['depends'];
        while ($queue !== []) {
            $next = array_shift($queue);
            if (isset($owners[$next]) && ! in_array($next, $all, true)) {
                $all[] = $next;
                array_push($queue, ...$owners[$next]['depends']);
            }
        }

        return $all;
    }

    /**
     * PHP files under a folder, sorted; tests, vendor and Blade views left out.
     *
     * @return list<string>
     */
    private function phpFiles(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }
        $files = [];
        $walker = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($walker as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            // The folder names are matched against the part below $dir only: the kit itself may sit under a folder called
            // vendor (Composer installs it there), tests or lang, and that must not hide its files. $dir is what the caller
            // chose to scan, so it stays correct whatever the caller passes (an app folder, a module folder).
            $below = '/'.str_replace('\\', '/', $walker->getSubPathname());
            if (str_ends_with($path, '.php') && ! str_ends_with($path, '.blade.php') && ! preg_match('#/(tests|vendor|node_modules|lang)/#', $below)) {
                $files[] = $path;
            }
        }
        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        $root = rtrim(str_replace('\\', '/', $this->kitRoot), '/').'/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
