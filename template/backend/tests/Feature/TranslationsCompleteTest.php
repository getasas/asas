<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every message the API can answer with has its Arabic line.
 *
 * A message is written as __('English sentence'); the sentence is the key and its Arabic is in an ar.json:
 * lang/ar.json (the project's own code), lang/modules/<name>/ar.json (a module copied into app/) or
 * modules/<Name>/lang/ar.json (a module in modules/). Add the Arabic line in the same commit as the message.
 *
 * It reads PHP tokens of app/, bootstrap/app.php and modules/ (tests left out). It does not see a message built in
 * a variable first, or a plain string thrown in an exception.
 */
class TranslationsCompleteTest extends TestCase
{
    /**
     * Kit modules whose messages are not translated yet, with the file that shows one is installed (a module
     * copied into app/) or null (a module in modules/, known by its module.json). While one of them is installed
     * its code is not judged. The list only shrinks: a module leaves it when it brings its ar.json.
     */
    private const UNTRANSLATED = [
    ];

    /** Sentences the framework itself translates (validation summary, mail greeting and footer). */
    private const FRAMEWORK_KEYS = [
        '(and :count more error)|(and :count more errors)',
        'All rights reserved.',
        'Hello!',
        'Regards,',
        'Whoops!',
    ];

    public function test_every_message_has_its_arabic_line(): void
    {
        $problems = [];
        $used     = [];
        $lines    = $this->arabicLines($problems);

        foreach ($this->judgedFiles() as $file) {
            $scan = $this->scan((string) file_get_contents($file));

            foreach ($scan['keys'] as [$key, $line]) {
                $used[$key] = true;

                if (! isset($lines[$key])) {
                    $problems[] = $this->relative($file).":{$line} has no Arabic line for '{$key}'";
                }
            }

            foreach ($scan['problems'] as [$line, $detail]) {
                $problems[] = $this->relative($file).":{$line} {$detail}";
            }
        }

        # A line nothing uses is checked only in lang/ar.json, and only when all the code was read (no untranslated
        # module skipped). A module's ar.json also holds the lines of its link code, which is here only when the
        # linked module is installed: the kit's own lint checks those against the module's whole source.
        if ($this->untranslatedInstalled() === []) {
            $own = json_decode((string) file_get_contents(lang_path('ar.json')), true);

            foreach (array_diff(array_keys(is_array($own) ? $own : []), array_keys($used), self::FRAMEWORK_KEYS) as $key) {
                $problems[] = "lang/ar.json: '{$key}' has an Arabic line but no code uses it: remove the line";
            }
        }

        $this->assertSame([], $problems, "Messages without a correct Arabic line:\n".implode("\n", $problems));
    }

    public function test_arabic_validation_lines_match_the_english_ones(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $group) {
            $english = $this->flatKeys(require lang_path("en/{$group}.php"));
            $arabic  = $this->flatKeys(require lang_path("ar/{$group}.php"));

            $this->assertSame([], array_values(array_diff($english, $arabic)), "lang/ar/{$group}.php misses lines of lang/en/{$group}.php");
            $this->assertSame([], array_values(array_diff($arabic, $english)), "lang/ar/{$group}.php has lines lang/en/{$group}.php does not have");
        }
    }

    /**
     * Every Arabic line of the project, from all ar.json files, with what is wrong inside the files.
     *
     * @param  list<string>  $problems
     * @return array<string, string>
     */
    private function arabicLines(array &$problems): array
    {
        $files = array_merge(
            [lang_path('ar.json')],
            glob(lang_path('modules/*/ar.json')) ?: [],
            glob(base_path('modules/*/lang/ar.json')) ?: [],
        );
        $lines = [];

        foreach ($files as $file) {
            $json = json_decode((string) file_get_contents($file), true);

            if (! is_array($json)) {
                $problems[] = $this->relative($file).' is not a JSON object';

                continue;
            }

            foreach ($json as $key => $arabic) {
                $key = (string) $key;

                if (! is_string($arabic) || trim($arabic) === '' || $arabic === $key) {
                    $problems[] = $this->relative($file).": '{$key}' has no Arabic text";
                } elseif ($this->placeholders($key) !== $this->placeholders($arabic)) {
                    $problems[] = $this->relative($file).": the Arabic line of '{$key}' must keep exactly ".(implode(' ', $this->placeholders($key)) ?: 'no placeholder');
                } elseif (isset($lines[$key]) && $lines[$key] !== $arabic) {
                    $problems[] = $this->relative($file).": '{$key}' has another Arabic line in another ar.json (one of them wins by chance)";
                }

                $lines[$key] ??= (string) $arabic;
            }
        }

        return $lines;
    }

    /**
     * The PHP files whose messages are judged: app/ and bootstrap/app.php unless an untranslated module was copied
     * into app/, and every folder of modules/ that is not an untranslated kit module.
     *
     * @return list<string>
     */
    private function judgedFiles(): array
    {
        $untranslated = $this->untranslatedInstalled();
        $copiedIn     = array_filter($untranslated, fn (string $name) => self::UNTRANSLATED[$name] !== null);
        $files        = $copiedIn === [] ? [...$this->phpFiles(app_path()), base_path('bootstrap/app.php')] : [];

        foreach (glob(base_path('modules/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            if (! in_array($this->moduleName($dir), $untranslated, true)) {
                $files = [...$files, ...$this->phpFiles($dir)];
            }
        }

        return $files;
    }

    /**
     * The untranslated kit modules this project has.
     *
     * @return list<string>
     */
    private function untranslatedInstalled(): array
    {
        $inModules = array_map(fn (string $dir) => $this->moduleName($dir), glob(base_path('modules/*'), GLOB_ONLYDIR) ?: []);
        $installed = [];

        foreach (self::UNTRANSLATED as $name => $marker) {
            if ($marker !== null ? is_file(base_path($marker)) : in_array($name, $inModules, true)) {
                $installed[] = $name;
            }
        }

        return $installed;
    }

    private function moduleName(string $dir): string
    {
        $json = is_file($dir.'/module.json') ? json_decode((string) file_get_contents($dir.'/module.json'), true) : null;

        return is_array($json) && is_string($json['name'] ?? null) ? $json['name'] : basename($dir);
    }

    /**
     * The message keys a PHP file uses and what is wrong in how it uses them.
     * Keep it equal to the kit's own check (engine/src/Catalog/TranslationLint.php in the Asas package).
     *
     * @return array{keys: list<array{0:string, 1:int}>, problems: list<array{0:int, 1:string}>}
     */
    private function scan(string $php): array
    {
        $tokens = [];
        $line   = 1;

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

        $keys     = [];
        $problems = [];
        $count    = count($tokens);
        $notCalls = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW];

        for ($i = 0; $i < $count; $i++) {
            [$id, $text, $line] = $tokens[$i];

            if ($id !== T_STRING || ($tokens[$i + 1][1] ?? '') !== '(') {
                continue;
            }

            $isFunction = ! in_array($tokens[$i - 1][0] ?? null, $notCalls, true);

            if ($isFunction && in_array($text, ['__', 'trans', 'trans_choice'], true)) {
                $first = $tokens[$i + 2] ?? [null, ')', $line];
                $after = $tokens[$i + 3][1] ?? '';

                if ($first[0] === T_CONSTANT_ENCAPSED_STRING && ($after === ',' || $after === ')')) {
                    $keys[] = [$this->literal($first[1]), $line];
                } elseif ($first[1] !== ')' && $first[0] !== T_ELLIPSIS) {
                    $problems[] = [$line, "{$text}() must get one plain 'English sentence' (use :placeholders, or match for a choice)"];
                }
            } elseif ($isFunction && $text === 'json') {
                foreach ($this->arguments($tokens, $i + 1) as $n => $argument) {
                    $named = count($argument) === 3 && $argument[0][0] === T_STRING && $argument[1][1] === ':' ? $argument[0][1] : null;
                    $value = $named === null ? $argument : [$argument[2]];
                    $plain = count($value) === 1 && $value[0][0] === T_CONSTANT_ENCAPSED_STRING && $this->literal($value[0][1]) !== '';

                    if ($plain && ($named === 'message' || $named === 'data' || ($named === null && $n < 2))) {
                        $problems[] = [$value[0][2], 'json() gets the plain string '.$value[0][1].': wrap it in __()'];
                    }
                }
            } elseif ($text === 'withMessages') {
                $depth = 0;

                for ($j = $i + 1; $j < $count; $j++) {
                    $depth += $tokens[$j][1] === '(' ? 1 : ($tokens[$j][1] === ')' ? -1 : 0);

                    if ($depth === 0) {
                        break;
                    }

                    $plain = $tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING
                        && $tokens[$j - 1][0] === T_DOUBLE_ARROW
                        && in_array($tokens[$j + 1][1] ?? '', [',', ']', ')'], true)
                        && $this->literal($tokens[$j][1]) !== '';

                    if ($plain) {
                        $problems[] = [$tokens[$j][2], 'withMessages() gets the plain string '.$tokens[$j][1].': wrap it in __()'];
                    }
                }
            }
        }

        return ['keys' => $keys, 'problems' => $problems];
    }

    /**
     * The arguments of the call whose "(" is at $open, each as its list of tokens.
     *
     * @return list<list<array{0:?int, 1:string, 2:int}>>
     */
    private function arguments(array $tokens, int $open): array
    {
        $arguments = [];
        $current   = [];
        $depth     = 0;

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
                $current     = [];

                continue;
            }

            $current[] = $tokens[$j];
        }

        if ($current !== []) {
            $arguments[] = $current;
        }

        return $arguments;
    }

    private function literal(string $quoted): string
    {
        $body = substr($quoted, 1, -1);

        return $quoted[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $body) : stripcslashes($body);
    }

    /** @return list<string> */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $found);
        $names = array_values(array_unique($found[0]));
        sort($names);

        return $names;
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if (str_ends_with($path, '.php') && ! str_ends_with($path, '.blade.php') && ! preg_match('#/(tests|vendor|node_modules|lang)/#', $path)) {
                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function flatKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            $keys = is_array($value) ? [...$keys, ...$this->flatKeys($value, "{$prefix}{$key}.")] : [...$keys, "{$prefix}{$key}"];
        }

        return $keys;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace(str_replace('\\', '/', base_path()), '', str_replace('\\', '/', $path)), '/');
    }
}
