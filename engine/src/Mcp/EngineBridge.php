<?php

declare(strict_types=1);

namespace Kit\Mcp;

use Kit\KitException;
use Kit\Support\Json;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The engine as the MCP server sees it: its own commands run in this process into a buffer with --json, as the wizard
 * runs them (Kit\Wizard\EngineCalls). Nothing a command prints can reach stdout: the command writes to the buffer, and
 * anything echoed past it is caught and sent to the log.
 */
final class EngineBridge
{
    /** @param \Closure(string): void $log */
    public function __construct(private readonly Application $app, private readonly \Closure $log)
    {
    }

    /**
     * Runs one engine command and returns the JSON object it printed.
     *
     * @param  array<string,mixed>  $args  ArrayInput arguments with "command" (for example ['command' => 'catalog', '--json' => true])
     *
     * @throws ToolError E_ENGINE when the command did not answer with a JSON object
     */
    public function json(array $args): \stdClass
    {
        $text = $this->text($args);
        try {
            $data = Json::decode($text);
        } catch (KitException $e) {
            throw new ToolError('E_ENGINE', 'The engine did not answer with JSON ('.$e->getMessage().'): '.substr(trim(strip_tags($text)), 0, 500));
        }
        if (! $data instanceof \stdClass) {
            throw new ToolError('E_ENGINE', 'The engine answered with something other than a JSON object.');
        }

        return $data;
    }

    /** @param array<string,mixed> $args */
    private function text(array $args): string
    {
        $name = (string) $args['command'];
        unset($args['command']);
        $out = new BufferedOutput();
        $input = new ArrayInput($args);
        $input->setInteractive(false);
        ob_start();
        try {
            $this->app->find($name)->run($input, $out);
        } finally {
            $stray = (string) ob_get_clean();
            if ($stray !== '') {
                ($this->log)('output of `kit '.$name.'` kept off stdout: '.trim($stray));
            }
        }

        return $out->fetch();
    }
}
