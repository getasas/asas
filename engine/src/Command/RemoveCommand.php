<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Install\Remover;
use Kit\KitException;
use Kit\Paths;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit remove`: takes a piece that is not a backend module out of a project. Files nobody edited are deleted; an
 * edited file stays and is listed. One commit.
 */
#[AsCommand(name: 'remove', description: 'Remove a piece (not a backend module) from a project; edited files are kept and listed')]
final class RemoveCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('piece', InputArgument::REQUIRED, 'The piece to remove')
            ->projectOption()
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would happen; change nothing')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        try {
            $r = (new Remover(Paths::kitRoot()))->remove($this->project($input), (string) $input->getArgument('piece'), (bool) $input->getOption('dry-run'));
        } catch (KitException $e) {
            return $this->refused($output, $json, $e);
        }
        $lines = $r['lines'];
        $lines[] = $r['dryRun']
            ? "Dry run: nothing was changed. {$r['piece']} would be removed: ".count($r['deleted']).' files deleted, '.count($r['kept']).' kept.'
            : "Removed {$r['piece']}: ".count($r['deleted']).' files deleted, '.count($r['kept']).' kept (edited in the project). Commit '.substr((string) $r['commit'], 0, 7).'.';
        if ($r['kept'] !== []) {
            $lines[] = 'The kept files are yours now: the kit no longer manages them. Delete them by hand when you do not need them.';
        }

        return $this->report($output, $json, $r, $lines);
    }
}
