# PlanForge

**A production scheduling engine for factories.** It answers one question: *which machine makes which job, and when?*

> 🚧 **Status: in development.** Phase 0 of 7 complete — see [Roadmap](#roadmap).

---

## The problem

A factory has 50 machines. Customers send orders: *"500 gear housings by Friday."*

But a gear housing isn't made in one go. It takes steps, in order:

```
   cut  →  cast  →  cool  →  paint  →  inspect
    A       B                  C         D
```

Now multiply that by 200 open orders. You have roughly **1,000 jobs to fit onto 50 machines**, and the rules are unforgiving:

- a machine does **one job at a time**
- a tool is **mounted in one machine** — nobody else can use it until it comes out
- switching a machine from part A to part B costs **changeover time**
- some steps need **hours of cooling** before the next step can begin
- machines are **closed** nights and weekends
- everything has a **deadline**

Today this is done by hand, in a spreadsheet, and it is wrong by the time it's printed.

PlanForge solves the puzzle and returns a schedule:

```
Machine A  ████ order 1 ████  ░clean░  ██████ order 7 ██████
Machine B          ████ order 1 ████        ███ order 3 ███
Machine C   ███ order 4 ███   ·····cooling·····   ██ order 1 ██
           └──────────────────── time ────────────────────→
```

---

## What makes it interesting

Scheduling is a constraint satisfaction problem wearing a business suit. Three things make it genuinely hard:

**Order changes capacity.** Because changeover cost depends on *which* part preceded *which*, the sequence you pick changes how much the factory can produce. Sorting by deadline is not a solution.

**Waiting is not idling.** An 8-hour cooldown blocks the next step but leaves the machine free. A good scheduler fills that gap with unrelated work. A naive one leaves the factory idle.

**Reality disagrees with the plan.** The routing says 45 seconds per part. The floor measures 58. Every plan built on the paper number is wrong from the moment it's printed.

---

## What this one does differently

PlanForge is modelled on production MES scheduling systems, including their failure modes. Four deliberate corrections:

| Common in production systems | PlanForge |
|---|---|
| Scheduler embedded in a web controller, fused to the ORM | Pure domain engine — no framework imports, fully unit-testable |
| Runs synchronously in an HTTP request; large datasets exhaust memory | Async job with progress, cancellation, and a dry-run preview |
| No way to assert a schedule is *valid* | Property-based tests: no overlap is ever possible, for any input |
| Static routing times, never corrected | Measured cycle times feed back and improve the next plan |

That last row is the point of the project. **The plan gets better every week without anyone editing it.**

---

## Design

The rules the engine must satisfy — 18 of them, split into physical invariants, business preferences, and guarantees about the planner itself — are written up in **[docs/domain.md](docs/domain.md)**.

Two ideas drive the architecture:

1. **The database refuses invalid data.** Machine double-booking is prevented by an exclusion constraint, not by application logic that can be bypassed by a bug.
2. **The core knows nothing about the outside world.** The scheduler is plain PHP with no database, HTTP, or framework dependency, so it can be tested exhaustively without infrastructure.

---

## Stack

PHP 8.4 · Laravel 13 · PostgreSQL 16

Chosen deliberately: Postgres over an extension-based time-series database, and hand-rolled partitioning over managed abstractions, so the mechanisms are visible rather than hidden. Decisions are recorded as ADRs in `docs/adr/`.

---

## Roadmap

- [x] **0 · Domain model** — vocabulary and the 18 rules, on paper
- [ ] **1 · Schema & dataset** — Postgres schema with DB-enforced invariants, seeded to ~4,000 operations across ~50 machines
- [ ] **2 · Capacity engine** — shift patterns and breaks resolved into bookable time windows
- [ ] **3 · Scheduler core** — framework-free placement engine, constraint by constraint, with property-based tests
- [ ] **4 · Async execution** — queued job, progress streaming, cancellation, dry-run preview before commit
- [ ] **5 · Read path** — Gantt API, query plans, indexes, published load-test numbers
- [ ] **6 · AI** — explain a placement · retrieve planning rules · predict real durations from measured history
- [ ] **7 · Operations** — containerised, CI, deployed, traced, with a zero-downtime migration writeup

Each phase ships tagged and deployed.

---

## Running it

Not yet runnable — Phase 1 introduces the schema and seed data. Setup instructions land with it.
