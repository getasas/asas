<?php

declare(strict_types=1);

namespace Tests\Feature {
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\File;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Validation\Rule;
    use Tests\TestCase;

    /** The Postman collection reads the rules a controller writes inline, and never invents a body it cannot read. */
    final class PostmanInlineRulesTest extends TestCase
    {
        private string $dir;

        private string $originalBase;

        protected function setUp(): void
        {
            parent::setUp();

            $this->originalBase = $this->app->basePath();
            $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'postman-inline-'.uniqid();
            File::makeDirectory($this->dir.'/.docs', 0755, true);
            File::makeDirectory($this->dir.'/backend', 0755, true);
            $this->app->setBasePath($this->dir.'/backend');

            Route::post('api/v1/fixture/book', [PostmanInlineFixtureController::class, 'book'])->name('fixture.book');
            Route::get('api/v1/fixture/slots', [PostmanInlineFixtureController::class, 'slots'])->name('fixture.slots');
            Route::post('api/v1/fixture/silent', [PostmanInlineFixtureController::class, 'silent'])->name('fixture.silent');
            Route::post('api/v1/fixture/partial', [PostmanInlineFixtureController::class, 'partial'])->name('fixture.partial');
            Route::post('api/v1/fixture/stated', [PostmanInlineFixtureController::class, 'stated'])->name('fixture.stated');
        }

        protected function tearDown(): void
        {
            $this->app->setBasePath($this->originalBase);
            File::deleteDirectory($this->dir);

            parent::tearDown();
        }

        /** @return array<string, mixed> the request whose path ends with $path */
        private function request(string $path): array
        {
            $this->artisan('postman:generate', ['--output' => '../.docs/a.postman_collection.json'])->assertSuccessful();
            $walk = function (array $items) use (&$walk): array {
                $out = [];
                foreach ($items as $item) {
                    $out = array_merge($out, isset($item['item']) ? $walk($item['item']) : [$item]);
                }

                return $out;
            };
            $all = $walk(json_decode((string) file_get_contents($this->dir.'/.docs/a.postman_collection.json'), true)['item']);

            foreach ($all as $item) {
                if (str_ends_with($item['request']['url']['raw'] ?? '', $path) || str_contains($item['request']['url']['raw'] ?? '', $path.'?')) {
                    return $item['request'];
                }
            }
            $this->fail("No request for $path");
        }

        public function test_an_inline_validate_gives_the_body_with_the_rules_not_a_made_up_one(): void
        {
            $request = $this->request('fixture/book');
            $body = json_decode($request['body']['raw'], true);

            $this->assertSame(1, $body['provider_id']);
            $this->assertSame([1], $body['service_ids']);
            $this->assertSame('Password123!', $body['password']);
            $this->assertSame('Password123!', $body['password_confirmation']);
            $this->assertSame('pending', $body['status']);
            $this->assertStringNotContainsString('No FormRequest validation rules were detected', $request['description']);
            $this->assertStringContainsString('`provider_id`', $request['description']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} 10:00$/', $body['starts_at']);
            // An optional field is not sent with a made-up value (a coupon code to an app with no coupons), but the description lists it.
            $this->assertArrayNotHasKey('notes', $body);
            $this->assertArrayHasKey('email', $body); // required_without is conditionally required: it stays
            $this->assertStringContainsString('`notes`', $request['description']);
        }

        public function test_the_phone_example_is_one_the_app_accepts(): void
        {
            $body = json_decode($this->request('fixture/book')['body']['raw'], true);

            $this->assertSame('966', $body['phone_code']);
            $this->assertMatchesRegularExpression('/^5\d{8}$/', $body['phone']);
        }

        public function test_a_get_route_lists_what_it_validates_as_query_parameters(): void
        {
            $url = $this->request('fixture/slots')['url'];
            $query = collect($url['query'])->keyBy('key');

            $this->assertFalse($query['provider_id']['disabled']);
            $this->assertTrue($query['note']['disabled']);
            $this->assertArrayHasKey('service_ids[]', $query->all());
            $this->assertStringContainsString('provider_id=1', $url['raw']);
        }

        public function test_a_route_with_no_readable_rules_says_so_and_has_no_made_up_fields(): void
        {
            $request = $this->request('fixture/silent');

            $this->assertSame([], json_decode($request['body']['raw'], true) ?? []);
            $this->assertStringContainsString('could not be read', $request['description']);
            $this->assertStringContainsString('PostmanInlineFixtureController@silent', $request['description']);
            $this->assertStringNotContainsString('"key": "value"', $request['body']['raw']);
        }

        public function test_a_controller_can_state_the_example_body_for_rules_built_at_run_time(): void
        {
            $request = $this->request('fixture/stated');

            $this->assertSame(['kind' => 'booking', 'kind_id' => 7], json_decode($request['body']['raw'], true));
            $this->assertStringNotContainsString('cannot read', $request['description']);
        }

        public function test_a_rule_the_exporter_cannot_read_is_flagged_but_the_others_stay(): void
        {
            $request = $this->request('fixture/partial');
            $body = json_decode($request['body']['raw'], true);

            $this->assertArrayHasKey('title', $body);
            $this->assertStringContainsString('cannot read', $request['description']);
        }
    }

    enum PostmanFixtureStatus: string
    {
        case Pending = 'pending';
        case Done = 'done';
    }

    class PostmanInlineFixtureController
    {
        public function book(Request $request)
        {
            $request->validate([
                'provider_id' => ['required', 'integer'],
                'service_ids' => ['required', 'array', 'min:1'],
                'service_ids.*' => ['integer'],
                'starts_at' => ['required', 'date'],
                'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
                'status' => ['required', Rule::enum(PostmanFixtureStatus::class)],
                'password' => 'required|string|confirmed',
                'phone' => ['required', 'string'],
                'phone_code' => ['required', 'string', 'max:5'],
                'email' => ['required_without:phone', 'nullable', 'email'],
            ]);
        }

        public function slots(Request $request)
        {
            $rules = ['provider_id' => ['required', 'integer'], 'service_ids' => ['required', 'array'], 'service_ids.*' => ['integer'], 'note' => ['nullable', 'string']];
            $request->validate($rules);
        }

        public function silent(Request $request)
        {
            return response()->json(['ok' => true]);
        }

        public function partial(Request $request)
        {
            $extra = $this->extra();
            $request->validate(['title' => ['required', 'string'], 'other' => $extra]);
        }

        /**
         * @postman-body {"kind":"booking","kind_id":7}
         */
        public function stated(Request $request)
        {
            $request->validate(['kind' => ['required', 'in:'.implode(',', $this->kinds())], 'kind_id' => ['required', 'integer']]);
        }

        private function kinds(): array
        {
            return ['booking'];
        }

        private function extra(): array
        {
            return ['required'];
        }
    }
}
