# PlanForge — project context

Read this first. It is loaded automatically at the start of every session in this repository.

## What this is

A production scheduling engine for discrete manufacturing: given orders, routings, machines, tools and shift calendars, decide which machine runs which operation and when. See [README.md](README.md) for the problem statement and [docs/domain.md](docs/domain.md) for the domain model.

It is built as a learning project. Depth of understanding matters more than delivery speed, and there is no deadline.

## Status

**Phase 0 complete** — domain model and rules written up.
**Phase 1 next** — schema and seed dataset.

The roadmap with all eight phases lives in [README.md](README.md#roadmap). Update the checkboxes as phases land.

### Open decision, to settle at the start of Phase 1

Where the scheduler's output is stored:

- **Option A** — planned machine/start/end as columns on `operations`. Conventional.
- **Option B** — a separate `placements` table belonging to a `schedule_run`. **Recommended.**

Option B is not a stylistic preference. Rule **R15** requires a preview before commit, which means a proposed schedule and the committed schedule must coexist. One set of columns per operation cannot represent two schedules, so R15 rules out Option A. Option B also carries R17 (a recorded reason per placement) and preserves past runs for comparison.

## How this project is built

**[docs/domain.md](docs/domain.md) is the source of truth.** It defines 18 rules across four groups. Every one of them must end up as a database constraint, a test, or an explicit branch in the scheduler — if a rule has no such home, either the rule or the implementation is wrong.

**Design decisions are recorded as ADRs** in `docs/adr/`, numbered and dated. Anything that a future reader would otherwise have to reverse-engineer from the code belongs in one.

**Rules are enforced at the lowest possible layer.** R1 (one job per machine) and R2 (one job per tool) are Postgres exclusion constraints, not service-layer validation — a bug in the scheduler must not be able to produce a double-booked machine.

**The scheduler core is framework-free.** No Eloquent, no HTTP, no container. Plain PHP, testable without a database. If a scheduler class needs a framework import, the design is wrong.

## Working agreement

- **Explain before implementing.** Present the plan and the reasoning, get agreement, then build. Do not write code that has not been discussed.
- **Split the work.** Design-bearing code — schema, constraints, the scheduler core — is written by the project owner, with the assistant explaining first and reviewing after. Mechanical code — seed generators, factories, boilerplate — is written by the assistant.
- **One phase at a time.** Finish and tag a phase before opening the next.

## Provenance rule

This project reproduces no proprietary code, schema, documentation, or naming from any employer or third-party product. The domain knowledge — how routings, changeovers, capacity and cooldowns behave — is general to manufacturing and is modelled here independently. Field and table naming is deliberately chosen fresh rather than mirrored from any existing system.

If a design draws on how commercial MES/APS systems behave, describe the behaviour and the reasoning, never the source.

## Stack and local environment

- PHP 8.4, Laravel 13
- PostgreSQL 16, running natively via Homebrew (`brew services`) — **not** in a container
- No Docker installed. Containerisation is deliberately deferred to Phase 7 so it is not on the critical path
- `pgvector` is not installed yet; it is needed from Phase 6
- No Redis; queue driver decision belongs to Phase 4

Postgres extensions already available and relied on: `btree_gist` (exclusion constraints), `pg_trgm`, `pg_stat_statements`.

## Conventions

- Field names are English and explicit: `cycle_seconds`, `setup_seconds`, `parts_per_cycle`, `min_wait_after_minutes`. Industry shorthand (REFA *te* / *tr*) is documented in `docs/domain.md` but not used in code.
- Durations are stored in seconds, waits in minutes, and both are named accordingly.
- Timestamps are `timestamptz`.
