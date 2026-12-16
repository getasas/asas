<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Doctor\Doctor;
use Kit\Paths;
use Kit\Program;
use Kit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** `asas doctor`: PHP, its extensions, Composer, git and a free port, each failure with the way to fix it. Exit 1 when one fails. */
#[AsCommand(name: 'doctor', description: 'Check this machine (PHP, extensions, Composer, git, a free port) and say how to fix what is missing')]
final class DoctorCommand extends Command
{
    /** @param  Doctor|null  $doctor  tests pass their own */
    public function __construct(private readonly ?Doctor $doctor = null)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON (the web page reads it)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = ($this->doctor ?? new Doctor(Paths::kitRoot()))->run();
        $raw = OutputInterface::OUTPUT_RAW;
        if ($input->getOption('json')) {
            $output->writeln(Json::encode($result), $raw);

            return $result['ok'] ? Command::SUCCESS : Command::FAILURE;
        }

        $kind = ['composer' => 'installed with Composer', 'git' => 'a git checkout', 'copy' => 'a copy'][$result['install']] ?? $result['install'];
        $output->writeln($result['program'].' '.$result['version'].' ('.$kind.': '.$result['kitRoot'].')', $raw);
        $output->writeln('', $raw);
        $mark = ['ok' => 'ok  ', 'warn' => 'WARN', 'fail' => 'FAIL', 'info' => 'info'];
        foreach ($result['checks'] as $c) {
            $output->writeln('  '.$mark[$c['status']].'  '.$c['label'].($c['detail'] !== '' ? ': '.$c['detail'] : ''), $raw);
            if ($c['fix'] !== '' && $c['status'] !== 'ok') {
                $output->writeln('        Fix: '.$c['fix'], $raw);
            }
        }
        $output->writeln('', $raw);
        $output->writeln($result['ok']
            ? 'Everything the kit needs is here. Run `'.Program::command('ui').'` to open the page.'
            : 'Fix the lines marked FAIL, open a new terminal, and run `'.Program::command('doctor').'` again.', $raw);

        return $result['ok'] ? Command::SUCCESS : Command::FAILURE;
    }
}
