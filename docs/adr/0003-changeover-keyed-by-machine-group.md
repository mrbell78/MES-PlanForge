# ADR 0003 — Changeovers are keyed by machine group as well as the item pair

- **Date:** 2026-09-07
- **Status:** Accepted
- **Phase:** 1

## Context

R8 reserves changeover time: the gap between two items on a machine belongs to
the changeover and cannot be filled with other work. R8 is also what makes
sequencing an optimisation problem rather than a sort — because the cost depends
on which item preceded which, the order jobs run in changes how much the factory
can physically produce.

`docs/domain.md` originally defined the matrix as `(previous item, next item) →
minutes`: one figure per ordered pair, factory-wide.

That definition cannot express a fact that is true of real equipment. Switching
from item A to item B in a furnace means a cool-down and a reheat. The same
switch on a coating line is a wipe. Not a small difference — commonly an order
of magnitude.

R10 makes this load-bearing rather than cosmetic. When the scheduler chooses
between candidate machines in different groups, one of its inputs is *"what would
this switch cost here?"*. Under a single factory-wide figure, that question has
one answer regardless of which group is being considered, so R10's own tie-break
— prefer the least loaded machine unless a busier one avoids a materially larger
changeover — is comparing against a number that does not vary with the choice
being made.

## Options

**Option A — `(from_item, to_item)`.** The original definition. One figure per
ordered pair.

**Option B — `(machine_group, from_item, to_item)`.** A figure per pair per
equipment family.

**Option C — `(machine, from_item, to_item)`.** Per individual machine.

**Option D — Option B with a factory-wide default**, i.e. a nullable machine
group, overridden per group where a specific figure exists.

## Decision

**Option B.** The primary key is the triple; there is no surrogate `id`.

Option A is what the domain model said, and is wrong on the facts. Retrofitting
it later would mean rewriting the seed data and every lookup in the scheduler,
which is precisely the kind of change that is cheap now and expensive in Phase 3.

Option C is more precise than reality supports. Machines within a group are
interchangeable by definition — that is what makes them a group, and what gives
R10 a choice to make. Two furnaces in the same group differing in changeover cost
would mean they are not really interchangeable, which is a modelling error in the
grouping, not something the changeover matrix should paper over.

Option D was rejected for now on cost, not principle. It needs a precedence rule
in the scheduler and a nullable key column, and nothing has yet demonstrated that
defaults are wanted. It remains the natural extension if the seed data turns out
to be dominated by rows that agree across groups.

`docs/domain.md` §1 has been amended to match, rather than left to contradict the
schema. The source of truth is the document, so a divergence is a defect in the
document.

**Stored in seconds, not minutes**, despite the original wording. A changeover is
occupied machine time, like `setup_seconds` — not a wait, like
`min_wait_after_minutes`. It is added to placement arithmetic already expressed in
seconds, and mixing units at a use site is a bug that produces a plan the factory
cannot possibly achieve. This follows the CLAUDE.md convention: durations in
seconds, waits in minutes.

## Consequences

**Enabled**

- R10 can compare a real, group-specific cost when choosing among candidate
  machines.
- The asymmetry that already existed per pair now also varies by equipment, which
  is what the floor actually looks like.

**Costs and new obligations**

- **A full matrix is large.** Groups × items × (items − 1); ten groups and two
  hundred items is roughly 400,000 rows. Real matrices are sparse, so the seed
  generator must populate only pairs that occur in the routings, not the cross
  product. A dense generator here would produce a dataset that is both unrealistic
  and slow.
- **A natural primary key cannot contain NULL**, so Option D is not reachable
  without changing the key: it would become a nullable group plus a unique index
  plus a precedence rule. Recorded so that a later "just make it nullable" is
  understood as a key change, not a column change.
- **Absence of a row is now a scheduler decision, not a data question.** Nothing in
  the schema requires both directions of a pair to exist, and treating a missing
  row as zero would silently make sequencing free — the exact effect R8 exists to
  prevent. Phase 3 must choose an explicit fallback and surface it, in keeping with
  R16 and R17. `docs/domain.md` now states that absence means unmeasured.
- **`from_item_id <> to_item_id` is enforced**, so the matrix cannot express a
  re-setup between consecutive batches of the *same* item — mould cleaning, for
  instance. If that is ever needed it is a different quantity and belongs in its
  own column, not disguised as a changeover to itself.

## Notes

The decision is deliberately narrower than "model changeover properly". Sequence
dependence across *operations* — where the cost depends on tooling state rather
than item identity — is a further step this does not take, and one that Phase 3
is better placed to judge.
