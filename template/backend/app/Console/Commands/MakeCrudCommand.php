<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Scaffolds a complete admin CRUD cycle in 3 files:
 * - {Entity}Controller   (config-driven, BaseCRUDController)
 * - {Entity}Request      (single request for store + update)
 * - {Entity}Service      (BaseCRUDService + SyncsTranslations)
 *
 * @package App\Console\Commands
 *
 * @example
 * php artisan make:crud Product
 * php artisan make:crud ShopCoupon --context=Admin
 */
class MakeCrudCommand extends Command
{
    protected $signature = 'make:crud
                            {name : Entity name (e.g. Product, ShopCoupon)}
                            {--context=Admin : Controller context (Admin or Client)}';

    protected $description = 'Scaffold a complete CRUD cycle: Controller + Request + Service';

    public function handle(): int
    {
        $name    = Str::studly($this->argument('name'));
        $context = Str::studly($this->option('context') ?? 'Admin');
        $snake   = Str::snake($name);
        $slug    = Str::kebab($name);

        $this->components->info("Scaffolding CRUD for [{$name}] in [{$context}] context...");

        $results = [
            $this->makeController($name, $context, $slug),
            $this->makeRequest($name, $context, $snake),
            $this->makeService($name, $context),
        ];

        $created = collect($results)->filter()->count();

        $this->newLine();
        $this->components->info("{$created}/3 files created.");
        $this->newLine();
        $this->components->bulletList([
            "Register route: Route::apiResource('{$slug}s', {$name}Controller::class)->names('".strtolower($context).".{$slug}s');",
            "Update 'with' and 'load' arrays in {$name}Controller if needed",
            "Add validation rules to {$name}Request matching your DB columns",
            'Remove SyncsTranslations trait if model is not translatable',
        ]);

        return self::SUCCESS;
    }

    # ── Generators ────────────────────────────────────────────────────────────

    private function makeController(string $name, string $context, string $slug): bool
    {
        $namespace = "App\\Http\\Controllers\\Api\\V1\\{$context}";
        $dir       = app_path("Http/Controllers/Api/V1/{$context}");
        $file      = "{$dir}/{$name}Controller.php";

        if (file_exists($file)) {
            $this->components->warn("Controller already exists: {$name}Controller.php");

            return false;
        }

        $stub    = file_get_contents(base_path('stubs/crud_controller.stub'));
        $content = str_replace(
            ['{{ controllerNamespace }}', '{{ modelName }}', '{{ serviceNamespace }}', '{{ requestNamespace }}'],
            [$namespace, $name, "App\\Services\\{$context}", "App\\Http\\Requests\\{$context}\\{$name}"],
            $stub,
        );

        $this->ensureDir($dir);
        file_put_contents($file, $content);
        $this->components->twoColumnDetail('<fg=green>Created</>', "Http/Controllers/Api/V1/{$context}/{$name}Controller.php");

        return true;
    }

    private function makeRequest(string $name, string $context, string $snake): bool
    {
        $namespace = "App\\Http\\Requests\\{$context}\\{$name}";
        $dir       = app_path("Http/Requests/{$context}/{$name}");
        $file      = "{$dir}/{$name}Request.php";

        if (file_exists($file)) {
            $this->components->warn("Request already exists: {$name}Request.php");

            return false;
        }

        $stub    = file_get_contents(base_path('stubs/crud_request.stub'));
        $content = str_replace(
            ['{{ namespace }}', '{{ modelName }}', '{{ routeParam }}'],
            [$namespace, $name, $snake],
            $stub,
        );

        $this->ensureDir($dir);
        file_put_contents($file, $content);
        $this->components->twoColumnDetail('<fg=green>Created</>', "Http/Requests/{$context}/{$name}/{$name}Request.php");

        return true;
    }

    private function makeService(string $name, string $context): bool
    {
        $namespace = "App\\Services\\{$context}";
        $dir       = app_path("Services/{$context}");
        $file      = "{$dir}/{$name}Service.php";

        if (file_exists($file)) {
            $this->components->warn("Service already exists: {$name}Service.php");

            return false;
        }

        $stub    = file_get_contents(base_path('stubs/crud_service.stub'));
        $content = str_replace(
            ['{{ namespace }}', '{{ className }}', '{{ modelName }}', '{{ modelNamespace }}'],
            [$namespace, "{$name}Service", $name, "App\\Models\\{$name}"],
            $stub,
        );

        $this->ensureDir($dir);
        file_put_contents($file, $content);
        $this->components->twoColumnDetail('<fg=green>Created</>', "Services/{$context}/{$name}Service.php");

        return true;
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
