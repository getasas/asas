<?php

declare(strict_types=1);

namespace Kit\Wizard;

use Kit\KitException;
use Kit\Support\Json;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The engine as the wizard sees it: its own commands run in-process into a buffer with --json
 * so the wizard reads the same JSON as the kit ui page and holds no module, option or
 * conflict rules. A plan is written to a fresh temp folder for each call and removed afterwards (it holds client text).
 */
final class EngineCalls
{
    private ?array $catalog = null;

    public function __construct(private readonly Application $app)
    {
    }

    /** `kit catalog --json` (cached: the catalog does not change while the wizard runs). */
    public function catalog(): array
    {
        return $this->catalog ??= $this->json(['command' => 'catalog', '--json' => true]);
    }

    /** `kit plan:check <file> --json`: { ok, errors, warnings, presetModules, modules, addedBy, options, env, country }. */
    public function check(\stdClass $plan): array
    {
        return $this->withPlan($plan, fn (string $file) => $this->json(['command' => 'plan:check', 'file' => $file, '--json' => true]));
    }

    /**
     * `kit new --plan <file> --dry-run --json --destination <folder>`: the preview data (docs: engine/README.md, kit new).
     * Without $destination an empty temp folder is used, as the page does.
     */
    public function preview(\stdClass $plan, ?string $destination = null): array
    {
        return $this->withPlan($plan, fn (string $file, string $dir) => $this->json([
            'command' => 'new', '--plan' => $file, '--dry-run' => true, '--json' => true, '--destination' => $destination ?? $dir,
        ]));
    }

    /**
     * The printed block of `kit new --plan <file> --dry-run` (the same lines as the PowerShell installer -DryRun), warnings and
     * refusal lines included.
     *
     * @return list<string>
     */
    public function previewLines(\stdClass $plan, ?string $destination = null): array
    {
        return $this->withPlan($plan, function (string $file, string $dir) use ($destination): array {
            $text = $this->text(['command' => 'new', '--plan' => $file, '--dry-run' => true, '--destination' => $destination ?? $dir]);
            // The temp plan path means nothing to the user.
            $text = str_replace($file, '<plan>', $text);

            // Split on line ends only: \R without /u also splits on byte 0x85, which is inside Arabic letters (م is D9 85).
            return preg_split('/\r?\n/', rtrim($text)) ?: [];
        });
    }

    /** @param array<string,mixed> $args */
    private function json(array $args): array
    {
        $text = $this->text($args);
        try {
            $data = Json::decode($text);
        } catch (KitException $e) {
            throw new KitException('The engine did not answer with JSON ('.$e->getMessage().'): '.substr(trim($text), 0, 500));
        }
        if (! $data instanceof \stdClass) {
            throw new KitException('The engine answered with something other than a JSON object.');
        }

        return json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $args */
    private function text(array $args): string
    {
        $name = (string) $args['command'];
        unset($args['command']);
        $out = new BufferedOutput();
        $input = new ArrayInput($args);
        $input->setInteractive(false);
        $this->app->find($name)->run($input, $out);

        return $out->fetch();
    }

    private function withPlan(\stdClass $plan, callable $work): mixed
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kit-wizard-'.bin2hex(random_bytes(6));
        if (! @mkdir($dir, 0700)) {
            throw new KitException('Cannot make a temp folder: '.$dir);
        }
        $file = $dir.DIRECTORY_SEPARATOR.'plan.json';
        $out = $dir.DIRECTORY_SEPARATOR.'out';
        try {
            file_put_contents($file, Json::encode($plan)."\n");
            mkdir($out);

            return $work($file, $out);
        } finally {
            foreach ([$file] as $f) {
                @unlink($f);
            }
            // The dry run creates nothing; the out folder stays empty.
            foreach (glob($out.DIRECTORY_SEPARATOR.'*') ?: [] as $left) {
                @rmdir($left);
            }
            @rmdir($out);
            @rmdir($dir);
        }
    }
}
