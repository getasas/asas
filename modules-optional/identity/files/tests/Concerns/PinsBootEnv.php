<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * For a test of an option that decides which routes exist: routes are registered at boot, so the option must
 * be in the environment before the app is created. The class sets `$bootEnv` (name => value); the process
 * environment is put back after each test, so other tests start from the module's defaults.
 */
trait PinsBootEnv
{
    /** @var array<string, array{0: mixed, 1: mixed, 2: string|false}> */
    private array $bootEnvBefore = [];

    public function createApplication()
    {
        foreach ($this->bootEnv as $name => $value) {
            $this->bootEnvBefore[$name] ??= [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv($name.'='.$value);
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->bootEnvBefore as $name => [$env, $server, $process]) {
            unset($_ENV[$name], $_SERVER[$name]);

            if ($env !== null) {
                $_ENV[$name] = $env;
            }

            if ($server !== null) {
                $_SERVER[$name] = $server;
            }

            putenv($process === false ? $name : $name.'='.$process);
        }
    }
}
