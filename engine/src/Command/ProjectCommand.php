<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\ProjectState;
use Kit\KitException;
use Kit\Support\Json;
use Kit\Support\Ps;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What the commands that work on a project that exists share (add, remove, status, update, adopt): the --project
 * option (default: the current folder), a refusal printed in red or as JSON, and a report printed as lines or JSON.
 */
abstract class ProjectCommand extends Command
{
    protected function projectOption(): static
    {
        return $this->addOption('project', null, InputOption::VALUE_REQUIRED, 'The project folder (default: the current folder)');
    }

    /** The project folder: --project, else the current folder, else the folder above when this one is its backend/. */
    protected function project(InputInterface $input): string
    {
        $cwd = (string) getcwd();
        $given = $input->getOption('project');
        if ($given !== null && $given !== '') {
            return Ps::resolvePath((string) $given, $cwd);
        }
        // A project keeps its records in .docs/kit/ (one made before 2026-12-14 at its root): ProjectState knows both.
        if (! ProjectState::isProject($cwd) && basename($cwd) === 'backend' && ProjectState::isProject(dirname($cwd))) {
            return dirname($cwd);
        }

        return $cwd;
    }

    protected function errorOutput(OutputInterface $output): OutputInterface
    {
        return $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
    }

    protected function refused(OutputInterface $output, bool $json, KitException $e): int
    {
        if ($json) {
            $output->writeln(Json::encode(['ok' => false, 'errors' => [$e->getMessage()]]), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }
        foreach (explode("\n", $e->getMessage()) as $line) {
            $this->errorOutput($output)->writeln('<fg=red>'.OutputFormatter::escape($line).'</>');
        }

        return Command::FAILURE;
    }

    /**
     * @param  array<string,mixed>  $result  printed whole with --json (its "lines" left out)
     * @param  list<string>  $lines  printed without --json
     */
    protected function report(OutputInterface $output, bool $json, array $result, array $lines): int
    {
        if ($json) {
            unset($result['lines']);
            $output->writeln(Json::encode(['ok' => true] + $result), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }
        foreach ($lines as $line) {
            $output->writeln($line, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }
}
