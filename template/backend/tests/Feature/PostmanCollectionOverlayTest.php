<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PostmanCollectionOverlayTest extends TestCase
{
    private string $dir;

    private string $originalBase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalBase = $this->app->basePath();
        $this->dir          = sys_get_temp_dir().DIRECTORY_SEPARATOR.'postman-'.uniqid();
        // The app folder is backend/; the collection lives in the project .docs folder beside it.
        File::makeDirectory($this->dir.'/.docs', 0755, true);
        File::makeDirectory($this->dir.'/backend', 0755, true);
        $this->app->setBasePath($this->dir.'/backend');
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBase);
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** @return list<array<string, mixed>> */
    private function requests(string $file): array
    {
        $walk = function (array $items) use (&$walk): array {
            $out = [];
            foreach ($items as $item) {
                $out = array_merge($out, isset($item['item']) ? $walk($item['item']) : [$item]);
            }

            return $out;
        };

        return $walk(json_decode((string) file_get_contents($file), true)['item']);
    }

    public function test_overlay_fixes_survive_a_rerun_and_stale_keys_are_reported(): void
    {
        $first = collect($this->routeKeys())->first();
        file_put_contents($this->dir.'/.docs/postman-overlay.json', json_encode(['requests' => [
            $first                => ['name' => 'Hand named', 'description' => 'Hand written', 'event' => [['listen' => 'test', 'script' => ['exec' => ['// capture']]]]],
            'GET api/v1/no/route' => ['name' => 'x'],
        ]]));

        $this->artisan('postman:generate', ['--output' => '../.docs/a.postman_collection.json'])
            ->expectsOutputToContain('Overlay key matches no route')
            ->assertSuccessful();
        $this->artisan('postman:generate', ['--output' => '../.docs/a.postman_collection.json'])->assertSuccessful();

        $hit = collect($this->requests($this->dir.'/.docs/a.postman_collection.json'))->firstWhere('name', 'Hand named');
        $this->assertNotNull($hit);
        $this->assertSame('Hand written', $hit['request']['description']);
        $this->assertSame('test', $hit['event'][0]['listen']);
    }

    public function test_default_output_is_the_one_existing_collection(): void
    {
        file_put_contents($this->dir.'/.docs/shop.postman_collection.json', '{}');

        $this->artisan('postman:generate')->assertSuccessful();

        $this->assertSame(['shop.postman_collection.json'], array_map('basename', glob($this->dir.'/.docs/*.json')));
        $this->assertNotSame('{}', file_get_contents($this->dir.'/.docs/shop.postman_collection.json'));
    }

    public function test_several_collections_stop_the_command(): void
    {
        file_put_contents($this->dir.'/.docs/a.postman_collection.json', '{}');
        file_put_contents($this->dir.'/.docs/b.postman_collection.json', '{}');

        $this->artisan('postman:generate')->assertFailed();
    }

    /** @return list<string> "METHOD uri" of the first API v1 route */
    private function routeKeys(): array
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1'))
            ->map(fn ($r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->first().' '.$r->uri())
            ->values()
            ->all();
    }
}
