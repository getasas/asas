<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\Events;
use Kit\Install\Installer;
use Kit\KitException;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Project\DryRun;
use Kit\Project\NewProjectInput;
use Kit\Project\NewProjectPreparer;
use Kit\Project\NewProjectRefused;
use Kit\Project\PathLimit;
use Kit\Support\Json;
use Kit\Support\LocalDate;
use Kit\Support\Ps;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit new`: the same inputs, checks and install as the PowerShell installer. --dry-run shows what would be installed;
 * --events <file> writes the progress as NDJSON (docs/KIT-EVENTS.md).
 */
#[AsCommand(name: 'new', description: 'Create a project from the kit (--dry-run: check and show what would be installed)')]
final class NewCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::OPTIONAL, 'Project name, kebab-case (or --name)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Project name, kebab-case')
            ->addOption('client', null, InputOption::VALUE_REQUIRED, 'Client name (default: Client)')
            ->addOption('destination', null, InputOption::VALUE_REQUIRED, 'Folder the project folder is created in (default: the current folder)')
            ->addOption('module', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Optional module to add (repeatable, or comma-separated)')
            ->addOption('without', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Preset module to leave out (repeatable, or comma-separated)')
            ->addOption('gateway', null, InputOption::VALUE_REQUIRED, 'Short for --option payments.driver=<name>; adds the payments module')
            ->addOption('option', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Module option module.key=value (repeatable)')
            ->addOption('preset', null, InputOption::VALUE_REQUIRED, 'standard (default) or bare')
            ->addOption('country', null, InputOption::VALUE_REQUIRED, 'Country code with data in the kit (default: sa)')
            ->addOption('workspace', null, InputOption::VALUE_REQUIRED, 'What the project gets beside the backend: full (default: AI rules, skills and hooks, docs, tools) or none (no AI layer)')
            ->addOption('plan', null, InputOption::VALUE_REQUIRED, 'A plan file (docs/PLAN-FILE.md); then give none of name, client, module, without, gateway, option, preset, country')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Check and show what would be installed; create nothing')
            ->addOption('skip-install', null, InputOption::VALUE_NONE, 'Do not run composer and artisan in the new project')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON (with --dry-run)')
            ->addOption('events', null, InputOption::VALUE_REQUIRED, 'Append progress events (NDJSON, docs/KIT-EVENTS.md) to this file; raw tool output goes to <file>.log, a <file>.cancel file cancels')
            ->addOption('replace-failed', null, InputOption::VALUE_NONE, 'Delete the target first when it is an unfinished install (it has the .kit-incomplete marker)')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Creation date to write (YYYY-MM-DD) instead of today on this machine; for tests and repeatable runs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $eventsFile = $input->getOption('events');
        $eventsFile = $eventsFile === null || $eventsFile === '' ? null : Ps::resolvePath((string) $eventsFile, (string) getcwd());
        $events = null;
        try {
            $events = new Events($eventsFile, fn (string $text) => $output->write($text, false, OutputInterface::OUTPUT_RAW));
        } catch (KitException $e) {
            return $this->refused($output, $errorOutput, $json, [$e->getMessage()], [$e->getMessage()], []);
        }

        try {
            $date = $input->getOption('date');
            if ($date !== null && ! LocalDate::valid((string) $date)) {
                throw new KitException('--date must be a date written as '.LocalDate::FORMAT.": $date");
            }
            $in = $this->input($input);
            $prepared = (new NewProjectPreparer(Paths::kitRoot(), (string) getcwd()))->prepare($in);
            // Before anything is created: on Windows a folder that is too deep fails at git, at the very end (PathLimit).
            $deep = PathLimit::refusal(Paths::kitRoot(), $prepared->target, $prepared->modules);
            if ($deep !== null) {
                throw new NewProjectRefused([$deep], [$deep], $prepared->warnings);
            }
        } catch (NewProjectRefused $e) {
            $this->refusalEvent($events, $e->errors, $e->warnings, $e->errorCode);

            return $this->refused($output, $errorOutput, $json, $e->lines, $e->errors, $e->warnings);
        } catch (KitException $e) {
            $this->refusalEvent($events, [$e->getMessage()], [], 'E_REFUSED');

            return $this->refused($output, $errorOutput, $json, explode("\n", $e->getMessage()), [$e->getMessage()], []);
        }

        if (! $in->dryRun) {
            $this->warnings($output, $prepared->warnings);
            $say = function (string $line, string $style = 'info') use ($output, $errorOutput): void {
                $color = ['step' => 'cyan', 'warn' => 'yellow', 'error' => 'red', 'ok' => 'green'][$style] ?? null;
                $text = OutputFormatter::escape($line);
                ($style === 'error' ? $errorOutput : $output)->writeln($color === null ? $text : "<fg=$color>$text</>");
            };

            $runner = new Runner();

            return (new Installer(Paths::kitRoot(), $events, $say, $runner, new LocalDate($date === null ? null : (string) $date, $runner)))->install($prepared, $in->skipInstall);
        }

        $dry = new DryRun($prepared);
        if ($json) {
            $output->writeln(Json::encode($dry->toArray()), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }
        $this->warnings($output, $prepared->warnings);
        foreach ($dry->lines() as $line) {
            $output->writeln($line, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    private function input(InputInterface $input): NewProjectInput
    {
        $argument = $input->getArgument('name');
        $option = $input->getOption('name');
        if ($argument !== null && $option !== null) {
            throw new KitException('Give the name once: as the argument or with --name.');
        }
        $split = fn (array $items) => array_values(array_filter(
            array_map('trim', explode(',', implode(',', array_map('strval', $items)))),
            fn ($s) => $s !== '',
        ));

        return new NewProjectInput(
            name: $argument ?? $option,
            client: $input->getOption('client'),
            destination: $input->getOption('destination'),
            modules: $split($input->getOption('module')),
            without: $split($input->getOption('without')),
            gateway: $input->getOption('gateway'),
            options: array_values(array_map('strval', $input->getOption('option'))),
            preset: $input->getOption('preset'),
            country: $input->getOption('country'),
            plan: $input->getOption('plan'),
            dryRun: (bool) $input->getOption('dry-run'),
            skipInstall: (bool) $input->getOption('skip-install'),
            replaceFailed: (bool) $input->getOption('replace-failed'),
            workspace: $input->getOption('workspace'),
        );
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     */
    private function refused(OutputInterface $output, OutputInterface $errorOutput, bool $json, array $lines, array $errors, array $warnings): int
    {
        if ($json) {
            $output->writeln(Json::encode(['ok' => false, 'errors' => $errors, 'warnings' => $warnings]), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }
        $this->warnings($output, $warnings);
        foreach ($lines as $line) {
            $errorOutput->writeln('<fg=red>'.OutputFormatter::escape($line).'</>');
        }

        return Command::FAILURE;
    }

    /**
     * A refusal as the one final event of the run (no start line: nothing was created).
     *
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     */
    private function refusalEvent(?Events $events, array $errors, array $warnings, string $code): void
    {
        $events?->finish('error', implode("\n", $errors), ['target' => null, 'kept' => false, 'log' => null, 'errors' => $errors, 'warnings' => $warnings], $code);
    }

    /** @param list<string> $warnings */
    private function warnings(OutputInterface $output, array $warnings): void
    {
        foreach ($warnings as $w) {
            $output->writeln('<fg=yellow>'.OutputFormatter::escape($w).'</>');
        }
    }
}
