---
name: laravel-testing
description: "How to write and run tests in this Laravel API: test-first thinking, feature tests per endpoint, factories, fakes, assertions, isolation, and the kit's run policy (targeted while working, full suite before delivery). Use when adding or changing behaviour, writing or fixing tests, or deciding what to run."
---

# Laravel Testing

## Run policy (kit rule, overrides habit)

- Tests are written **with each module** (same task, same commit as the code).
- While working run **targeted**: `php artisan test --filter=OrderTest` or `php artisan test tests/Feature/OrderTest.php`, or `--group=`. Run from `backend/`.
- The **full suite** (`php artisan test`) runs only before delivery or when the user asks. Do not run it after every edit.
- Database is **sqlite in memory** (see `phpunit.xml`); no MySQL needed. Do not point tests at a real database.
- Format changed files with `vendor/bin/pint <files>` at commit time.
- **Never claim a test ran that did not.** The final report says: which tests were run (command), which passed, which failed or were skipped, and what was not run.
- A test that fails is reported as failing. Do not weaken, skip or delete a test to get green; fix the code or say why the test is wrong.

## Test-first loop (for bugs and rules)

1. Write the smallest test that expresses the behaviour or reproduces the bug. Run it targeted: it must fail for the right reason.
2. Write the minimum code to pass. Run it again.
3. Refactor with the test green. Run the related targeted tests.
4. For a whole module, finish with the module's own test file(s), then the pre-delivery full run.

## What to test

- Observable behaviour through the HTTP layer first (feature test). Unit tests only for logic that needs no framework (value objects, enums, pure helpers).
- Cover every decision you changed: each branch, validation rule, calculation, permission.
- For each endpoint: success shape (`status`, `message`, `data` envelope), 401 unauthenticated, 403 without permission, 404/403 for another user's record, 422 per important validation rule, and the side effect (row, event, notification, job).
- Skip framework guarantees (that `required` validates, that Eloquent saves). Test your rules on top of them.
- Every bug fix gets a regression test; keep it.

## Structure

- `tests/Feature/` for requests, `tests/Unit/` for plain logic. One file per module or controller; name for the scenario: `test_client_cannot_read_another_clients_order`.
- Arrange, act, assert. One scenario per test. Several inputs with the same setup become one `#[DataProvider]` test.
- Follow the neighbouring tests' style before inventing one (read the file next to yours).
- Use `RefreshDatabase` (or the project trait already used), factories for data, and the kit's helpers for acting as a user type. Create only the rows the test needs.

Example for a project with the admin module (check `.docs/kit/kit.profile.json`):

```php
public function test_admin_without_permission_gets_403(): void
{
    $admin = User::factory()->admin()->create();           // role without orders.index
    $this->actingAs($admin, 'api')
        ->getJson(route('admin.orders.index'))
        ->assertForbidden();
}
```

## Assertions

- Assert the response status and the envelope: `->assertOk()->assertJsonPath('status', true)->assertJsonStructure(['status','message','data'])`.
- Assert state: `assertDatabaseHas`, `assertDatabaseMissing`, `assertSoftDeleted`, counts. Prefer a specific assertion over `assertTrue($a == $b)`.
- For validation use `assertJsonValidationErrors(['field'])` or the envelope's errors key as the kit returns it.

## Isolation

- Fake only at the boundary: `Http::fake()`, `Queue::fake()`, `Event::fake([X::class])`, `Notification::fake()`, `Mail::fake()`, `Storage::fake()`, `Bus::fake()`. Fake narrowly; do not `Event::fake()` everything (it disables observers the test may rely on).
- Never mock your own services, models, DTOs or Eloquent. Use real objects and factories. If it is hard to build, that is design feedback.
- Freeze time with `$this->travelTo(...)`, not real `sleep`. Seed randomness or avoid it.
- Side effects run after commit: test that the job/notification is dispatched after the request, and not when the transaction rolls back.
- Real infrastructure (queue `sync`, cache `array`) comes from `phpunit.xml`; do not change it per test.

## Factories and data

- Every model has a factory with valid defaults and named states (`->admin()`, `->inactive()`). Add the factory in the same task as the model.
- No shared mutable fixtures between tests; each test builds its data.
- Literal values that matter to the assertion are written in the test, not hidden in a factory.

## Speed

- Prefer `Hash` rounds low in testing (`BCRYPT_ROUNDS=4` in `phpunit.xml`), no real HTTP, no sleeping.
- Do not seed the whole database in each test; seed only what the test reads (roles, permissions).

## Before handoff

Run `test-guard` on the tests you wrote or changed, then follow `laravel-verification`.

---

_Based on `laravel-testing` from the agent-skills collection by Asyraf Hussin (MIT, https://github.com/AsyrafHussin/agent-skills), `laravel-tdd` by Affaan Mustafa (MIT, https://github.com/affaan-m/ECC) and `testing-best-practices` from Laravel Boost (MIT, https://github.com/laravel/boost), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
