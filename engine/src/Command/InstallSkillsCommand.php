<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\Fs;
use Kit\KitException;
use Kit\Paths;
use Kit\Program;
use Kit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `install-skills`: the engine twin of the PowerShell skill installer. Copies the kit's own skills into the user's Claude skills
 * folder, replacing older copies, so "let's start a Laravel app" and "read this BRD" work from any folder.
 */
#[AsCommand(name: 'install-skills', description: 'Copy the kit\'s own skills (start-laravel-app, brd-to-plan) into your Claude skills folder; run it again after every update')]
final class InstallSkillsCommand extends Command
{
    /** One name per skill: add a name here to install a later skill too. */
    public const SKILLS = ['start-laravel-app', 'brd-to-plan'];

    /** @param  string|null  $kitRoot  the kit folder to copy from (tests pass their own) */
    public function __construct(private readonly ?string $kitRoot = null)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be copied and replaced; change nothing')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Say for each skill whether Claude Code has it and whether the copy is the current one; change nothing')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON (the web page reads it)')
            ->addOption('target', null, InputOption::VALUE_REQUIRED, 'The skills folder to copy into (default: the user\'s Claude skills folder)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $raw = OutputInterface::OUTPUT_RAW;
        $kitRoot = $this->kitRoot ?? Paths::kitRoot();
        $dryRun = (bool) $input->getOption('dry-run');
        $check = (bool) $input->getOption('check');
        $json = (bool) $input->getOption('json');
        // With --json the only thing printed is the JSON.
        $say = static function (string $line) use ($output, $raw, $json): void {
            if (! $json) {
                $output->writeln($line, $raw);
            }
        };
        $report = ['target' => null, 'skills' => [], 'error' => null];

        try {
            $target = $input->getOption('target');
            $skillsDir = is_string($target) && $target !== '' ? rtrim($target, '/\\') : self::defaultSkillsFolder();
            $report['target'] = $skillsDir;

            // Every source is checked before anything is copied, as the script does.
            $sources = [];
            foreach (self::SKILLS as $name) {
                $source = $kitRoot.DIRECTORY_SEPARATOR.'.claude'.DIRECTORY_SEPARATOR.'skills'.DIRECTORY_SEPARATOR.$name;
                if (! is_file($source.DIRECTORY_SEPARATOR.'SKILL.md')) {
                    throw new KitException("Skill not found: $source. Fix: update the kit (".Program::command('update-self').') or check that it is complete.');
                }
                $sources[$name] = $source;
            }

            foreach ($sources as $name => $source) {
                $to = $skillsDir.DIRECTORY_SEPARATOR.$name;
                $exists = file_exists($to) || Fs::isLink($to);
                $own = self::samePath($to, $source);
                $state = $own ? 'own' : (! $exists ? 'missing' : (self::treeHash($to) === self::treeHash($source) ? 'current' : 'old'));
                $report['skills'][] = ['name' => $name, 'path' => $to, 'state' => $state];
                if ($check) {
                    $say(match ($state) {
                        'own' => "$name: this is the kit's own copy ($to).",
                        'missing' => "$name: not installed in $skillsDir.",
                        'current' => "$name: installed, up to date ($to).",
                        default => "$name: installed, but an older copy ($to). Run `".Program::command('install-skills').'` to replace it.',
                    });

                    continue;
                }
                // The target is the kit's own skill folder: removing it would delete the source before the copy.
                if ($own) {
                    $say("Skipped: $to is already the kit's own copy of $name.");

                    continue;
                }
                if ($dryRun) {
                    $say("DRY RUN: would copy $source -> $to");
                    if ($exists) {
                        $say("An installed copy of $name exists and would be replaced.");
                    }

                    continue;
                }
                if ($exists) {
                    Fs::removeTree($to);
                }
                if (! is_file($source.DIRECTORY_SEPARATOR.'SKILL.md')) {
                    throw new KitException("Skill not found when copying: $source. Nothing more was copied. Fix: check the kit folder, then run the command again.");
                }
                Fs::copyTree($source, $to);
                $report['skills'][array_key_last($report['skills'])]['state'] = 'installed';
                $say("Installed: $to");
            }
        } catch (KitException $e) {
            $report['error'] = $e->getMessage();
            if ($json) {
                $output->writeln(Json::encode(['ok' => false] + $report), $raw);
            } else {
                $output->writeln(Program::name().' install-skills: '.$e->getMessage(), $raw);
            }

            return Command::FAILURE;
        }

        if ($json) {
            $output->writeln(Json::encode(['ok' => true] + $report), $raw);
        } elseif (! $dryRun && ! $check) {
            $say('The skills ask `'.Program::command('path').'` where the kit is, so there is nothing to set up.');
            $say('Restart Claude Code to load the new copies.');
            $say('Run `'.Program::command('install-skills').'` again after every update of the kit: the copies do not update themselves.');
        }

        return Command::SUCCESS;
    }

    /** One hash for a folder: the names and contents of its files, in order. Same hash, same copy. */
    private static function treeHash(string $dir): string
    {
        $parts = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                // Line endings are not a difference: a copy made on Windows may have CRLF.
                $parts[$rel] = md5(str_replace("\r\n", "\n", (string) file_get_contents($file->getPathname())));
            }
        }
        ksort($parts);

        return md5(json_encode($parts, JSON_THROW_ON_ERROR));
    }

    /** The same folder, whatever the slashes, links and (on Windows) the letter case. A missing folder is not the same. */
    public static function samePath(string $a, string $b): bool
    {
        $ra = realpath($a);
        $rb = realpath($b);
        if ($ra === false || $rb === false) {
            return false;
        }
        $norm = static function (string $p): string {
            $p = rtrim(str_replace('\\', '/', $p), '/');

            return DIRECTORY_SEPARATOR === '\\' ? mb_strtolower($p) : $p;
        };

        return $norm($ra) === $norm($rb);
    }

    /**
     * The user's Claude skills folder: <CLAUDE_CONFIG_DIR>/skills when that variable is set, else <home>/.claude/skills
     * (USERPROFILE on Windows, HOME elsewhere).
     */
    public static function defaultSkillsFolder(): string
    {
        $config = getenv('CLAUDE_CONFIG_DIR');
        if (is_string($config) && $config !== '') {
            return rtrim($config, '/\\').DIRECTORY_SEPARATOR.'skills';
        }
        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');
        if (! is_string($home) || $home === '') {
            $home = getenv('HOME'); // Git Bash on Windows sets both; a bare shell may set only this one
        }
        if (! is_string($home) || $home === '') {
            throw new KitException('Cannot find your home folder. Fix: pass the skills folder with --target <dir>.');
        }

        return rtrim($home, '/\\').DIRECTORY_SEPARATOR.'.claude'.DIRECTORY_SEPARATOR.'skills';
    }
}
