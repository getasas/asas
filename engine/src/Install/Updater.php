<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\KitException;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Program;
use Kit\Support\Ps;

/**
 * `kit update`: brings the files of the installed pieces of kinds ai, docs, tool and mcp to the kit's versions of
 * today, by the rule of PieceFiles: a file nobody edited is replaced; an edited file stays and the kit's version is
 * written beside it as <file>.kit-new; a file the kit no longer has is deleted only when nobody edited it.
 * Backend modules are never updated (lead, 2026-12-09: no upgrade path).
 */
final class Updater
{
    public function __construct(private readonly string $kitRoot, private readonly Runner $runner = new Runner())
    {
    }

    /**
     * @param  string|null  $only  one piece, or null for every installed piece
     * @return array{dryRun: bool, changed: bool, pieces: list<array{name: string, from: ?string, to: string}>, files: array<string,string>, skipped: list<string>, kitNew: list<string>, lines: list<string>, commit: ?string}
     */
    public function update(string $project, ?string $only = null, bool $dry = false): array
    {
        $state = ProjectState::open($project, $this->runner);
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        $state->requireFileHashes('update');
        $only = $only === null || trim($only) === '' ? null : mb_strtolower(trim($only));
        if ($only !== null) {
            if (Ps::contains($state->moduleNames(), $only) || ($catalog->has($only) && $catalog->kind($only) === 'module')) {
                throw new KitException("'$only' is a backend module. The kit does not update one: new module versions serve new projects.");
            }
            if (! Ps::contains($state->pieceNames(), $only)) {
                throw new KitException("'$only' is not installed.");
            }
        }
        if (! $dry) {
            $state->requireCleanTree();
        }
        $before = serialize([$state->profile, $state->lock]);

        $gone = [];
        $all = $state->resolvePieces($catalog, $this->kitRoot, [], $gone);
        if ($only !== null && Ps::contains($gone, $only)) {
            throw new KitException("The kit no longer has '$only' (or it is planned there): nothing to update it from.");
        }
        $values = PieceFiles::values($state, $all, $state->options());
        // Every file an installed piece gives today: a file that moved to another piece is not deleted with its old owner.
        $sources = [];
        $owners = [];
        foreach ($all as $m) {
            $sources[$m->name] = PieceFiles::sources($this->kitRoot, $m);
            foreach (array_keys($sources[$m->name]) as $rel) {
                $owners[$rel] = $m->name;
            }
        }

        $lines = [];
        $skipped = [];
        $bumped = [];
        $files = [];
        try {
            // A lock written before module guides were left out of it lists .docs/modules/<module>.md (docs/modules/ in an older project) under the
            // docs-modules piece. They come from the modules: the entry goes, the file is never touched.
            foreach (array_keys($state->files()) as $rel) {
                if (! isset($owners[$rel]) && PieceFiles::isModuleGuide($state, (string) $rel)) {
                    if (! $dry) {
                        $state->dropFile((string) $rel);
                    }
                }
            }
            [$files, $skipped, $bumped, $lines] = $this->apply($state, $catalog, $all, $gone, $sources, $owners, $values, $only, $dry);
        } catch (KitException $e) {
            throw $dry ? $e : new KitException($e->getMessage()."\n".PieceFiles::UNDO, 0, $e);
        }

        foreach ($bumped as $b) {
            $lines[] = "piece    {$b['name']} ".($b['from'] ?? '?')." -> {$b['to']}";
        }
        $kitNew = [];
        foreach ($files as $rel => $outcome) {
            if ($outcome === 'conflict') {
                $kitNew[] = $rel;
            }
            if (($line = PieceFiles::line($rel, $outcome)) !== null) {
                $lines[] = $line;
            }
        }

        $touched = array_filter($files, fn ($o) => in_array($o, ['added', 'updated', 'conflict', 'deleted', 'left'], true)) !== [];
        $changed = $dry ? ($touched || $bumped !== []) : serialize([$state->profile, $state->lock]) !== $before;
        $commit = null;
        if (! $dry && $changed) {
            $state->lock['lastUpdate'] = [
                'version' => PieceFiles::kitVersion($this->kitRoot),
                'commit' => PieceFiles::kitCommit($this->kitRoot, $this->runner),
                'date' => date('Y-m-d'),
            ];
            try {
                $state->save();
            } catch (KitException $e) {
                throw new KitException($e->getMessage()."\n".PieceFiles::UNDO, 0, $e);
            }
            $state->commit('chore(kit): update '.($only ?? 'pieces').' from Asas v'.PieceFiles::kitVersion($this->kitRoot));
            $commit = $state->head();
        }

        return ['dryRun' => $dry, 'changed' => $changed, 'pieces' => $bumped, 'files' => $files, 'skipped' => $skipped, 'kitNew' => $kitNew, 'lines' => $lines, 'commit' => $commit];
    }

