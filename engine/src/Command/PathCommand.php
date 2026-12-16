<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Paths;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `asas path`: prints the kit's own folder and nothing else, so a skill or a script can read the catalog, the module
 * guides and docs/PLAN-FILE.md from wherever Composer put them. Read only.
 */
#[AsCommand(name: 'path', description: 'Print the folder of the kit itself (for skills and scripts)')]
final class PathCommand extends Command
{
    /** @param  string|null  $kitRoot  tests pass their own */
    public function __construct(private readonly ?string $kitRoot = null)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln($this->kitRoot ?? Paths::kitRoot(), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
