<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Brd\QuoteChecker;
use Kit\Brd\QuoteResult;
use Kit\Catalog\Catalog;
use Kit\KitException;
use Kit\Paths;
use Kit\Support\Json;
use Kit\Support\LocalDate;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** `kit plan:quotes`: every quote of a brd plan is in the BRD text. Port of tools/check-quotes.ps1 (same codes and exit codes). */
#[AsCommand(name: 'plan:quotes', description: 'Check that every quote in a plan file is in the BRD text; writes quoteCheck into the plan when all are found')]
final class PlanQuotesCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'The plan file (docs/PLAN-FILE.md, "Quote check")')
            ->addOption('text', null, InputOption::VALUE_REQUIRED, 'The BRD text file (default: the plan\'s brdText, relative to the plan)')
            ->addOption('no-stamp', null, InputOption::VALUE_NONE, 'Do not write quoteCheck into the plan on success')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'The date to write into quoteCheck instead of today ('.LocalDate::FORMAT.')')
            ->addOption('optional-root', null, InputOption::VALUE_REQUIRED, 'modules-optional folder (default: the kit\'s)')
            ->addOption('pieces-root', null, InputOption::VALUE_REQUIRED, 'pieces folder (default: the one beside modules-optional)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        try {
            $date = $input->getOption('date');
            if ($date !== null && ! LocalDate::valid((string) $date)) {
                throw new KitException("--date '$date' is not a real date written as ".LocalDate::FORMAT);
            }
            $catalog = new Catalog($input->getOption('optional-root') ?: Paths::modulesOptional(), $input->getOption('pieces-root') ?: null);
            $result = (new QuoteChecker($catalog, new LocalDate($date === null ? null : (string) $date)))->check(
                (string) $input->getArgument('file'),
                (string) ($input->getOption('text') ?? ''),
                (bool) $input->getOption('no-stamp'),
            );
        } catch (KitException $e) {
            if ($json) {
                $output->writeln(Json::encode((new QuoteResult(false, [$e->getMessage()], fatal: true))->toArray()), OutputInterface::OUTPUT_RAW);
            } else {
                $output->writeln('<error>'.OutputFormatter::escape($e->getMessage()).'</error>');
            }

            return Command::FAILURE;
        }

        if ($json) {
            $output->writeln(Json::encode($result->toArray()), OutputInterface::OUTPUT_RAW);

            return $result->ok ? Command::SUCCESS : Command::FAILURE;
        }

        foreach ($result->warnings as $line) {
            $output->writeln('<fg=yellow>'.OutputFormatter::escape($line).'</>');
        }
        foreach ($result->errors as $line) {
            $output->writeln('<fg=red>'.OutputFormatter::escape($line).'</>');
        }
        if ($result->fatal) {
            return Command::FAILURE;
        }
        foreach ($result->unverified as $line) {
            $output->writeln('<fg=yellow>'.OutputFormatter::escape('UNVERIFIED  '.$line).'</>');
        }
        $output->writeln("Quotes: {$result->checked} checked, {$result->found} found, ".count($result->unverified).' entries unverified');
        if ($result->ok) {
            $output->writeln('<fg=green>'.($result->stamped ? 'Quotes OK (quoteCheck written into the plan)' : 'Quotes OK').'</>');

            return Command::SUCCESS;
        }
        $output->writeln('<fg=red>Quotes have '.count($result->errors).' problem(s)</>');

        return Command::FAILURE;
    }
}
