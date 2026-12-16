<?php

declare(strict_types=1);

namespace Kit;

use Kit\Command\AddCommand;
use Kit\Command\AdoptCommand;
use Kit\Command\BrdTextCommand;
use Kit\Command\RemoveCommand;
use Kit\Command\StatusCommand;
use Kit\Command\UpdateCommand;
use Kit\Command\CatalogCommand;
use Kit\Command\DoctorCommand;
use Kit\Command\PathCommand;
use Kit\Command\InstallSkillsCommand;
use Kit\Command\McpCommand;
use Kit\Command\PlanQuotesCommand;
use Kit\Command\UpdateSelfCommand;
use Kit\Command\NewCommand;
use Kit\Command\PlanCheckCommand;
use Kit\Command\UiCommand;
use Kit\Command\UiReviewCommand;
use Kit\Command\WizardCommand;
use Symfony\Component\Console\Application as ConsoleApplication;

final class Application extends ConsoleApplication
{
    /**
     * @param  bool|null  $interactive  whether a person is at a terminal (null: ask the terminal; tests say)
     * @param  int|null  $argc  how many words the command line has, the program name included (null: PHP's)
     */
    public function __construct(?bool $interactive = null, ?int $argc = null)
    {
        $versionFile = Paths::kitRoot().'/VERSION';
        // The name follows how the kit was started (Program): `asas` from Composer, `kit` in our own repository.
        parent::__construct(Program::name(), is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : 'dev');
        $this->setAutoExit(false);
        $this->addCommands([new PlanCheckCommand(), new CatalogCommand(), new NewCommand(), new UiCommand(), new UiReviewCommand(), new WizardCommand(), new BrdTextCommand(), new PlanQuotesCommand(), new InstallSkillsCommand(), new UpdateSelfCommand(), new McpCommand(), new AddCommand(), new RemoveCommand(), new StatusCommand(), new UpdateCommand(), new AdoptCommand(), new DoctorCommand(), new PathCommand()]);
        // `asas` with nothing after it opens the page, but only for a person at a terminal: a script or an AI tool
        // that runs it gets the command list, never a server that waits for Ctrl+C. `kit` stays as it was (the list).
        $argc ??= (int) ($_SERVER['argc'] ?? 1);
        $interactive ??= \defined('STDIN') && \defined('STDOUT') && stream_isatty(STDIN) && stream_isatty(STDOUT);
        if (Program::isAsas() && $argc <= 1 && $interactive) {
            $this->setDefaultCommand('ui');
        }
    }
}
