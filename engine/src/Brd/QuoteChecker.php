<?php

declare(strict_types=1);

namespace Kit\Brd;

use Kit\Catalog\Catalog;
use Kit\Program;
use Kit\Support\LocalDate;
use Kit\Support\Ps;

/**
 * Checks that every quote in a plan file is really in the BRD text made by `kit brd:text`.
 * It runs while the plan is written,
 * after `kit plan:check`; the installer never runs it (the BRD is usually not there).
 *
 * What is checked: the text between double quotes ("...", the curly ones, or guillemets) in the reason of every
 * entry of modules and options, in the quote of every unmet entry, and in the reason of a without entry when it has
 * one. Modules, options and unmet entries must quote at least once. An entry with "unverified": "<why>" is not
 * checked; it is counted and listed, so the user sees it. A workspace piece (a catalog entry of a kind other than
 * module) and an option of such a piece need no quote: they are the user's choice, not the BRD's.
 *
 * Match rule: QuoteForm on the quote and on the text. A quote is found when it is a run of whole words of the text.
 * A quote has at least 3 words. "..." splits it into pieces: each piece has at least 2 words, and the pieces appear
 * in order, each starting within 300 characters of the end of the one before.
 *
 * On success "quoteCheck" (text file, its SHA-256, extractor, counts, date) is written into the plan; on failure an
 * old quoteCheck is removed.
 */
final class QuoteChecker
{
    /** Words of a whole quote. */
    public const MIN_WORDS = 3;

    /** Words of each piece between "...". */
    public const MIN_PIECE_WORDS = 2;

    public const MAX_GAP = 300;

    private const QUOTES = '/"([^"]+)"|\x{201C}([^\x{201D}]+)\x{201D}|\x{00AB}([^\x{00BB}]+)\x{00BB}/u';

    private const STAMP = '"quoteCheck"\s*:\s*\{[^{}]*\}';

    /**
     * @param  Catalog|null  $catalog  tells a workspace piece from a module; null: every entry is treated as a module
     * @param  LocalDate  $date  the date written into the stamp
     */
    public function __construct(
        private readonly ?Catalog $catalog = null,
        private readonly LocalDate $date = new LocalDate(),
    ) {
    }

