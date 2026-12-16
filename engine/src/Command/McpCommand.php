<?php

declare(strict_types=1);

namespace Kit\Command;

use Kit\Mcp\EngineBridge;
use Kit\Mcp\Server;
use Kit\Mcp\Tools;
use Kit\Paths;
use Kit\Program;
use Kit\Wizard\RunFolder;
use KitUi\PlanPaths;
use KitUi\Runs;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

// The page's path rules and run folders (web/server) are shared with kit ui; execute() refuses to start without them.
foreach (['PlanPaths.php', 'Runs.php'] as $file) {
    if (is_file(dirname(__DIR__, 3).'/web/server/'.$file)) {
        require_once dirname(__DIR__, 3).'/web/server/'.$file;
    }
}

/**
 * `kit mcp`: the kit as a local MCP server over stdio, for an agent that cannot run a shell (pieces phase 6, 6.6).
 * stdout carries only protocol messages; every other line goes to stderr. Only the --allow folders can be read or
 * written. Classes: src/Mcp/. Exit codes: 0 the client closed the input, 1 could not start.
 */
#[AsCommand(name: 'mcp', description: 'Local MCP server over stdio: catalog, plan check, preview, create and run status for an agent without a shell')]
final class McpCommand extends Command
{
    /**
     * @param  resource|null  $in  the message input (default: stdin)
     * @param  resource|null  $out  the message output (default: stdout)
     * @param  resource|null  $err  the log (default: stderr)
     * @param  string|null  $runsRoot  the runs folder (default: kit ui's, KIT_UI_RUNS overrides)
     * @param  callable|null  $commandFor  test hook: the install command for a run (see RunFolder)
     */
    public function __construct(
        private $in = null,
        private $out = null,
        private $err = null,
        private readonly ?string $runsRoot = null,
        private readonly mixed $commandFor = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('allow', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A folder the server may read plan files from and create projects in (repeatable). Without one, only the catalog and plans sent as text work.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // A PHP warning printed to stdout would break the protocol: stdout carries messages only.
        $display = @ini_set('display_errors', 'stderr');
        $err = $this->err ?? fopen('php://stderr', 'wb');
        $log = static function (string $line) use ($err): void {
            @fwrite($err, Program::name().' mcp: '.$line."\n");
        };

        $kitRoot = Paths::kitRoot();
        foreach (['PlanPaths.php', 'Runs.php'] as $file) {
            if (! is_file($kitRoot.'/web/server/'.$file)) {
                $log('cannot start: web/server/'.$file.' is missing from the kit.');

                return Command::FAILURE;
            }
        }
        $roots = [];
        foreach ((array) $input->getOption('allow') as $dir) {
            $real = realpath((string) $dir);
            if ($real === false || ! is_dir($real)) {
                $log('cannot start: --allow '.$dir.': not an existing folder.');

                return Command::FAILURE;
            }
            if (! in_array($real, $roots, true)) {
                $roots[] = $real;
            }
        }

        $app = $this->getApplication() ?? new \Kit\Application();
        $runsRoot = $this->runsRoot ?? RunFolder::defaultRoot();
        $os = match (PHP_OS_FAMILY) {
            'Windows' => 'windows',
            'Darwin' => 'mac',
            default => 'linux',
        };
        $tools = new Tools(
            new EngineBridge($app, $log),
            new PlanPaths($roots, null, \Kit\KitInstall::protectedFolders($kitRoot), false),
            $roots !== [],
            new RunFolder($runsRoot, $kitRoot, $this->commandFor),
            new Runs($runsRoot),
            $os,
            $log,
        );
        $server = new Server($tools, $app->getVersion(), $log);

        $log('ready. Allowed folders: '.($roots === [] ? '(none: start with --allow <folder>)' : implode(', ', $roots)));
        try {
            $server->serve($this->in ?? fopen('php://stdin', 'rb'), $this->out ?? fopen('php://stdout', 'wb'));
        } finally {
            if (is_string($display)) {
                @ini_set('display_errors', $display);
            }
        }
        $log('the input ended: stopping. A run that is still going ends by itself.');

        return Command::SUCCESS;
    }
}
