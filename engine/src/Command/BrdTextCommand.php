<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Brd\BrdText;
use Kit\KitException;
use Kit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** `kit brd:text`: a BRD (Word, PDF, Markdown, or a folder of Markdown) as one UTF-8 text file. Port of tools/brd-to-text.ps1. */
#[AsCommand(name: 'brd:text', description: 'Turn a BRD (Word .docx, PDF, Markdown or a folder of Markdown) into one UTF-8 text file')]
final class BrdTextCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'The BRD: a .docx, .pdf, .md, .markdown or .txt file, or a folder of .md files')
            ->addOption('out', 'o', InputOption::VALUE_REQUIRED, 'The text file to write (default: <BRD name>.brd.txt beside the BRD)')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = (string) $input->getArgument('path');
        $json = (bool) $input->getOption('json');
        try {
            $result = (new BrdText())->convert($path);
            $out = (string) ($input->getOption('out') ?? '');
            if ($out === '') {
                $out = self::defaultOut($path);
            }
            if (is_dir($out)) {
                throw new KitException("--out is a folder, it must be a file: $out");
            }
            $real = realpath($out);
            if ($real !== false && $real === realpath($path)) {
                throw new KitException("The text would replace the BRD itself ($out). Fix: give another file with --out.");
            }
            if (@file_put_contents($out, $result['text']) === false) {
                throw new KitException("Cannot write $out");
            }
        } catch (KitException $e) {
            if ($json) {
                $output->writeln(Json::encode(['ok' => false, 'error' => $e->getMessage()]), OutputInterface::OUTPUT_RAW);
            } else {
                $output->writeln('<error>'.OutputFormatter::escape($e->getMessage()).'</error>');
            }

            return Command::FAILURE;
        }

        if ($json) {
            $output->writeln(Json::encode([
                'ok' => true,
                'out' => realpath($out) ?: $out,
                'source' => $result['source'],
                'extractor' => $result['extractor'],
                'lines' => $result['lines'],
                'letters' => $result['letters'],
            ]), OutputInterface::OUTPUT_RAW);
        } else {
            $output->writeln(OutputFormatter::escape("Wrote $out ({$result['lines']} lines, extractor: {$result['extractor']})"));
        }

        return Command::SUCCESS;
    }

    /** <BRD name without its ending>.brd.txt beside the BRD (a folder: beside the folder). */
    public static function defaultOut(string $path): string
    {
        $path = rtrim($path, '/\\');
        $dir = dirname($path);
        $name = is_dir($path) ? basename($path) : pathinfo($path, PATHINFO_FILENAME);

        return $dir.DIRECTORY_SEPARATOR.$name.'.brd.txt';
    }
}