    /**
     * @param  string  $plan  the plan file
     * @param  string  $text  the BRD text file; empty: the plan's brdText (relative to the plan)
     * @param  bool  $noStamp  do not write quoteCheck on success (an old one is still removed on failure)
     */
    public function check(string $plan, string $text = '', bool $noStamp = false): QuoteResult
    {
        if (! is_file($plan)) {
            return $this->fatal("Q_PLAN  plan not found: $plan");
        }
        $plan = realpath($plan) ?: $plan;
        $planText = Utf8::read($plan);
        try {
            $p = json_decode($planText, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->fatal('Q_PLAN  cannot read the plan ('.$e->getMessage().'). Fix: run '.Program::command('plan:check').' first');
        }
        if (! Ps::eq(Ps::prop($p, 'source'), 'brd')) {
            return $this->fatal("Q_PLAN  source is '".Ps::str(Ps::prop($p, 'source'))."': only a brd plan quotes a BRD");
        }

        $textArg = $text;
        if ($text === '') {
            if (! Ps::truthy(Ps::prop($p, 'brdText'))) {
                return $this->fatal('Q_TEXT  the plan has no brdText. Fix: make the text with '.Program::command('brd:text').' and set "brdText" to its path (relative to the plan), or pass --text');
            }
            $textArg = Ps::str($p->brdText);
            $text = self::rooted($textArg) ? $textArg : Ps::joinPath(dirname($plan), $textArg);
        }
        if (! is_file($text)) {
            return $this->fatal("Q_TEXT  BRD text not found: $text. Fix: run ".Program::command('brd:text')." <BRD> --out $text");
        }
        $text = realpath($text) ?: $text;
        $rawText = Utf8::read($text);
        $hay = ' '.QuoteForm::of($rawText).' ';

        $warnings = [];
        $extractor = '';
        $first = rtrim(explode("\n", $rawText, 2)[0], "\r");
        if (preg_match('/^\[brd-to-text\].*\| extractor: (.+)\z/u', $first, $m) === 1) {
            $extractor = trim($m[1]);
        } else {
            $warnings[] = 'W_TEXT  the text does not start with the brd-to-text line: quote only from the text '.Program::command('brd:text').' makes';
        }

        $errors = [];
        $unverified = [];
        $checked = 0;
        $found = 0;
        foreach ($this->entries($p) as $e) {
            if (is_string($e['unverified']) && ! Ps::blank($e['unverified'])) {
                $unverified[] = $e['label'].': '.$e['unverified'];
                continue;
            }
            preg_match_all(self::QUOTES, $e['text'], $all, PREG_SET_ORDER);
            if ($all === []) {
                if ($e['required']) {
                    $errors[] = "Q_NONE  {$e['label']} quotes nothing. Fix: put the BRD's own words in double quotes, or add \"unverified\": \"<why>\" to the entry";
                }
                continue;
            }
            foreach ($all as $match) {
                $q = ($match[1] ?? '').($match[2] ?? '').($match[3] ?? '');
                $shown = trim($q);
                $checked++;
                $pieces = array_values(array_filter(array_map(QuoteForm::of(...), preg_split('/\.\.\.|\x{2026}/u', $q) ?: []), fn ($x) => $x !== ''));
                if ($pieces === []) {
                    $found++;
                    continue;
                }
                $words = array_sum(array_map(QuoteForm::words(...), $pieces));
                $short = array_filter($pieces, fn ($x) => QuoteForm::words($x) < self::MIN_PIECE_WORDS);
                if ($words < self::MIN_WORDS || $short !== []) {
                    $errors[] = "Q_SHORT  {$e['label']}: \"$shown\" is too short (a quote needs ".self::MIN_WORDS.' words, each piece between ... needs '.self::MIN_PIECE_WORDS."). Fix: quote a longer run of the BRD's words; neighbouring list items can be quoted as one run, bullets and line breaks are ignored";
                    continue;
                }
                $hits = array_map(fn ($x) => self::hits($hay, $x), $pieces);
                if (in_array([], $hits, true)) {
                    $errors[] = "Q_MISSING  {$e['label']}: \"$shown\" is not in the BRD text. Fix: copy the words from ".basename($text).', cut the quote at a line or page break with ..., or mark the entry unverified';
                    continue;
                }
                if (count($pieces) > 1 && ! self::chain($hay, $pieces, $hits, 0, -1)) {
                    $errors[] = "Q_ORDER  {$e['label']}: the pieces of \"$shown\" are not in this order within ".self::MAX_GAP.' characters of each other. Fix: quote one passage, or split it into separate quotes';
                    continue;
                }
                $found++;
            }
        }

        // Remove an old stamp, then write a new one only when everything is found.
        // A step that fails leaves the plan untouched and keeps the errors collected so far.
        $failed = function (string $line) use ($errors, &$warnings, $unverified, $checked, $found, $text, $extractor): QuoteResult {
            return new QuoteResult(false, [...$errors, $line], $warnings, $unverified, $checked, $found, true, false, $text, $extractor);
        };
        $clean = $planText;
        $removals = [
            '/\r?\n[ \t]*'.self::STAMP.'\s*,/su' => '',
            '/,\s*'.self::STAMP.'/su' => '',
            '/^(\s*\{)\s*'.self::STAMP.'\s*,/su' => '$1', // a plan written on one line
        ];
        foreach ($removals as $pattern => $to) {
            $clean = preg_replace($pattern, $to, $clean);
            if ($clean === null) {
                return $failed('Q_PLAN  could not remove the old quoteCheck from the plan ('.preg_last_error_msg().'). The plan was left unchanged');
            }
        }
        $ok = $errors === [];
        $newText = $clean;
        if ($ok && ! $noStamp) {
            $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
            $today = $this->date->today();
            if ($this->date->warning() !== null) {
                $warnings[] = 'W_DATE  '.$this->date->warning();
            }
            $stamp = '"quoteCheck": { "text": '.json_encode($textArg, $json).', "textSha256": "'.hash_file('sha256', $text).'", "extractor": '.json_encode($extractor, $json)
                .", \"checked\": $checked, \"found\": $found, \"unverified\": ".count($unverified).", \"date\": \"$today\" },";
            $newText = preg_replace_callback('/^(\s*\{)(\r?\n)([ \t]*)/u', fn ($m) => $m[1].$m[2].$m[3].$stamp.$m[2].$m[3], $clean, 1, $count);
            if ($newText !== null && $count === 0) {
                $newText = preg_replace_callback('/^(\s*\{)/u', fn ($m) => $m[1].' '.$stamp, $clean, 1);
            }
            if ($newText === null) {
                return $failed('Q_PLAN  could not write quoteCheck into the plan ('.preg_last_error_msg().'). The plan was left unchanged');
            }
        }
        if ($newText !== $planText && ! ($noStamp && $ok)) {
            json_decode($newText);
            if (json_last_error() !== JSON_ERROR_NONE || @file_put_contents($plan, $newText) === false) {
                return $failed('Q_PLAN  could not update quoteCheck in the plan (the plan text was left unchanged)');
            }
        }

        return new QuoteResult($ok, $errors, $warnings, $unverified, $checked, $found, false, $ok && ! $noStamp, $text, $extractor);
    }

    /**
     * The entries that quote: label, text, whether a quote is required, the unverified reason.
     *
     * @return list<array{label:string, text:string, required:bool, unverified:mixed}>
     */
    private function entries(mixed $p): array
    {
        $entries = [];
        foreach (Ps::list(Ps::prop($p, 'modules')) as $e) {
            if (Ps::truthy($e)) {
                $name = Ps::str(Ps::prop($e, 'name'));
                $entries[] = ['label' => "modules '$name'", 'text' => Ps::str(Ps::prop($e, 'reason')), 'required' => ! $this->isPiece($name), 'unverified' => Ps::prop($e, 'unverified')];
            }
        }
        $options = Ps::prop($p, 'options');
        if ($options instanceof \stdClass) {
            foreach (get_object_vars($options) as $id => $o) {
                $id = (string) $id;
                $entries[] = ['label' => "option '$id'", 'text' => Ps::str(Ps::prop($o, 'reason')), 'required' => ! $this->isPiece(explode('.', $id)[0]), 'unverified' => Ps::prop($o, 'unverified')];
            }
        }
        foreach (Ps::list(Ps::prop($p, 'unmet')) as $u) {
            if (Ps::truthy($u)) {
                $entries[] = ['label' => "unmet '".Ps::str(Ps::prop($u, 'need'))."'", 'text' => Ps::str(Ps::prop($u, 'quote')), 'required' => true, 'unverified' => Ps::prop($u, 'unverified')];
            }
        }
        foreach (Ps::list(Ps::prop($p, 'without')) as $e) {
            if (Ps::truthy($e)) {
                $entries[] = ['label' => "without '".Ps::str(Ps::prop($e, 'name'))."'", 'text' => Ps::str(Ps::prop($e, 'reason')), 'required' => false, 'unverified' => Ps::prop($e, 'unverified')];
            }
        }

        return $entries;
    }

    /** True for a catalog entry of a kind other than module (ai, docs, tool, mcp): the user's choice, never a BRD quote. */
    private function isPiece(string $name): bool
    {
        $name = trim($name);

        return $this->catalog !== null && $name !== '' && $this->catalog->has($name) && $this->catalog->kind($name) !== 'module';
    }

    /**
     * Byte offsets of " piece " in the padded text.
     *
     * @return list<int>
     */
    private static function hits(string $hay, string $piece): array
    {
        $needle = " $piece ";
        $hits = [];
        for ($i = strpos($hay, $needle); $i !== false; $i = strpos($hay, $needle, $i + 1)) {
            $hits[] = $i;
        }

        return $hits;
    }

    /**
     * True when the pieces can be found in order, each starting within MAX_GAP characters of the previous end.
     * $prevEnd is the byte offset of the space that closes the previous piece (-1 for the first piece); the next
     * piece may start at that same space. The gap is counted in characters, as the PowerShell tool counts it.
     *
     * @param  list<string>  $pieces
     * @param  list<list<int>>  $hits
     */
    private static function chain(string $hay, array $pieces, array $hits, int $k, int $prevEnd): bool
    {
        if ($k >= count($pieces)) {
            return true;
        }
        foreach ($hits[$k] as $h) {
            if ($prevEnd >= 0 && ($h < $prevEnd || mb_strlen(substr($hay, $prevEnd, $h - $prevEnd), 'UTF-8') > self::MAX_GAP)) {
                continue;
            }
            if (self::chain($hay, $pieces, $hits, $k + 1, $h + strlen($pieces[$k]) + 1)) {
                return true;
            }
        }

        return false;
    }

    private function fatal(string $line): QuoteResult
    {
        return new QuoteResult(false, [$line], fatal: true);
    }

    private static function rooted(string $path): bool
    {
        return preg_match('/^(?:[A-Za-z]:|[\\\\\/])/', $path) === 1;
    }
}