    /**
     * The file work of an update: places the kit's files, retires the ones the kit no longer has, rebuilds the
     * shared JSON files.
     *
     * @param  list<ResolvedModule>  $all
     * @param  list<string>  $gone
     * @param  array<string, array<string,string>>  $sources  piece => (project path => kit file)
     * @param  array<string,string>  $owners  project path => piece that gives it today
     * @param  array<string,string>  $values
     * @return array{0: array<string,string>, 1: list<string>, 2: list<array{name: string, from: ?string, to: string}>, 3: list<string>}
     */
    private function apply(ProjectState $state, Catalog $catalog, array $all, array $gone, array $sources, array $owners, array $values, ?string $only, bool $dry): array
    {
        $lines = [];
        $skipped = [];
        $bumped = [];
        $files = [];
        foreach ($gone as $g) {
            $skipped[] = $g;
            $lines[] = "skipped  $g: the kit no longer has it (or it is planned there); its files stay as they are";
        }
        foreach ($all as $m) {
            if ($only !== null && ! Ps::eq($m->name, $only)) {
                continue;
            }
            $missing = array_values(array_filter($m->depends, fn ($d) => ! $state->has($d)));
            if ($missing !== []) {
                $skipped[] = $m->name;
                $lines[] = "skipped  {$m->name}: its version {$m->version} needs ".implode(', ', $missing).', which is not installed. Run `'.Program::command('add').' '.implode(' ', $missing).'` first';

                continue;
            }
            foreach ($sources[$m->name] as $rel => $source) {
                if (in_array($rel, PieceFiles::LIVING, true)) {
                    continue; // the project keeps writing this file itself
                }
                $files[$rel] = PieceFiles::place($state, $rel, PieceFiles::content($state, $catalog, $source, $rel, $values), $m->name, $dry);
            }
            foreach ($state->files() as $rel => $file) {
                // A module guide is never a piece's file (in a dry run its old lock entry is still listed).
                if (Ps::eq($file['piece'] ?? null, $m->name) && ! isset($owners[$rel]) && ! PieceFiles::isModuleGuide($state, (string) $rel)) {
                    $files[(string) $rel] = PieceFiles::retire($state, (string) $rel, $dry);
                }
            }
            $from = $state->version($m->name);
            if ($from !== $m->version) {
                $bumped[] = ['name' => $m->name, 'from' => $from, 'to' => $m->version];
                $this->setVersion($state, $m);
            }
        }
        foreach (PieceFiles::rebuildShared($state, $all, $values, $dry) as $rel => $outcome) {
            $files[$rel] = $outcome;
        }

        return [$files, $skipped, $bumped, $lines];
    }

    private function setVersion(ProjectState $state, ResolvedModule $m): void
    {
        foreach (Ps::list(Ps::prop($state->profile, 'pieces')) as $p) {
            if ($p instanceof \stdClass && Ps::eq(Ps::prop($p, 'name'), $m->name)) {
                $p->version = $m->version;
            }
        }
        foreach (is_array($state->lock['pieces'] ?? null) ? $state->lock['pieces'] : [] as $i => $p) {
            if (is_array($p) && Ps::eq($p['name'] ?? null, $m->name)) {
                $state->lock['pieces'][$i]['version'] = $m->version;
            }
        }
    }
}
