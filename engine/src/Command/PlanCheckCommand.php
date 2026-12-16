<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\KitException;
use Kit\Paths;
use Kit\Plan\PlanChecker;
use Kit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'plan:check', description: 'Check a plan file against the module catalog and presets')]
final class PlanCheckCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'The plan file (docs/PLAN-FILE.md)')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON')
            ->addOption('optional-root', null, InputOption::VALUE_REQUIRED, 'modules-optional folder (default: the kit\'s)')
            ->addOption('profiles-root', null, InputOption::VALUE_REQUIRED, 'profiles folder (default: the kit\'s)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $checker = new PlanChecker(
            $input->getOption('optional-root') ?: Paths::modulesOptional(),
            $input->getOption('profiles-root') ?: Paths::profiles(),
        );
        try {
            $result = $checker->check((string) $input->getArgument('file'));
        } catch (KitException $e) {
            $output->writeln('<error>'.OutputFormatter::escape($e->getMessage()).'</error>');

            return Command::FAILURE;
        }

        if ($input->getOption('json')) {
            $output->writeln(Json::encode($result->toArray()), OutputInterface::OUTPUT_RAW);

            return $result->ok ? Command::SUCCESS : Command::FAILURE;
        }

        foreach ($result->errors as $line) {
            $output->writeln('<fg=red>'.OutputFormatter::escape($line).'</>');
        }
        foreach ($result->warnings as $line) {
            $output->writeln('<fg=yellow>'.OutputFormatter::escape($line).'</>');
        }
        if ($result->ok) {
            $output->writeln('<fg=green>Plan OK</>');

            return Command::SUCCESS;
        }
        $output->writeln('<fg=red>Plan has '.count($result->errors).' error(s)</>');

        return Command::FAILURE;
    }
}
