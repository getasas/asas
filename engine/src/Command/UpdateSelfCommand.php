<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\KitException;
use Kit\KitInstall;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Program;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `update-self`: moves the kit folder (a git checkout) to a newer version tag, or to the one given with --to.
 * A kit installed by Composer is not moved by this command: it says to run `composer global update asas/asas`.
 * A kit on `main` is fast-forwarded instead. It reads from the remote only (fetch, ls-remote); it never pushes.
 *
 * It refuses, before it changes anything, when the kit folder is not a git checkout, has uncommitted changes to
 * tracked files, or is neither on a tag nor on `main`.
 *
 * After the checkout the files of the engine on disk are the new version while this process still runs the old one,
 * so the code after the checkout uses only what is already loaded (this class, Runner, plain PHP functions).
 */
#[AsCommand(name: 'update-self', description: 'Move the kit folder to a newer version tag (or the one given with --to); never pushes')]
final class UpdateSelfCommand extends Command
{
    public const MAIN = 'main';

    private Runner $runner;

    private string $root = '';

    private string $git = '';

    /**
     * @param  string|null  $kitRoot  the kit folder to update (tests pass their own)
     */
    public function __construct(private readonly ?string $kitRoot = null, ?Runner $runner = null)
    {
        parent::__construct();
        $this->runner = $runner ?? new Runner();
    }

    protected function configure(): void
    {
        $this
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'The tag to move to (for example v1.2.0), or "main"; default: the newest version tag, or the newest main when the kit is on main')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Say what would change; fetch nothing and change nothing')
            ->addOption('remote', null, InputOption::VALUE_REQUIRED, 'The git remote to read from', 'origin');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $raw = OutputInterface::OUTPUT_RAW;
        $say = static function (string $line) use ($output, $raw): void {
            $output->writeln($line, $raw);
        };

