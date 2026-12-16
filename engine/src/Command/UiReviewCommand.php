<?php

declare(strict_types=1);

namespace Kit\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `kit ui:review <file> --destination <empty folder>` (hidden): the kit ui page's /api/review in one process. It runs
 * `plan:check <file> --json` and, only when that is ok, `new --plan <file> --dry-run --json --destination <folder>` in
 * this process and prints {"check": <check JSON>, "preview": <dry-run JSON or null>}, each part the very text the
 * command alone prints. When a part does not answer with JSON its text is printed as it is and the exit code is 1.
 */
#[AsCommand(name: 'ui:review', description: 'kit ui: plan:check then new --dry-run --json in one process', hidden: true)]
final class UiReviewCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'The plan file')
            ->addOption('destination', null, InputOption::VALUE_REQUIRED, 'The empty folder the dry run is pointed at');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = (string) $input->getArgument('file');
        $check = $this->run1(['command' => 'plan:check', 'file' => $file, '--json' => true]);
        $decoded = json_decode($check, false);
        if (! $decoded instanceof \stdClass) {
            $output->write($check, false, OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        $preview = 'null';
        if (($decoded->ok ?? false) === true) {
            $args = ['command' => 'new', '--plan' => $file, '--dry-run' => true, '--json' => true];
            $destination = $input->getOption('destination');
            if ($destination !== null) {
                $args['--destination'] = (string) $destination;
            }
            $preview = $this->run1($args);
            if (! json_decode($preview, false) instanceof \stdClass) {
                $output->write($preview, false, OutputInterface::OUTPUT_RAW);

                return Command::FAILURE;
            }
        }

        $output->writeln('{"check":'.$check.',"preview":'.$preview.'}', OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    /** One engine command in this process; its printed text without the final line end. */
    private function run1(array $args): string
    {
        $name = (string) $args['command'];
        unset($args['command']);
        $in = new ArrayInput($args);
        $in->setInteractive(false);
        $out = new BufferedOutput();
        $this->getApplication()->find($name)->run($in, $out);

        return rtrim($out->fetch(), "\r\n");
    }
}
