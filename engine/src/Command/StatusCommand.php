<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\ProjectStatus;
use Kit\KitException;
use Kit\Paths;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit status`: what the project has against the kit of today. Reads only.
 */
#[AsCommand(name: 'status', description: 'Show a project against the kit: installed pieces and versions, edited files, pieces it does not have')]
final class StatusCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->projectOption()
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        try {
            $status = ProjectStatus::of(Paths::kitRoot(), $this->project($input));
        } catch (KitException $e) {
            return $this->refused($output, $json, $e);
        }

        return $this->report($output, $json, $status, ProjectStatus::lines($status));
    }
}
