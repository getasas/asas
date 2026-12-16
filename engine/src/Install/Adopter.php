<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\KitException;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Program;
use Kit\Support\Ps;
use Symfony\Component\Process\Process;

/**
 * `kit adopt`: for a project whose kit.lock.json has no file hashes (lock version 1). It shows which files of the
 * installed pieces differ from the kit of today, then records a base hash for each, so `kit status`, `kit update`,
 * `kit add` and `kit remove` work.
 *
 * The base of a file is the kit's file at the commit the project was created from, when the kit's git history
 * still has it: a local edit made since then is seen as an edit. When it does not, a file that differs from the
 * kit of today counts as edited, so an update never replaces it silently.
 */
final class Adopter
{
    /** The recorded hash of a file whose kit version at creation is not known and that differs from the kit of today. */
    public const UNKNOWN = 'unknown';

    public function __construct(private readonly string $kitRoot, private readonly Runner $runner = new Runner())
    {
    }

    /**
     * @return array{dryRun: bool, pieces: list<string>, inferred: bool, files: list<array{file: string, piece: string, state: string, base: string}>, lines: list<string>, commit: ?string}
     */
    public function adopt(string $project, bool $dry = false): array
    {
        $state = ProjectState::open($project, $this->runner);
        if ($state->hasFileHashes()) {
            throw new KitException('This project already has file hashes ('.$state->recordName('kit.lock.json').' lock version '.ProjectState::LOCK_WITH_FILES.'): nothing to adopt.');
        }
        if (! $dry) {
            $state->requireCleanTree();
        }
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        $lines = [];

        // A project made before pieces were recorded: a piece counts as installed when one of its files is there.
        $inferred = Ps::list(Ps::prop($state->profile, 'pieces')) === [];
        if ($inferred) {
            $found = [];
            foreach ($catalog->pieceNames() as $name) {
                $info = $catalog->info($name);
                if (mb_strtolower(Catalog::status($info)) !== 'ready') {
                    continue;
                }
                $piece = array_values(array_filter($catalog->resolve([$name]), fn ($m) => Ps::eq($m->name, $name)))[0];
                $present = array_filter(array_keys(PieceFiles::sources($this->kitRoot, $piece)), fn ($rel) => is_file($state->path($rel))) !== [];
                if ($present || $piece->always) {
                    $found[] = (object) ['name' => $piece->name, 'kind' => $piece->kind, 'version' => $piece->version];
                }
            }
            $state->profile->pieces = $found;
            $lines[] = 'The project does not list its pieces. Found by their files: '.implode(', ', array_map(fn ($p) => $p->name, $found));
        }
        $gone = [];
        $all = $state->resolvePieces($catalog, $this->kitRoot, [], $gone);
        foreach ($gone as $g) {
            $lines[] = "skipped  $g: the kit no longer has it (or it is planned there)";
        }
        $values = PieceFiles::values($state, $all, $state->options());
        $commit = (string) ($state->lock['kit']['commit'] ?? Ps::str(Ps::prop($state->profile, 'kitCommit')));

        $files = [];
        $record = function (string $rel, string $owner, string $now, ?string $kitPath) use ($state, $catalog, $values, $commit, &$files): void {
            // A phpunit file carries the test pins of the installed modules; the kit's file is compared with them.
            $now = PieceFiles::pin($state, $catalog, $now, $rel);
            $disk = PieceFiles::hashFile($state->path($rel));
            if ($disk === null) {
                $files[] = ['file' => $rel, 'piece' => $owner, 'state' => 'missing', 'base' => 'none'];

                return;
            }
            $then = $kitPath === null ? null : $this->contentAt($commit, $kitPath);
            // Not known what the kit wrote then: a file that differs from the kit of today is taken as edited (base
            // "unknown" equals no file), so an update never replaces it without showing the kit's version beside it.
            $base = $then !== null ? PieceFiles::hash(PieceFiles::pin($state, $catalog, PieceFiles::render($then, $rel, $values), $rel)) : ($disk === PieceFiles::hash($now) ? $disk : self::UNKNOWN);
            $state->setFile($rel, $owner, $base);
            $files[] = [
                'file' => $rel,
                'piece' => $owner,
                'state' => in_array($rel, PieceFiles::LIVING, true) ? 'living' : ($disk === PieceFiles::hash($now) ? 'same' : ($then !== null && $disk !== $base ? 'edited' : 'differs')),
                'base' => $then === null ? 'disk' : 'kit',
            ];
        };
        $root = rtrim(str_replace('\\', '/', $this->kitRoot), '/').'/';
        foreach ($all as $m) {
            foreach (PieceFiles::sources($this->kitRoot, $m) as $rel => $source) {
                $kitPath = str_replace('\\', '/', $source);
                $kitPath = str_starts_with($kitPath, $root) ? substr($kitPath, strlen($root)) : null;
                $record($rel, $m->name, PieceFiles::render((string) file_get_contents($source), $rel, $values), $kitPath);
            }
        }
        foreach (JsonMerge::build($all) as $rel => $text) {
            // Before the pieces a shared JSON file was a plain file of the template.
            $record($rel, PieceFiles::SHARED, PieceFiles::render($text, $rel, $values), 'template/'.$rel);
        }

        if (! KitGit::available($this->kitRoot)) {
            // No history of the kit here (a Composer install): say what that means before the list, so nobody thinks the base is known.
            array_unshift($lines, 'This copy of '.Program::name().' has no history of the kit, so the kit\'s files of the time the project was made cannot be compared. Every file that differs from the kit of today counts as edited: a later update keeps it and puts the kit\'s version beside it as <file>.kit-new. Nothing is overwritten.');
        }
        $count = fn (string $s) => count(array_filter($files, fn ($f) => $f['state'] === $s));
        $lines[] = count($files).' files of '.count($all).' pieces: '.$count('same').' as the kit has them, '.$count('edited').' edited in the project, '.$count('differs').' different from the kit, '.$count('missing').' not in the project.';
        foreach ($files as $f) {
            $lines[] = match ($f['state']) {
                'edited' => "edited   {$f['file']}  ({$f['piece']}): kept by a later update, the kit's version goes beside it",
                'differs' => $f['base'] === 'kit'
                    ? "differs  {$f['file']}  ({$f['piece']}): the kit changed it since; a later update replaces it"
                    : "differs  {$f['file']}  ({$f['piece']}): the kit's file of that time is not known, so it counts as edited: a later update keeps it and puts the kit's version beside it",
                'missing' => "missing  {$f['file']}  ({$f['piece']}): not recorded; a later update leaves it out",
                default => null,
            } ?? '';
        }
        $lines = array_values(array_filter($lines, fn ($l) => $l !== ''));

        $head = null;
        if (! $dry) {
            $state->lock['lockVersion'] = ProjectState::LOCK_WITH_FILES;
            $state->lock['pieces'] = array_map(fn ($p) => ['name' => Ps::str(Ps::prop($p, 'name')), 'kind' => Ps::str(Ps::prop($p, 'kind')), 'version' => Ps::str(Ps::prop($p, 'version'))], Ps::list(Ps::prop($state->profile, 'pieces')));
            if (! array_key_exists('files', $state->lock)) {
                $state->lock['files'] = [];
            }
            $state->save();
            $state->commit('chore(kit): record the kit file hashes (kit adopt)');
            $head = $state->head();
        }

        return ['dryRun' => $dry, 'pieces' => array_map(fn ($m) => $m->name, $all), 'inferred' => $inferred, 'files' => $files, 'lines' => $lines, 'commit' => $head];
    }

    /** A kit file as it was at a commit of the kit, or null when the commit or the file is not in its history. */
    private function contentAt(string $commit, string $path): ?string
    {
        if (preg_match('/^[0-9a-f]{7,40}$/', $commit) !== 1) {
            return null;
        }

        return KitGit::show($this->runner, $this->kitRoot, $commit, $path);
    }
}