        try {
            return $this->update(
                $input->getOption('to'),
                (string) $input->getOption('remote'),
                (bool) $input->getOption('dry-run'),
                $say,
            );
        } catch (KitException $e) {
            $say(Program::name().' update-self: '.$e->getMessage());

            return Command::FAILURE;
        }
    }

    /** @param  callable(string): void  $say */
    private function update(mixed $to, string $remote, bool $dryRun, callable $say): int
    {
        $this->root = $this->kitRoot ?? Paths::kitRoot();
        $root = $this->root;

        // Composer replaces its own folder at every update; this command never touches it.
        if (KitInstall::isComposer($root)) {
            $say('This copy was installed with Composer, and Composer updates it. Run:');
            $say('    composer global update asas/asas');
            $say('(Installed in a project instead of globally? Run `composer update asas/asas` in that project.)');
            $say('Then run `'.Program::command('install-skills').'` again, so Claude Code gets the new copies of the skills.');

            return Command::SUCCESS;
        }

        if ($to !== null && ! self::isSafeRef((string) $to)) {
            throw new KitException('"'.$to.'" is not a tag name. Fix: pass a tag such as v1.2.0, or main.');
        }
        if (! self::isSafeRef($remote)) {
            throw new KitException('"'.$remote.'" is not a remote name. Fix: pass the name of a git remote, such as origin.');
        }
        $to = $to === null ? null : (string) $to;

        $git = $this->runner->findGit();
        if ($git === null) {
            throw new KitException('git was not found on the PATH. Fix: install git, then run the command again.');
        }
        $this->git = $git;

        // 1. The kit folder must be the top of a git checkout (not a copied folder, not a folder inside another repository).
        [$code, $lines] = $this->git(['rev-parse', '--show-toplevel']);
        if ($code !== 0 || ! self::samePath($lines[0] ?? '', $root)) {
            throw new KitException("The kit folder is not a git checkout: $root. ".Program::name()." update-self only updates a kit that was cloned with git. Fix: update it the way it was installed: `composer global update asas/asas` for a Composer install, or `git pull` in a clone.");
        }

        // 2. On a tag, or on main. Anything else is someone's work in progress: leave it alone.
        [$code, $lines] = $this->git(['symbolic-ref', '--quiet', '--short', 'HEAD']);
        $branch = $code === 0 ? trim($lines[0] ?? '') : null;
        $currentTag = null;
        if ($branch === null) {
            // Every tag on HEAD, not only the one `git describe` picks: a version tag wins over another name.
            [$code, $lines] = $this->git(['tag', '--points-at', 'HEAD']);
            $onHead = $code === 0 ? array_values(array_filter(array_map('trim', $lines), static fn (string $t): bool => $t !== '')) : [];
            $currentTag = self::newestVersionTag($onHead) ?? ($onHead[0] ?? null);
        }
        if ($branch !== self::MAIN && $currentTag === null) {
            $where = $branch !== null ? "on the branch \"$branch\"" : 'on a commit that is not a version tag';

            throw new KitException("The kit folder is $where. ".Program::name()." update-self only moves a kit that is on a version tag or on main. Fix: run `git checkout main` (or `git checkout <tag>`) in $root, then run the command again.");
        }
        $current = $branch ?? $currentTag;

        // 3. No uncommitted change to a tracked file. Untracked files (a saved plan, notes) do not block: git itself
        // refuses the checkout when one of them would be overwritten.
        [$code, $lines] = $this->git(['status', '--porcelain', '--untracked-files=no']);
        if ($code !== 0) {
            throw new KitException('git status failed in '.$root.":\n".implode("\n", $lines));
        }
        $dirty = array_values(array_filter($lines, static fn (string $l): bool => trim($l) !== ''));
        if ($dirty !== []) {
            $shown = array_slice($dirty, 0, 10);
            $more = count($dirty) - count($shown);

            throw new KitException("The kit folder has uncommitted changes, so nothing was updated:\n  ".implode("\n  ", $shown)
                .($more > 0 ? "\n  ... and $more more" : '')
                ."\nFix: commit them, or undo them with `git restore <file>`, in $root. Then run the command again.");
        }

        // 4. What the remote has. A dry run asks the remote without writing anything; a real run fetches.
        if ($dryRun) {
            [$code, $lines] = $this->git(['ls-remote', '--tags', '--refs', $remote]);
            if ($code !== 0) {
                throw new KitException("Could not read the tags of the remote \"$remote\":\n".implode("\n", $lines));
            }
            $tags = [];
            foreach ($lines as $line) {
                if (preg_match('~^[0-9a-f]+\s+refs/tags/(.+)$~', trim($line), $m)) {
                    $tags[] = $m[1];
                }
            }
        } else {
            $say("Fetching tags from \"$remote\" ...");
            [$code, $lines] = $this->git(['fetch', '--tags', $remote]);
            if ($code !== 0) {
                throw new KitException("Could not fetch from the remote \"$remote\", so nothing was updated:\n".implode("\n", $lines));
            }
            [$code, $lines] = $this->git(['tag', '--list']);
            if ($code !== 0) {
                throw new KitException("git tag failed:\n".implode("\n", $lines));
            }
            $tags = array_values(array_filter(array_map('trim', $lines), static fn (string $t): bool => $t !== ''));
        }

        // 5. Where to go.
        if ($to === null) {
            if ($branch === self::MAIN) {
                $target = self::MAIN;
            } else {
                $newest = self::newestVersionTag($tags);
                if ($newest === null) {
                    throw new KitException("The remote \"$remote\" has no version tag (like v1.2.0). Fix: pass the tag with --to <tag>, or --to main.");
                }
                if ($newest === $currentTag || (self::isVersionTag($currentTag) && ! self::isNewer($newest, $currentTag))) {
                    $say("The kit is already on the newest version: $currentTag.");

                    return Command::SUCCESS;
                }
                $target = $newest;
            }
        } else {
            $target = $to;
            if ($target !== self::MAIN && ! in_array($target, $tags, true)) {
                $known = self::sortedVersionTags($tags);

                throw new KitException("The tag \"$target\" does not exist on the remote \"$remote\". "
                    .($known === [] ? 'It has no version tag.' : 'Newest tags: '.implode(', ', array_slice($known, 0, 5)).'.'));
            }
        }

        return $target === self::MAIN
            ? $this->toMain($current, $branch === self::MAIN, $remote, $dryRun, $say)
            : $this->toTag($current, $target, $dryRun, $say);
    }

    /** @param  callable(string): void  $say */
    private function toTag(string $current, string $tag, bool $dryRun, callable $say): int
    {
        if ($current === $tag) {
            $say("The kit is already on $tag.");

            return Command::SUCCESS;
        }
        $older = self::isVersionTag($current) && self::isVersionTag($tag) && self::isNewer($current, $tag);
        if ($dryRun) {
            $say("DRY RUN: would move the kit from $current to $tag".($older ? ' (an older version)' : '').'. Nothing was changed.');

            return Command::SUCCESS;
        }

        // The same commit under another name (a second tag on HEAD, or main at that tag): nothing to move.
        [$code, $lines] = $this->git(['rev-parse', '--verify', '--quiet', 'refs/tags/'.$tag.'^{commit}']);
        $tagCommit = $code === 0 ? trim($lines[0] ?? '') : '';
        [$code, $lines] = $this->git(['rev-parse', 'HEAD']);
        if ($tagCommit !== '' && $code === 0 && $tagCommit === trim($lines[0] ?? '')) {
            $say("The kit is already on $tag.");

            return Command::SUCCESS;
        }

        // A tag from before the engine has no kit command: moving there would leave the user without `kit`.
        [$code] = $this->git(['cat-file', '-e', 'refs/tags/'.$tag.':engine/bin/kit']);
        if ($code !== 0) {
            throw new KitException("$tag has no kit command (engine/bin/kit); the kit stays on $current. Fix: pick a newer tag with --to <tag>, or --to main.");
        }

        [$code, $lines] = $this->git(['-c', 'advice.detachedHead=false', 'checkout', '--quiet', 'refs/tags/'.$tag]);
        if ($code !== 0) {
            throw new KitException("git could not move the kit to $tag; it is still on $current:\n".implode("\n", $lines));
        }
        $say("The kit moved from $current to $tag".($older ? ' (an older version)' : '').'.');
        $this->after($say);

        return Command::SUCCESS;
    }

    /** @param  callable(string): void  $say */
    private function toMain(string $current, bool $onMain, string $remote, bool $dryRun, callable $say): int
    {
        if ($dryRun) {
            [$code, $lines] = $this->git(['ls-remote', $remote, 'refs/heads/'.self::MAIN]);
            $remoteHead = $code === 0 && preg_match('~^([0-9a-f]+)\s~', trim($lines[0] ?? '').' ', $m) ? $m[1] : null;
            if ($remoteHead === null) {
                throw new KitException("Could not read the branch main of the remote \"$remote\":\n".implode("\n", $lines));
            }
            [$code, $lines] = $this->git(['rev-parse', '--verify', '--quiet', 'refs/heads/'.self::MAIN]);
            $localHead = $code === 0 ? trim($lines[0] ?? '') : null;
            if ($onMain && $localHead === $remoteHead) {
                $say('DRY RUN: main is already the newest. Nothing would change.');
            } else {
                $say('DRY RUN: would '.($onMain ? '' : "switch from $current to main and ").'fast-forward main to '.substr($remoteHead, 0, 7).'. Nothing was changed.');
            }

            return Command::SUCCESS;
        }

        if (! $onMain) {
            [$code, $lines] = $this->git(['checkout', '--quiet', self::MAIN]);
            if ($code !== 0) {
                throw new KitException("git could not switch the kit to main; it is still on $current:\n".implode("\n", $lines));
            }
        }
        [, $lines] = $this->git(['rev-parse', 'HEAD']);
        $before = trim($lines[0] ?? '');
        [$code, $lines] = $this->git(['merge', '--ff-only', '--quiet', "refs/remotes/$remote/".self::MAIN]);
        if ($code !== 0) {
            throw new KitException("main could not be fast-forwarded: the local main has commits the remote \"$remote\" does not have, or the remote has no main. Nothing was merged"
                .($onMain ? '' : '; the kit is now on the local main')
                .".\n".implode("\n", $lines));
        }
        [, $lines] = $this->git(['rev-parse', 'HEAD']);
        $after = trim($lines[0] ?? '');
        if ($onMain && $before === $after) {
            $say('The kit is already on the newest main ('.substr($after, 0, 7).').');

            return Command::SUCCESS;
        }
        $say($onMain
            ? 'main moved from '.substr($before, 0, 7).' to '.substr($after, 0, 7).'.'
            : "The kit moved from $current to main, now at ".substr($after, 0, 7).'.');
        $this->after($say);

        return Command::SUCCESS;
    }

    /** @param  callable(string): void  $say */
    private function after(callable $say): void
    {
        $versionFile = $this->root.DIRECTORY_SEPARATOR.'VERSION';
        $version = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : '';
        if ($version !== '') {
            $say("VERSION file: $version");
        }
        $say('Next: run `'.Program::command('install-skills').'` to refresh the copies of the kit\'s skills in your Claude skills folder.');
    }

    /**
     * @param  list<string>  $args
     * @return array{0:int, 1:list<string>} exit code, output lines
     */
    private function git(array $args): array
    {
        return $this->runner->capture(array_merge([$this->git], $args), $this->root);
    }

    /** A ref name that is safe to hand to git as an argument: no leading dash, no "..", no spaces or shell characters. */
    public static function isSafeRef(string $name): bool
    {
        return preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]*$~', $name) === 1 && ! str_contains($name, '..');
    }

    /** v1.2.0, v1.2, 1.2.0: a released version. A tag with a suffix (v1.2.0-rc1) is not picked by itself. */
    public static function isVersionTag(?string $tag): bool
    {
        return $tag !== null && preg_match('~^v?\d+\.\d+(\.\d+)?$~', $tag) === 1;
    }

    public static function isNewer(string $a, string $b): bool
    {
        return version_compare(ltrim($a, 'v'), ltrim($b, 'v'), '>');
    }

    /**
     * @param  list<string>  $tags
     * @return list<string> the version tags, newest first
     */
    public static function sortedVersionTags(array $tags): array
    {
        $versions = array_values(array_filter($tags, static fn (string $t): bool => self::isVersionTag($t)));
        usort($versions, static fn (string $a, string $b): int => version_compare(ltrim($b, 'v'), ltrim($a, 'v')));

        return $versions;
    }

    /** @param  list<string>  $tags */
    public static function newestVersionTag(array $tags): ?string
    {
        return self::sortedVersionTags($tags)[0] ?? null;
    }

    /** The same folder, whatever the slashes and (on Windows) the letter case. */
    public static function samePath(string $a, string $b): bool
    {
        $norm = static function (string $p): string {
            $real = realpath(trim($p));
            $p = str_replace('\\', '/', $real !== false ? $real : trim($p));
            $p = rtrim($p, '/');

            return DIRECTORY_SEPARATOR === '\\' ? mb_strtolower($p) : $p;
        };

        return trim($a) !== '' && $norm($a) === $norm($b);
    }
}
