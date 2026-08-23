# ADR 0001 — Where the scheduler's output is stored

- **Date:** 2026-08-20
- **Status:** Accepted
- **Phase:** 1

## Context

The scheduler decides, for each operation, which machine runs it and over what
interval. That output has to be stored somewhere.

Two constraints from [docs/domain.md](../domain.md) bear directly on the choice:

- **R15** — every run produces a preview, and nothing is written until it is
  committed. A proposed schedule and the schedule the floor is currently working
  to must therefore be able to exist at the same time.
- **R17** — every placement records why it landed where it did: the machine
  chosen, the constraints that bound it, the alternatives rejected.

A third consideration is comparison. Being able to ask *"what did last Monday's
run decide, and how does today's differ?"* is how a planner builds trust in the
engine.

## Options

**Option A — planned machine, start and end as columns on `operations`.**

The conventional approach, and the one most ERP-derived systems take. One row per
operation, planning result written in place.

**Option B — a `placements` table whose rows belong to a `schedule_run`.**

`schedule_runs` is the header for one execution of the scheduler; `placements`
holds one row per placed operation, referencing the run.

## Decision

**Option B.**

Option A cannot represent two schedules at once. One set of columns per operation
holds one answer, so producing a preview means either overwriting the committed
schedule before anyone has approved it, or shadowing it in a second set of columns
— which is Option B with worse ergonomics. R15 rules Option A out on correctness
grounds, not stylistic ones.

Option B also gives R17 somewhere to live. A reason belongs to a *decision*, not to
an operation: the same operation placed by two different runs has two different
reasons. And because runs are rows rather than overwrites, past runs survive for
comparison at no extra cost.

## Consequences

**Enabled**

- R15 is implementable: a run can be built, inspected and discarded without
  touching committed data.
- R17 has a natural home — a reason column per placement.
- R16 becomes cheap. An operation that cannot be placed simply has no placement
  row in that run, so a stale placement from an earlier run cannot leak into a
  later one and hide a conflict.
- Run-to-run comparison is a query, not a feature to build.

**Costs and new obligations**

- Reading *"when does operation 30 run?"* is no longer a column read. It requires
  a join to `placements` and a notion of which run is authoritative.
- **The R1 and R2 exclusion constraints must be scoped by run.** A constraint on
  `(machine_id, interval)` alone would reject a preview run's placements for
  colliding with the committed run's, making R15 impossible. They become:

  ```
  EXCLUDE USING gist (schedule_run_id WITH =, machine_id WITH =, during WITH &&)
  ```

  R1 therefore reads as *no machine is double-booked within a single run*, which is
  the only reading under which two schedules can coexist.
- **"At most one committed run" is a new invariant** that did not exist under
  Option A, where it was implicit in there being only one set of columns. It needs
  its own database guard rather than service-layer checking — a partial unique
  index over `schedule_runs` restricted to the committed status.
- More rows. One run over the seeded dataset is roughly 4,000 placements, and runs
  accumulate. Retention or partitioning is a question for later, deliberately not
  answered here.

## Notes

The costs are all reading and bookkeeping costs. The thing Option A buys — a
cheaper read path — is recoverable later with a view or a cached current-run
pointer. The thing Option B buys cannot be recovered at all once the schema is
built the other way.
