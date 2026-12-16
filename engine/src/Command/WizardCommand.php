<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\KitException;
use Kit\KitInstall;
use Kit\Paths;
use Kit\Program;
use Kit\Wizard\Aborted;
use Kit\Wizard\EngineCalls;
use Kit\Wizard\Interrupt;
use Kit\Wizard\Io;
use Kit\Wizard\PlanSession;
use Kit\Wizard\PlanSteps;
use Kit\Wizard\ProgressView;
use Kit\Wizard\ReadyPlan;
use Kit\Wizard\RunBusy;
use Kit\Wizard\RunFolder;
use Kit\Wizard\RunHandle;
use Kit\Wizard\RunResult;
use KitUi\PlanPaths;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

// The page's path rules and run folders (web/server) are shared with kit ui; execute() refuses to start without them.
foreach (['PlanPaths.php', 'Runs.php'] as $file) {
    if (is_file(dirname(__DIR__, 3).'/web/server/'.$file)) {
        require_once dirname(__DIR__, 3).'/web/server/'.$file;
    }
}

/**
 * `kit wizard`: the terminal face (engine/README.md, "kit wizard").
 * It edits a plan and calls the engine: steps 1 to 7 in PlanSteps, the install and its progress in RunFolder and
 * ProgressView. Exit codes: 0 project created, 1 failed, 2 no terminal, 130 stopped or cancelled.
 */
#[AsCommand(name: 'wizard', description: 'Terminal wizard: make or open a plan, check it, save it and create the project (needs a terminal)')]
final class WizardCommand extends Command
{
    public const NO_TERMINAL = 2;

    public const STOPPED = 130;

    /** @var \Closure(InputInterface): bool */
    private readonly \Closure $terminal;

    /** Whether an install was started in this wizard (then "Nothing was created" is not true). */
    private bool $started = false;

    /**
     * @param  (callable(InputInterface): bool)|null  $terminal  whether a person can answer (default: stdin is a terminal)
     * @param  string|null  $runsRoot  the runs folder (default: kit ui's, KIT_UI_RUNS overrides)
     * @param  callable|null  $commandFor  test hook: the install command for a run (see RunFolder)
     */
    public function __construct(
        ?callable $terminal = null,
        private readonly ?string $runsRoot = null,
        private readonly mixed $commandFor = null,
        private readonly ?Interrupt $interrupt = null,
        private readonly ?string $cwd = null,
    ) {
        $this->terminal = $terminal !== null
            ? \Closure::fromCallable($terminal)
            : static fn (InputInterface $input): bool => $input->isInteractive() && function_exists('stream_isatty') && @stream_isatty(STDIN);
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('plan', null, InputOption::VALUE_REQUIRED, 'Open this plan file at the start (for example one made from a BRD)')
            ->addOption('allow', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Also allow plan files and project folders under this folder, even a hidden one (repeatable). Any other folder that may hold a project works without it: not a drive root, system folder, hidden folder or AppData');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        if (! ($this->terminal)($input)) {
            $errorOutput->writeln(Program::name().' wizard needs a terminal. Use: '.Program::command('new').' --plan <file>');

            return self::NO_TERMINAL;
        }
        $kitRoot = Paths::kitRoot();
        foreach (['PlanPaths.php', 'Runs.php'] as $file) {
            if (! is_file($kitRoot.'/web/server/'.$file)) {
                $errorOutput->writeln('<fg=red>'.Program::name().' wizard cannot start: web/server/'.$file.' is missing from the kit.</>');

                return Command::FAILURE;
            }
        }

        $interrupt = $this->interrupt ?? new Interrupt();
        $codePage = $this->utf8Console();
        $ownHandler = $this->interrupt === null && $interrupt->install();
        $io = new Io($input, $output, $interrupt);
        $session = null;
        try {
            return $this->wizard($io, $interrupt, $input, $kitRoot, $session);
        } catch (Aborted) {
            $io->line();
            $io->line($this->started ? 'Stopped.' : 'Stopped. Nothing was created.', 'warn');
            if ($session instanceof PlanSession && $session->dirty) {
                $io->line('The plan has changes that were not saved.', 'warn');
            }

            return self::STOPPED;
        } catch (KitException|\RuntimeException $e) {
            // The engine refused something, or the run folder or its lock could not be written.
            $errorOutput->writeln('<fg=red>'.OutputFormatter::escape($e->getMessage()).'</>');

            return Command::FAILURE;
        } finally {
            if ($ownHandler) {
                $interrupt->uninstall();
            }
            if ($codePage !== null) {
                @sapi_windows_cp_set($codePage);
            }
        }
    }

