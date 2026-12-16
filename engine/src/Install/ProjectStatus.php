<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Program;
use Kit\Support\Ps;

/**
 * `kit status`: what a project has against what the kit has today. Reads only; nothing is written.
 *   - installed: every module and piece with its recorded version and the kit's version
 *   - edited: files of pieces whose content differs from the hash in kit.lock.json; deleted: the ones not on disk
 *   - kitNew: <file>.kit-new files waiting to be merged by hand
 *   - available: ready pieces the kit has that the project does not
 */
final class ProjectStatus
{
    /**
     * @return array<string,mixed>
     */
    public static function of(string $kitRoot, string $project, ?Runner $runner = null): array
    {
        $runner ??= new Runner();
        $state = ProjectState::open($project, $runner);
        $state->requireFileHashes('status');
        $catalog = new Catalog(Paths::modulesOptional($kitRoot));

        $installed = [];
        foreach ($state->names() as $name) {
            $kind = Ps::contains($state->moduleNames(), $name) ? 'module' : ($catalog->has($name) ? $catalog->kind($name) : 'piece');
            $have = (string) $state->version($name);
            $kit = $catalog->has($name) ? Ps::str(Ps::prop($catalog->rawInfo($name), 'version')) : null;
            $installed[] = [
                'name' => $name,
                'kind' => $kind,
                'installed' => $have,
                'kit' => $kit,
                'state' => match (true) {
                    $kit === null => 'gone',
                    version_compare($kit, $have, '>') => 'behind',
                    version_compare($kit, $have, '<') => 'ahead',
                    default => 'current',
                },
            ];
        }

        $edited = [];
        $deleted = [];
        $kitNew = [];
        foreach ($state->files() as $rel => $file) {
            $rel = (string) $rel;
            $disk = PieceFiles::hashFile($state->path($rel));
            if (is_file($state->path($rel).PieceFiles::NEW_SUFFIX)) {
                $kitNew[] = $rel.PieceFiles::NEW_SUFFIX;
            }
            if (in_array($rel, PieceFiles::LIVING, true)) {
                continue;
            }
            if ($disk === null) {
                $deleted[] = ['file' => $rel, 'piece' => (string) ($file['piece'] ?? '')];
            } elseif ($disk !== ($file['sha256'] ?? null)) {
                $edited[] = ['file' => $rel, 'piece' => (string) ($file['piece'] ?? '')];
            }
        }

        $available = [];
        foreach ($catalog->names() as $name) {
            if ($state->has($name)) {
                continue;
            }
            $info = $catalog->rawInfo($name);
            if (mb_strtolower(Catalog::status($info)) !== 'ready') {
                continue;
            }
            $summary = Ps::str(Ps::prop($info, 'summary'));
            $available[] = [
                'name' => $name,
                'kind' => $catalog->kind($name),
                'version' => Ps::str(Ps::prop($info, 'version')),
                'summary' => $summary !== '' ? $summary : Ps::str(Ps::prop($info, 'description')),
            ];
        }

        $kit = is_array($state->lock['kit'] ?? null) ? $state->lock['kit'] : [];

        return [
            'project' => (string) ($state->lock['project'] ?? basename($state->root)),
            'target' => $state->root,
            'lockVersion' => (int) ($state->lock['lockVersion'] ?? 1),
            'createdWith' => ['version' => $kit['version'] ?? null, 'commit' => $kit['commit'] ?? null],
            'lastUpdate' => $state->lock['lastUpdate'] ?? null,
            'kit' => ['version' => PieceFiles::kitVersion($kitRoot), 'commit' => PieceFiles::kitCommit($kitRoot, $runner)],
            'installed' => $installed,
            'edited' => $edited,
            'deleted' => $deleted,
            'kitNew' => $kitNew,
            'available' => $available,
        ];
    }

    /** "1.0.0 (abc1234)"; the commit is left out when the kit is not a git checkout (a Composer install has none to name). */
    private static function kitLabel(mixed $version, mixed $commit): string
    {
        $label = is_string($version) && $version !== '' ? $version : '?';
        if (is_string($commit) && $commit !== '' && $commit !== Adopter::UNKNOWN) {
            $label .= ' ('.$commit.')';
        }

        return $label;
    }

    /**
     * The same report as plain lines.
     *
     * @param  array<string,mixed>  $s  the result of of()
     * @return list<string>
     */
    public static function lines(array $s): array
    {
        $out = [];
        $out[] = "Project {$s['project']}: created with kit ".self::kitLabel($s['createdWith']['version'] ?? null, $s['createdWith']['commit'] ?? null).'; the kit is now '.self::kitLabel($s['kit']['version'] ?? null, $s['kit']['commit'] ?? null);
        $out[] = '';
        $out[] = 'Installed:';
        foreach ($s['installed'] as $i) {
            $note = match ($i['state']) {
                'behind' => "  kit has {$i['kit']}".($i['kind'] === 'module' ? ' (a backend module is not updated)' : ' ('.Program::command('update').')'),
                'ahead' => "  kit has {$i['kit']} (older than the project)",
                'gone' => '  the kit no longer has it',
                default => '',
            };
            $out[] = sprintf('  %-8s %-24s %s%s', $i['kind'], $i['name'], $i['installed'], $note);
        }
        $out[] = '';
        $out[] = 'Files edited since the kit wrote them: '.($s['edited'] === [] ? 'none' : count($s['edited']));
        foreach ($s['edited'] as $e) {
            $out[] = "  {$e['file']}  ({$e['piece']})";
        }
        if ($s['deleted'] !== []) {
            $out[] = 'Files deleted in the project: '.count($s['deleted']);
            foreach ($s['deleted'] as $e) {
                $out[] = "  {$e['file']}  ({$e['piece']})";
            }
        }
        if ($s['kitNew'] !== []) {
            $out[] = 'Kit versions waiting to be merged by hand (then delete them): '.count($s['kitNew']);
            foreach ($s['kitNew'] as $f) {
                $out[] = "  $f";
            }
        }
        $out[] = '';
        $out[] = 'In the kit, not in the project: '.($s['available'] === [] ? 'none' : count($s['available']));
        foreach ($s['available'] as $a) {
            $out[] = sprintf('  %-8s %-24s %s  %s', $a['kind'], $a['name'], $a['version'], $a['summary']);
        }

        return $out;
    }
}
