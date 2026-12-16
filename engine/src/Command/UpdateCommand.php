<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\Updater;
use Kit\KitException;
use Kit\Paths;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit update`: brings the files of the installed pieces (ai, docs, tool, mcp) to the kit's versions of today. An
 * edited file is kept and the kit's version is written beside it as <file>.kit-new. Never a backend module.
 */
#[AsCommand(name: 'update', description: 'Update the installed pieces (not backend modules) from the kit; edited files are kept, the new version goes beside them')]
final class UpdateCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('piece', InputArgument::OPTIONAL, 'One piece (default: every installed piece)')
            ->projectOption()
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would happen; change nothing')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        try {
            $r = (new Updater(Paths::kitRoot()))->update($this->project($input), $input->getArgument('piece'), (bool) $input->getOption('dry-run'));
        } catch (KitException $e) {
            return $this->refused($output, $json, $e);
        }
        $lines = $r['lines'];
        if (! $r['changed']) {
            $lines[] = 'Nothing to update: the project has the kit\'s files of today.';
        } elseif ($r['dryRun']) {
            $lines[] = 'Dry run: nothing was changed. Run again without --dry-run to do it.';
        } else {
            $lines[] = 'Updated. Commit '.substr((string) $r['commit'], 0, 7).'.';
        }
        if ($r['kitNew'] !== [] && ! $r['dryRun']) {
            $lines[] = count($r['kitNew']).' file(s) were edited in the project and kept. The kit\'s version is beside each as <file>.kit-new: merge by hand, then delete the .kit-new file.';
        }

        return $this->report($output, $json, $r, $lines);
    }
}