    /** The steps: a live run first, then the plan menu, then the install, then "try again" or back to the plan. */
    private function wizard(Io $io, Interrupt $interrupt, InputInterface $input, string $kitRoot, ?PlanSession &$session): int
    {
        $io->line(Program::name().' wizard: plan a project and create it. Ctrl+C stops at any question.', 'title');
        $runs = new RunFolder($this->runsRoot ?? RunFolder::defaultRoot(), $kitRoot, $this->commandFor);
        $progress = new ProgressView($io, $interrupt);

        $live = $runs->live();
        if ($live !== null) {
            return $this->liveRun($io, $interrupt, $progress, $live);
        }

        $cwd = $this->cwd ?? (string) getcwd();
        $paths = new PlanPaths($this->roots($kitRoot, $input->getOption('allow')), null, KitInstall::protectedFolders($kitRoot));
        $steps = new PlanSteps($io, new EngineCalls($this->getApplication() ?? new \Kit\Application()), $paths, $cwd);
        $plan = $input->getOption('plan');
        $session = $steps->start(is_string($plan) && $plan !== '' ? $this->absolute($plan, $cwd) : null);

        while (true) {
            $ready = $steps->menu($session);
            if ($ready === null) {
                $io->line('Bye. Nothing was created.');

                return Command::SUCCESS;
            }
            $replace = false;
            while (true) {
                $result = $this->install($io, $interrupt, $runs, $progress, $ready, $replace);
                if ($result === null || $result->backToPlan) {
                    break; // back to the plan menu
                }
                if ($result->state === 'done' || $result->state === 'detached' || ! $result->canRetry) {
                    return $result->exitCode;
                }
                // The Ctrl+C that cancelled the run must not also stop this question.
                $interrupt->reset();
                if (! $io->confirm('Try again? The unfinished folder '.$ready->target.' is deleted first', false)) {
                    return $result->exitCode;
                }
                $replace = true;
            }
        }
    }

    /** One run of the install. Null when another run holds the lock (the user is told; back to the plan menu). */
    private function install(Io $io, Interrupt $interrupt, RunFolder $runs, ProgressView $progress, ReadyPlan $ready, bool $replace): ?RunResult
    {
        $interrupt->reset(); // a Ctrl+C from here on cancels the run
        try {
            $handle = $runs->start($ready->plan, $ready->path, $ready->destination, $ready->target, $replace);
        } catch (RunBusy $e) {
            $io->line('Another install is running (run '.$e->run.'). Wait for it, or watch it with '.Program::name().' ui or a new '.Program::name().' wizard.', 'error');

            return null;
        }
        $this->started = true;

        return $progress->watch($handle);
    }

    /** Step 0: a run from kit ui or another wizard is still going. */
    private function liveRun(Io $io, Interrupt $interrupt, ProgressView $progress, RunHandle $live): int
    {
        $io->title('An install is running');
        $io->line('Project folder: '.$live->target);
        $io->line('Run folder: '.$live->dir, 'dim');
        $io->line('Only one install runs at a time.');
        $answer = $io->choose('What now?', ['w' => 'Watch it', 'c' => 'Cancel it', 'q' => 'Quit'], 'w');
        if ($answer === 'q') {
            return Command::SUCCESS;
        }
        $interrupt->reset();
        if ($answer === 'c') {
            $live->cancel(); // the view says so; a Ctrl+C after it stops waiting
        }
        $result = $progress->watch($live);

        return $result->exitCode;
    }

    /** @return list<string> home, the kit folder and each --allow folder */
    private function roots(string $kitRoot, mixed $allow): array
    {
        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');
        $roots = is_string($home) && $home !== '' ? [$home] : [];
        if (! KitInstall::isComposer($kitRoot)) {
            $roots[] = $kitRoot; // a Composer install is replaced at every update: nothing may be saved there
        }
        foreach (is_array($allow) ? $allow : [] as $dir) {
            $real = realpath((string) $dir);
            if ($real === false || ! is_dir($real)) {
                throw new KitException('--allow: folder not found: '.$dir);
            }
            $roots[] = $real;
        }

        return $roots;
    }

    private function absolute(string $path, string $cwd): string
    {
        $isAbsolute = PHP_OS_FAMILY === 'Windows' ? (bool) preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/]{2})#', $path) : str_starts_with($path, '/');

        return $isAbsolute ? $path : rtrim($cwd, '\\/').DIRECTORY_SEPARATOR.$path;
    }

    /** Windows: the console code page to UTF-8 for Arabic plan text; returns the old one to put back, or null. */
    private function utf8Console(): ?int
    {
        if (PHP_OS_FAMILY !== 'Windows' || ! function_exists('sapi_windows_cp_get') || ! function_exists('sapi_windows_cp_set')) {
            return null;
        }
        $old = @sapi_windows_cp_get();
        if (! is_int($old) || $old === 65001) {
            return null;
        }

        return @sapi_windows_cp_set(65001) ? $old : null;
    }
}
