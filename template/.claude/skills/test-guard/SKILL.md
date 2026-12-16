---
name: test-guard
description: "Review tests you wrote or changed before handoff: reject brittle, duplicated, mock-heavy or low-value tests. Use right after writing or refactoring tests, when reviewing a diff that has tests, or when asked to review tests."
---

# Test Guard

Coding agents over-generate tests: mock-heavy tests that assert internals, near-duplicates that differ by one value, tests that re-check the framework. They look productive and cost maintenance. Review the tests below against these rules after the first pass and before handing off. Flag what hides bugs or wastes effort; ignore cosmetic taste. Project testing rules (`laravel-testing`, `CLAUDE.md`) win on conflict.

For each test ask: **what specific bug does this catch that no other test catches?** No clear answer: delete it.

## The rules

1. **Behaviour, not implementation.** Assert responses, database state and observable side effects. Never assert that an internal method was called with arguments.
2. **Mock only at boundaries.** Network, payment/SMS/push providers, clock, randomness, external files. Never mock your own services, models, DTOs or Eloquent. Assert what the caller does with the response, not that the mock got arguments.
3. **One scenario per test; variants data-driven.** Same setup, different values: one `#[DataProvider]` test. Different setup or assertions: separate tests.
4. **Justify existence.** Delete tests of default values, constructors, constants, pass-through code, log strings.
5. **Name the scenario.** `test_client_cannot_cancel_a_paid_order`, not `test_cancel_2`.
6. **Regression tests are sacred.** A test reproducing a real bug stays; name or comment the incident.
7. **No framework guarantees.** A test that would pass with all project code deleted is worthless. Test your rules, casts, scopes, policies, validation, not that Laravel works.
8. **Real state objects.** Build real models with factories; never mock a model, DTO or value object.
9. **Real database when persistence is the subject** (sqlite in memory, real migrations). Do not mock the query builder.

## Laravel-specific smells

- `Event::fake()` / `Queue::fake()` with no assertion, or faking so broadly that observers under test are disabled.
- `assertTrue(true)`, an assertion-free test, or only `assertOk()` on an endpoint whose point is a side effect.
- Success tested, but not 401, 403, ownership (another user's record) and 422.
- Order-dependent tests, shared static state, real `sleep`, dependence on the current date or seed data not created in the test.
- A test edited to pass (loosened assertion, removed case, `markTestSkipped`) without a stated reason.
- Hard-coded ids or route strings where `route()` and factories work.
- Claims in the report ("all tests pass") with no command that ran them.

## Procedure

1. Read the test diff, then the code under test.
2. Check each test against the rules; run the touched tests targeted (`php artisan test --filter=...`).
3. Report in this form, grouped by file, nothing for clean files:

```
Rule N in tests/Feature/OrderTest.php::test_name
- What: one sentence
- Fix: one sentence
```

Severity: must fix = rules 1, 2, 8 and any test edited to pass; should fix = 3, 4, 5, 7; note only = 9. Rule 6 is never flagged.

Do not review untouched legacy tests unless asked. This skill does not run the full suite or decide what to test; see `laravel-testing`.

---

_Based on `test-guard` from guard-skills by Ahmed Nagdy (MIT, https://github.com/amElnagdy/guard-skills), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
