<?php

declare(strict_types=1);

namespace Kit\Wizard;

use Symfony\Component\Console\Exception\MissingInputException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;

/**
 * The wizard's only way to talk to the user: plain lines and typed answers through Symfony's QuestionHelper
 * (numbered menus, the same on every system, no cursor redraw). Text from plans (Arabic
 * included) is escaped and printed as it is. When the input ends (Ctrl+C at a prompt, a closed stdin, a test that ran
 * out of answers) every question throws Aborted.
 */
final class Io
{
    private const STYLES = ['title' => 'options=bold', 'ok' => 'fg=green', 'warn' => 'fg=yellow', 'error' => 'fg=red', 'dim' => 'fg=gray', 'step' => 'fg=cyan'];

    private readonly QuestionHelper $helper;

    public function __construct(
        public readonly InputInterface $input,
        public readonly OutputInterface $output,
        private readonly ?Interrupt $interrupt = null,
    ) {
        $this->helper = new QuestionHelper();
    }

    /** One line; $style is one of title, ok, warn, error, dim, step, or null for plain text. */
    public function line(string $text = '', ?string $style = null): void
    {
        $text = OutputFormatter::escape($text);
        $this->output->writeln($style !== null && isset(self::STYLES[$style]) ? '<'.self::STYLES[$style].'>'.$text.'</>' : $text);
    }

    /** Raw text with no newline and no formatting (for a progress line rewritten with \r). */
    public function raw(string $text): void
    {
        $this->output->write($text, false, OutputInterface::OUTPUT_RAW);
    }

    /** Whether the output takes colours and \r rewrites (false with --no-ansi or when it is not a terminal). */
    public function decorated(): bool
    {
        return $this->output->isDecorated();
    }

    /** A heading with a blank line before it. */
    public function title(string $text): void
    {
        $this->line();
        $this->line($text, 'title');
    }

    /**
     * A numbered menu. $choices maps the answer key (what the user types: "1", "2", "s", ...) to its label. The answer
     * is matched without case; an empty answer takes $default. Unknown answers ask again.
     *
     * @param  array<string,string>  $choices
     * @return string the chosen key
     */
    public function choose(string $question, array $choices, ?string $default = null): string
    {
        foreach ($choices as $key => $label) {
            $this->line('  '.str_pad('['.$key.']', 6).' '.$label);
        }
        $keys = array_map('strval', array_keys($choices));
        $answer = $this->ask($question, $default, function (string $a) use ($keys): string {
            foreach ($keys as $k) {
                if (strcasecmp($k, $a) === 0) {
                    return $k;
                }
            }
            throw new \InvalidArgumentException('Type one of: '.implode(', ', $keys));
        });

        return $answer;
    }

    /**
     * A typed answer, trimmed. $validate gets the answer and returns the value to use, or throws
     * \InvalidArgumentException with the message to show; the question is then asked again.
     *
     * @param  (callable(string): string)|null  $validate
     */
    public function ask(string $question, ?string $default = null, ?callable $validate = null): string
    {
        $label = OutputFormatter::escape($question).($default !== null && $default !== '' ? ' ['.OutputFormatter::escape($default).']' : '').': ';
        $q = new Question($label, $default);
        $q->setTrimmable(true);
        $q->setNormalizer(fn ($v) => trim((string) $v));
        if ($validate !== null) {
            $q->setValidator(fn ($v) => $validate(trim((string) $v)));
        }

        return (string) $this->run($q);
    }

    /** Yes or no; an empty answer takes $default. */
    public function confirm(string $question, bool $default = false): bool
    {
        $label = OutputFormatter::escape($question).($default ? ' [Y/n]: ' : ' [y/N]: ');

        return (bool) $this->run(new ConfirmationQuestion($label, $default));
    }

    private function run(Question $q): mixed
    {
        if ($this->interrupt?->pressed() || ! $this->input->isInteractive()) {
            throw new Aborted();
        }
        try {
            $answer = $this->helper->ask($this->input, $this->output, $q);
        } catch (MissingInputException) {
            throw new Aborted();
        } catch (\InvalidArgumentException) {
            // No attempt limit is set, so a rejected answer only escapes when the input ended after it.
            throw new Aborted();
        }
        // At the end of the input QuestionHelper answers the default and turns the input non-interactive.
        if ($this->interrupt?->pressed() || ! $this->input->isInteractive()) {
            throw new Aborted();
        }

        return $answer;
    }
}
