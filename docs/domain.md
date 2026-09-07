# Domain Model

The vocabulary and rules PlanForge is built on. Everything here predates the code: each rule below becomes either a database constraint, a test, or a branch in the scheduler.

---

## 1. Vocabulary

### The work

**Order** — a job from a customer. A header, little more: an identifier and a date.

**Order Line** — one line of that order: *make 500 of item X, due Friday*. Carries the item, the quantity, and the due date. An order may have several lines.

**Operation** — one step in making that line. Operations are sequenced; step 20 cannot begin until step 10 is complete.

```
Order  "SO-41872"
└── Line 1        500 × gear housing, due Fri 14 Mar
    ├── Op 10  Cut        machine group: saws        45 s/part
    ├── Op 20  Cast       machine group: furnaces    90 s/part   + 4 h cooling
    ├── Op 30  Paint      machine group: coating     20 s/part   + 2 h drying
    └── Op 40  Inspect    machine group: QA          15 s/part
```

**Routing** — the ordered set of operations for a line.

### The resources

**Machine** — a physical unit that performs one operation at a time. Belongs to a machine group; an operation is usually assigned to a *group*, and the scheduler chooses which member runs it.

**Tool** — a mould, die, or fixture that must be mounted in a machine for certain operations. A tool exists once. While mounted, no other machine can use it.

**Working window** — a concrete interval during which a machine is staffed and available, derived from its shift pattern minus breaks and closures.

**Changeover matrix** — a lookup of `(machine group, previous item, next item) → seconds`. The cost of switching a machine from producing one item to another.

Asymmetric: A→B need not equal B→A. Emptying a machine of white and filling it with black is one operation; going the other way is a scrubbing job, because one speck of black ruins the white.

Keyed by machine group as well as the pair, because the same switch costs differently on different equipment: A→B in a furnace involves a cool-down and reheat, while A→B on a coating line is a wipe. The scheduler choosing between candidate machines under R10 needs the cost that applies to the group it is considering, so a single figure per pair cannot serve.

Absence of a row does **not** mean zero. It means the switch has not been measured. Treating it as free would silently make sequencing costless, which is the exact effect R8 exists to prevent.

### The output

**Placement** — the scheduler's decision for one operation: which machine, starting when, ending when, and *why*.

**Schedule** — the full set of placements for a planning window. Valid only if every rule in Group 1 below holds.

---

## 2. Operation fields

| Field | Meaning |
|---|---|
| `sequence` | position in the routing (10, 20, 30 …) |
| `setup_seconds` | one-off preparation before the run begins |
| `cycle_seconds` | time to produce one cycle |
| `parts_per_cycle` | parts yielded per cycle — a four-cavity mould yields 4 |
| `teardown_seconds` | one-off tear-down after the run ends |
| `min_wait_after_minutes` | enforced wait before the *next* operation may start |
| `status` | see §5 |

Industry note: `cycle_seconds` and `setup_seconds` correspond to the REFA terms *te* (Zeit je Einheit) and *tr* (Rüstzeit) used across European manufacturing.

### Duration (R11)

```
duration = setup_seconds
         + ceil(cycle_seconds ÷ parts_per_cycle × quantity)
         + teardown_seconds
```

One formula. Every bar on the schedule is built from it.

---

## 3. The rules

### Group 1 — Physical invariants

A schedule violating any of these is not a poor schedule. It is impossible.

| # | Rule |
|---|---|
| **R1** | A machine performs at most one operation at any instant. |
| **R2** | A tool is used by at most one operation at any instant, across all machines. |
| **R3** | Within a line, an operation cannot start before its predecessor in `sequence` has ended. |
| **R4** | No operation is placed before the planning window's start. |
| **R5** | Operations run only inside working windows — never during breaks, closed shifts, or closures. |
| **R6** | An operation that has already begun on the floor cannot be moved. It is a fixed obstacle. |

R1 and R2 are enforced **in the database**, not only in code — see the exclusion constraints introduced in Phase 1.

### Group 2 — Business rules

Real preferences, negotiable in principle, enforced by default.

