<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\KitException;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Support\Ps;

/**
 * `kit remove`: takes a piece that is not a backend module out of a project. A file is deleted only when its
 * content still equals the hash in kit.lock.json; an edited file stays and is listed. The JSON files the pieces
 * share are rebuilt from the pieces that are left. A backend module is never removed (migrations, data).
 */
final class Remover
{
    public function __construct(private readonly string $kitRoot, private readonly Runner $runner = new Runner())
    {
    }

    /**
     * @return array{piece: string, dryRun: bool, deleted: list<string>, kept: list<string>, kitNew: list<string>, lines: list<string>, commit: ?string}
     */
    public function remove(string $project, string $name, bool $dry = false): array
    {
        $state = ProjectState::open($project, $this->runner);
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        $name = mb_strtolower(trim($name));

        if (Ps::contains($state->moduleNames(), $name) || ($catalog->has($name) && $catalog->kind($name) === 'module')) {
            throw new KitException("'$name' is a backend module. The kit never removes one: it has migrations and data. Take it out by hand.");
        }
        if (! Ps::contains($state->pieceNames(), $name)) {
            throw new KitException("'$name' is not installed.");
        }
        $state->requireFileHashes('remove');
        if ($catalog->has($name) && Ps::prop($catalog->rawInfo($name), 'always') === true) {
            throw new KitException("Cannot remove $name: every project needs it.");
        }
        $needs = [];
        foreach ($state->names() as $other) {
            if (Ps::eq($other, $name) || ! $catalog->has($other)) {
                continue;
            }
            if (Ps::contains(array_map(fn ($d) => Ps::str($d), Ps::list(Ps::prop($catalog->rawInfo($other), 'depends'))), $name)) {
                $needs[] = $other;
            }
        }
        if ($needs !== []) {
            throw new KitException("Cannot remove $name: ".implode(', ', $needs).(count($needs) === 1 ? ' depends' : ' depend').' on it. Remove '.(count($needs) === 1 ? 'it' : 'them').' first.');
        }
        if (! $dry) {
            $state->requireCleanTree();
        }

        $deleted = [];
        $kept = [];
        $kitNew = [];
        $lines = [];
        try {
            foreach ($state->files() as $rel => $file) {
                if (! Ps::eq($file['piece'] ?? null, $name)) {
                    continue;
                }
                // The guide of an installed module is not this piece's file (an older lock listed it): it stays.
                if (PieceFiles::isModuleGuide($state, (string) $rel)) {
                    if (! $dry) {
                        $state->dropFile((string) $rel);
                    }

                    continue;
                }
                $outcome = PieceFiles::retire($state, (string) $rel, $dry);
                if ($outcome === 'deleted') {
                    $deleted[] = (string) $rel;
                } elseif ($outcome === 'left') {
                    $kept[] = (string) $rel;
                }
                if (($line = PieceFiles::line((string) $rel, $outcome)) !== null) {
                    $lines[] = $line;
                }
            }

            // The records, then the shared JSON files from the pieces that are left.
            $without = fn (mixed $list) => array_values(array_filter(Ps::list($list), fn ($p) => ! Ps::eq(is_array($p) ? ($p['name'] ?? null) : Ps::prop($p, 'name'), $name)));
            $state->profile->pieces = $without(Ps::prop($state->profile, 'pieces'));
            $state->lock['pieces'] = $without($state->lock['pieces'] ?? []);
            $prefix = $name.'.';
            $options = Ps::prop($state->profile, 'pieceOptions');
            if ($options instanceof \stdClass) {
                $state->profile->pieceOptions = (object) array_filter(get_object_vars($options), fn ($id) => ! str_starts_with(mb_strtolower((string) $id), $prefix), ARRAY_FILTER_USE_KEY);
            }
            if (is_array($state->lock['options'] ?? null)) {
                $state->lock['options'] = array_filter($state->lock['options'], fn ($id) => ! str_starts_with(mb_strtolower((string) $id), $prefix), ARRAY_FILTER_USE_KEY);
            }
            $gone = [];
            $all = $state->resolvePieces($catalog, $this->kitRoot, [], $gone);
            foreach ($gone as $g) {
                $lines[] = "warning  the kit no longer has the installed piece '$g': its part of the shared JSON files is not in the rebuilt ones";
            }
            foreach (PieceFiles::rebuildShared($state, $all, PieceFiles::values($state, $all, $state->options()), $dry) as $rel => $outcome) {
                if ($outcome === 'conflict') {
                    $kitNew[] = $rel;
                }
                if (($line = PieceFiles::line($rel, $outcome)) !== null) {
                    $lines[] = $line;
                }
            }

            if (! $dry) {
                $state->save();
            }
        } catch (KitException $e) {
            // Half way: some files are deleted and nothing is recorded. Say how to go back.
            throw $dry ? $e : new KitException($e->getMessage()."\n".PieceFiles::UNDO, 0, $e);
        }

        $commit = null;
        if (! $dry) {
            $state->commit("feat(kit): remove $name");
            $commit = $state->head();
        }

        return ['piece' => $name, 'dryRun' => $dry, 'deleted' => $deleted, 'kept' => $kept, 'kitNew' => $kitNew, 'lines' => $lines, 'commit' => $commit];
    }
}
