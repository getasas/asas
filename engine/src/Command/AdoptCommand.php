<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\Adopter;
use Kit\KitException;
use Kit\Paths;
use Kit\Program;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit adopt`: for a project made before the lock recorded file hashes. Shows which files differ from the kit, then
 * records the base of each so status, update, add and remove work. One commit.
 */
#[AsCommand(name: 'adopt', description: 'Record the file hashes of a project made before the lock had them (needed once, before status and update)')]
final class AdoptCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->projectOption()
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the differences; record nothing')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        try {
            $r = (new Adopter(Paths::kitRoot()))->adopt($this->project($input), (bool) $input->getOption('dry-run'));
        } catch (KitException $e) {
            return $this->refused($output, $json, $e);
        }
        $lines = $r['lines'];
        $lines[] = $r['dryRun']
            ? 'Dry run: nothing was recorded. Run again without --dry-run to record the hashes.'
            : 'Recorded. Commit '.substr((string) $r['commit'], 0, 7).'. `'.Program::command('status').'` and `'.Program::command('update').'` work now.';

        return $this->report($output, $json, $r, $lines);
    }
}
