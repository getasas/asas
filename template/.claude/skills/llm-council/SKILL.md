---
name: llm-council
description: "Run a decision through a council of 5 independent advisors (Contrarian, First Principles, Expansionist, Outsider, Executor), anonymous peer review, then a chairman verdict. Based on Karpathy's LLM Council. Use for EVERY decision Claude would otherwise take alone (design, structure, naming, placement, library, behaviour change, order of work, how to fix), and whenever the user says 'council this', 'run the council', 'pressure-test this', 'which option'. Not for mechanical steps with one obvious answer or decisions the user already made."
---

# LLM Council

One answer from one model might be great or mid, and you cannot tell. The council runs the question through 5 advisors with different thinking styles, has them review each other anonymously, and a chairman gives one recommendation.

## When to run it

- **Always** when Claude is about to choose between options on its own: design, schema, structure, naming, folder placement, library, API contract, scope of a fix, order of work, how to resolve a conflict between sources.
- **Never** for mechanical steps with one right answer (read a file, fix a typo, follow an existing rule) or a decision the user already made (do not re-open it).
- Several small related decisions go to the council together, in one framed question.
- The user is told the verdict in a short summary before Claude acts on it. A business decision that only the user can make (pricing, policy, client rules) still goes to the user, with the council's recommendation attached.

## The five advisors

1. **The Contrarian:** looks for what is wrong, missing, or will fail. Assumes a fatal flaw exists and hunts it.
2. **The First Principles Thinker:** asks what we are actually trying to solve; strips assumptions; may say the question is wrong.
3. **The Expansionist:** looks for upside and adjacent opportunity others miss.
4. **The Outsider:** has no context; reacts only to what is on the page; catches the curse of knowledge.
5. **The Executor:** only cares whether it can be done and what the first step is on Monday morning.

## Procedure

### 1. Frame the question (with the purpose)

Every advisor must understand what we do and why. Before framing, read:

- `CLAUDE.md` (what the project is, for which client) and `.docs/current-status.md` (current state).
- Earlier records in `.docs/decisions/` so the same ground is not re-counciled.
- Files the user pointed at.

Never put secrets, `.env` content, or personal data in the question.

The framed question always has: **Purpose** (what the project is for and who uses it, from `CLAUDE.md`, and the BRD in `.docs/private/` when there is one), **State** (what exists now, what was found), **Decision** (the options, neutral, no steering), **Stakes** (what a wrong call costs). If the question is too vague, ask the user one clarifying question.

### 2. Convene (5 sub-agents in parallel)

Spawn all five in one message. Each gets its advisor description, the framed question, and: "Respond independently. Do not hedge or balance. Lean fully into your angle. 150-300 words, no preamble."

### 3. Peer review (5 sub-agents in parallel)

Anonymize the five answers as Response A to E in random order. Each reviewer answers: (1) strongest response and why, (2) biggest blind spot and what it misses, (3) what ALL responses missed. Under 200 words. Skip this round only when the five answers are unanimous, and say so in the record.

### 4. Chairman

One agent gets the question, the de-anonymized answers, and the reviews, and writes: Where the Council Agrees / Where it Clashes / Blind Spots Caught / The Recommendation (a real answer, may side with a dissenter) / The One Thing to Do First.

### 5. Report and record

- Show the verdict in chat, scannable, with the one first step.
- Save a short record to `.docs/decisions/NNNN-slug.md` from `0000-template.md` (question, advisors' result, verdict). Keep it under a page.
- Then act on the recommendation, unless it is a decision reserved for the user.

## Notes

- Spawn advisors in parallel, never one after another (earlier answers bleed into later ones).
- Advisors do not edit files or run commands; they only think and answer.
- The chairman may disagree with the majority if the dissenter's reasoning is strongest.
- Do not council trivial questions.

---

_Based on the `llm-council` skill by Ole Lehmann (https://github.com/tenfoldmarc/llm-council-skill; its README says MIT), rewritten for this kit. It follows the method of Andrej Karpathy's LLM Council (https://github.com/karpathy/llm-council), which states no licence: credited as the idea only, none of its code is used. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
