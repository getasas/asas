<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\Adder;
use Kit\Install\Events;
use Kit\KitException;
use Kit\Paths;
use Kit\Process\Runner;
use Kit\Program;
use Kit\Support\Ps;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit add`: puts a piece into a project that exists. A backend module is installed as the PowerShell module script does; a piece
 * of another kind (ai, docs, tool, mcp) gets its files and the shared JSON files are rebuilt. One commit.
 */
#[AsCommand(name: 'add', description: 'Add a module or a piece to a project that exists (run in the project, or with --project)')]
final class AddCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('piece', InputArgument::IS_ARRAY, 'Module or piece to add (several, or comma-separated)')
            ->projectOption()
            ->addOption('option', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Option piece.key=value of a piece being added (repeatable)')
            ->addOption('gateway', null, InputOption::VALUE_REQUIRED, 'Short for --option payments.driver=<name>; adds the payments module')
            ->addOption('acknowledge', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Name of a legal piece, or id of a legal option, the client confirmed (repeatable)')
            ->addOption('skip-install', null, InputOption::VALUE_NONE, 'Do not run composer and artisan in the project')
            ->addOption('events', null, InputOption::VALUE_REQUIRED, 'Append progress events (NDJSON, docs/KIT-EVENTS.md) to this file; raw tool output goes to <file>.log, a <file>.cancel file cancels');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $this->errorOutput($output);
        $split = fn (array $items) => array_values(array_filter(
            array_map('trim', explode(',', implode(',', array_map('strval', $items)))),
            fn ($s) => $s !== '',
        ));
        $events = null;
        try {
            $eventsFile = $input->getOption('events');
            $eventsFile = $eventsFile === null || $eventsFile === '' ? null : Ps::resolvePath((string) $eventsFile, (string) getcwd());
            $events = new Events($eventsFile, fn (string $text) => $output->write($text, false, OutputInterface::OUTPUT_RAW));
            $names = $split($input->getArgument('piece'));
            if ($names === [] && ! Ps::truthy((string) $input->getOption('gateway'))) {
                throw new KitException('Name the module or piece to add: '.Program::command('add').' <piece>. `'.Program::command('status').'` lists what the kit has that the project does not.');
            }
            $say = function (string $line, string $style = 'info') use ($output, $errorOutput): void {
                $color = ['step' => 'cyan', 'warn' => 'yellow', 'error' => 'red', 'ok' => 'green'][$style] ?? null;
                $text = OutputFormatter::escape($line);
                ($style === 'error' ? $errorOutput : $output)->writeln($color === null ? $text : "<fg=$color>$text</>");
            };

            return (new Adder(Paths::kitRoot(), $events, $say, new Runner()))->add(
                $this->project($input),
                $names,
                array_values(array_map('strval', $input->getOption('option'))),
                $input->getOption('gateway'),
                $split($input->getOption('acknowledge')),
                (bool) $input->getOption('skip-install'),
            );
        } catch (KitException $e) {
            // A refusal: nothing was written. It is the one final event of the run, as `kit new` does.
            if ($events !== null && ! $events->finished()) {
                $events->finish('error', $e->getMessage(), ['target' => null, 'kept' => false, 'log' => null, 'errors' => [$e->getMessage()], 'warnings' => []], Events::codeOf($e->getMessage()) ?? 'E_REFUSED');
            }

            return $this->refused($output, false, $e);
        }
    }
}