| # | Rule |
|---|---|
| **R7** | Due dates are soft. An operation that cannot meet its due date is still scheduled, and flagged late. |
| **R8** | Changeover time is reserved. The gap between two items on a machine belongs to the changeover and cannot be filled with other work. |
| **R9** | The wait declared by `min_wait_after_minutes` must elapse before the next operation begins. |
| **R10** | Where several machines can run an operation, prefer the least loaded — unless a busier machine avoids a materially larger changeover. |

R7 is deliberate: a scheduler that refuses to answer when a deadline is unreachable is useless. Schedule it, then show it is late.

R8 is what makes sequencing a real optimisation problem. Because changeover cost depends on the pair and on the equipment, the order in which jobs run changes total available capacity. Three jobs in white, black, white order pay for two changeovers including the expensive direction; the same three as white, white, black pay for one cheap one.

R9 is what stops the puzzle being trivial. A cooldown blocks the *next step* while leaving the *machine* free — a good scheduler fills that gap with unrelated work.

### Group 3 — Plan quality

Rules for choosing among schedules that are all legal.

| # | Rule |
|---|---|
| **R12** | Earliest possible placement. Idle capacity ahead of a distant due date is waste. |
| **R13** | Earliest due date is served first when contending for a slot. |
| **R14** | Fewer late lines is preferred over a more evenly distributed schedule. |

### Group 4 — Guarantees about the planner

Properties of the tool rather than of the schedule. These are what separate an engine you can operate from one you can only hope about.

| # | Rule |
|---|---|
| **R15** | Every run produces a preview. Nothing is written until it is committed. |
| **R16** | Failure is explicit. An operation that cannot be placed is reported as unplaced and never retains a stale placement. |
| **R17** | Every placement records why it landed where it did — the machine chosen, the constraints that bound it, the alternatives rejected. |
| **R18** | Deterministic. Identical input yields an identical schedule. |

R16 is a correctness rule, not a usability one: a stale placement that is invisible to conflict detection lets later operations double-book its machine.

R17 is what the AI layer in Phase 6 reads. A decision log written for a machine is also the best explanation for a human.

---

## 4. Default wait times

`min_wait_after_minutes` is a property of the operation, since a single order mixes instant steps with long cooldowns.

| Operation type | Wait after | Reason |
|---|---|---|
| Heat treatment | 480 min | furnace parts cool slowly |
| Casting / moulding | 240 min | cooling before handling |
| Painting / coating | 120 min | drying |
| Cutting, deburring, assembly, inspection | 0 | nothing to wait for |

Minutes, not days. Day-granularity lead times are common in ERP-derived systems and are too coarse to schedule around.

---

## 5. Status and mobility

Status is not a label. It is the scheduler's **permission to move an operation**.

```
PLANNED  →  RELEASED  →  SETUP  →  RUNNING  →  DONE
   ├──────── movable ────────┤   ├──── fixed ────┤
```

| Status | Scheduler may move it? |
|---|---|
| `PLANNED` | yes |
| `RELEASED` | yes |
| `SETUP` | **no** — preparation has begun, the operation is committed to its machine |
| `RUNNING` | **no** — the part is in the machine |
| `DONE` | **no** — historical |
| `CANCELLED` | ignored entirely |

Fixed operations are not skipped. They are loaded as **obstacles** that occupy their machine, so movable work schedules around them.

Getting this boundary wrong means instructing an operator to move a job already clamped in a machine.

---

## 6. Out of scope for v1

Deliberately excluded to keep the first build finishable. Each is real, and each roughly doubles some part of the difficulty.

| Deferred | Why it matters | Why not yet |
|---|---|---|
| **Anchor operations** | Pinning a bottleneck and scheduling backward and forward around it is how planners actually think | Turns one forward pass into a bidirectional constrained search |
| **People and skills** | A machine without a trained operator is not available | Adds a second, differently-shaped resource calendar |
| **Material availability** | Cannot cut steel that has not arrived | Requires inventory and supplier lead times |
| **Cost and energy** | Night tariffs change what is optimal | Turns a feasibility problem into a cost-optimisation one |

---

## 7. Provenance

The domain model here is drawn from studying how production MES and APS systems schedule discrete manufacturing, including the ways they fail at scale. The failure modes PlanForge is designed against — schedulers fused to a web request, silent placement failures, absent database-level invariants, and routing times that are never corrected against measurement — are characteristic of the category rather than of any one product.

No proprietary code, schema, or documentation is reproduced in this project.
