---
name: clean-code
description: "Clean-code principles plus detection of AI-generated 'slop' in PHP/Laravel: SOLID where it pays, DRY, KISS, YAGNI, naming, small functions, and removal of comment narration, needless interfaces, defensive overdose and mock-everything tests. Use when writing, reviewing or refactoring code, and before handoff to remove noise."
---

# Clean Code and Slop Check

Goal: code a teammate would approve without asking "why is this here?". Consistency with the existing code beats any rule below.

## Principles (apply with judgment)

- **KISS / YAGNI:** the simplest code that meets today's requirement. No interface with one implementation, no factory for one product, no config option nobody sets, no "future" hook, no generic helper used once.
- **DRY, but late:** extract on the third real repetition, and only when the copies change for the same reason. Duplication is cheaper than the wrong abstraction.
- **Single responsibility:** a class or function that needs "and" to be described is two things. Keep controllers thin, services about one use case.
- **Open/closed, Liskov, interface segregation, dependency inversion:** use them when there are truly several implementations (payment gateways, SMS drivers). Inject dependencies through the constructor; do not `new` collaborators inside methods.
- **Law of Demeter:** no `$order->user->profile->address->city` chains in services; ask the owner.
- **Fail early:** guard clauses and early returns instead of nested `if/else`; exceptions with meaning instead of `false`/`null` flags.
- **Immutability and types:** `readonly`, enums for fixed sets, typed properties and returns, value objects for money-like data. No magic strings or numbers repeated: name them.

## Naming and size

- Names state intent: `calculateRefundAmount`, not `process`, `handle2`, `data`, `helper`, `manager`, `util`. Booleans read as questions (`isActive`, `hasPaid`).
- Functions do one thing, around 20 lines, up to 3 parameters (more: a DTO or value object). Files over about 300 lines are a split signal.
- Comments explain **why** (a constraint, a trade-off, a workaround). Never narrate **what** the next line does.

## Slop checklist (remove before handoff)

| Smell | Fix |
|---|---|
| Comment narrates code (`// loop through users`), docblock repeating the signature, section banners | Delete; keep only the "why" |
| Generic names (`$data`, `$result`, `$temp`, `Helper`, `Manager`) | Rename to the domain word |
| Interface, abstract class, factory or service wrapper with one caller/implementation | Inline it |
| Defensive overdose: null checks on typed non-null values, `try/catch` that logs and rethrows or swallows, validation repeated in the service after the FormRequest | Remove; catch only what you can handle, with the specific exception |
| `catch (\Exception $e)` with a generic message | Catch the specific type, or let it reach the handler |
| External call (HTTP, SMS, payment) with no timeout or retry policy | Add timeout, and retry only when idempotent |
| Dead code, commented-out code, unused imports, unused parameters, TODOs with no owner | Delete (git remembers) |
| Over-uniform code: every method has the same try/catch/log shape, the same docblock | Keep only what each method needs |
| Tests that mock everything, assert mock calls, or duplicate each other | See `test-guard` |
| New layer or abstraction "for flexibility" | Remove unless something calls it today |
| Copy-pasted block of 10+ lines elsewhere in the repo | Reuse or extract (third time) |

## "Would this pass code review?" filter

For each new class, method or comment ask: does it solve a requirement given now? Does a simpler existing thing already do it? Would I be comfortable explaining it in one sentence? If no, cut it.

## Procedure

1. Read the diff (or the file) and the neighbouring code for the house style.
2. Fix the smells you introduced; do not rewrite untouched code unless asked. If you find old smells, list them separately and do not mix refactors into a feature commit.
3. Run Pint on touched files and the targeted tests; behaviour must not change in a cleanup.
4. Report: what was removed or renamed, what was left on purpose, anything needing a decision.

---

_Based on `clean-code-principles` and `code-slop` from the agent-skills collection by Asyraf Hussin (MIT, https://github.com/AsyrafHussin/agent-skills), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
