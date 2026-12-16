<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Catalog\Catalog;
use Kit\Catalog\CatalogIndex;
use Kit\KitException;
use Kit\Paths;
use Kit\Program;
use Kit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'catalog', description: 'List the kit\'s modules, presets and options (same data as catalog.index.json)')]
final class CatalogCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the catalog.index.json data')
            ->addOption('write', null, InputOption::VALUE_NONE, 'Write catalog.index.json in the kit folder (the file agents read)')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Exit 1 when catalog.index.json is not current')
            ->addOption('lint', null, InputOption::VALUE_NONE, 'Check the pieces: every template file has one owner, no installed text names something that is not installed, and every message has its Arabic line')
            ->addOption('optional-root', null, InputOption::VALUE_REQUIRED, 'modules-optional folder (default: the kit\'s)')
            ->addOption('profiles-root', null, InputOption::VALUE_REQUIRED, 'profiles folder (default: the kit\'s)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $index = new CatalogIndex(
            new Catalog($input->getOption('optional-root') ?: Paths::modulesOptional()),
            $input->getOption('profiles-root') ?: Paths::profiles(),
            Paths::kitRoot(),
        );
        try {
            $data = $index->build();
        } catch (KitException $e) {
            $output->writeln('<error>'.OutputFormatter::escape($e->getMessage()).'</error>');

            return Command::FAILURE;
        }

        if ($data['presets'] === []) {
            $data['presets'] = new \stdClass();
        }
        if ($input->getOption('lint')) {
            $problems = (new \Kit\Catalog\Lint(Paths::kitRoot()))->run();
            foreach ($problems as $line) {
                $output->writeln($line, OutputInterface::OUTPUT_RAW);
            }
            $output->writeln($problems === [] ? 'Lint: no problem.' : 'Lint: '.count($problems).' problem(s).');

            return $problems === [] ? Command::SUCCESS : Command::FAILURE;
        }
        if ($input->getOption('write') || $input->getOption('check')) {
            $file = Paths::kitRoot().DIRECTORY_SEPARATOR.'catalog.index.json';
            $text = Json::encode($data)."\n";
            $current = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
            if ($input->getOption('check')) {
                $output->writeln($current === $text ? 'catalog.index.json is current.' : 'catalog.index.json is stale: run '.Program::command('catalog --write'));

                return $current === $text ? Command::SUCCESS : Command::FAILURE;
            }
            file_put_contents($file, $text);
            $output->writeln('Wrote catalog.index.json ('.count($data['modules']).' entries).');

            return Command::SUCCESS;
        }
        if ($input->getOption('json')) {
            $output->writeln(Json::encode($data), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        // Two numbers, never one: the app modules a project can have, and the workspace pieces (AI packs, tools, docs, MCP servers) beside them. The README prints the same two.
        $apps = count(array_filter($data['modules'], fn ($m) => ($m['kind'] ?? 'module') === 'module'));
        $output->writeln(Program::name().' '.$data['kitVersion'].': '.$apps.' app modules, '.(count($data['modules']) - $apps).' workspace pieces');
        foreach ($data['presets'] as $name => $modules) {
            $output->writeln("preset $name: ".($modules ? implode(', ', $modules) : '(none)'), OutputInterface::OUTPUT_RAW);
        }
        $output->writeln('');
        foreach ($data['modules'] as $m) {
            $flags = ($m['status'] === 'planned' ? ' [planned]' : '').($m['legal'] ? ' [legal]' : '');
            $output->writeln($m['name'].$flags.' - '.$m['description'], OutputInterface::OUTPUT_RAW);
            foreach ($m['options'] as $o) {
                $output->writeln('    '.$o['id'].' = '.$o['default'].'  ('.implode(' | ', $o['choices']).')', OutputInterface::OUTPUT_RAW);
            }
        }

        return Command::SUCCESS;
    }
}
