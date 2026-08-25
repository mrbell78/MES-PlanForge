# ADR 0002 — Where the factory timezone lives

- **Date:** 2026-08-25
- **Status:** Accepted
- **Phase:** 1

## Context

Shift patterns are declared in wall-clock time: *Monday, 06:00, eight hours*.
R5 requires operations to run only inside working windows, and a working window
is a pair of instants. Converting a wall-clock declaration into an instant needs
a timezone, and the conversion is not a fixed offset:

```
Monday 06:00 in Berlin, January  →  05:00 UTC   (CET,  +01)
Monday 06:00 in Berlin, July     →  04:00 UTC   (CEST, +02)
```

The same pattern row means two different instants depending on the date. On a
transition night, a window spanning 02:00–03:00 is 23 or 25 hours wide.

A scheduler that assumes a fixed offset misplaces an hour of work twice a year,
silently, in a way no test written in UTC will catch.

`docs/domain.md` has no concept of a site or plant, and multi-site is not in
scope for v1.

## Options

**Option A — one project-level setting.** A single configured timezone for the
whole installation.

**Option B — a `timezone` column on `shift_patterns`.** Each pattern declares
the clock its times refer to.

**Option C — a `timezone` column on `machines`.** A machine is physically
somewhere; the timezone follows the hardware.

**Option D — a `sites` table** carrying the timezone, with machines belonging to
a site. The fully normalised answer.

## Decision

**Option A.** `config('planforge.factory_timezone')`, overridable per
environment via `PLANFORGE_FACTORY_TIMEZONE`, defaulting to `Europe/Berlin`.

Option B misplaces the fact. A timezone is not a property of a shift pattern —
"two-shift standard" is a description of working hours, and attaching a
timezone to it would force a duplicate pattern per region for no gain.

Option C stores one answer fifty times and permits fifty different answers,
which is a constraint problem invented from nothing.

Option D is correct and premature. It introduces an entity the domain model does
not have, to serve a requirement no one has stated. If multi-site ever arrives,
`sites` is a clean addition — a table, a foreign key, and a resolution rule —
rather than an unpicking of anything decided here.

This setting is deliberately separate from `config('app.timezone')`, which stays
`UTC`. Every timestamp in the database is `timestamptz` and is handled in UTC.
`factory_timezone` is used only when *interpreting* a wall-clock shift
declaration, never for storage or display.

## Consequences

**Enabled**

- Phase 2's window resolver has exactly one place to read the timezone from, and
  reading it is explicit rather than implied by the server's locale.
- Changing the assumption is one environment variable, not a migration.

**Costs and new obligations**

- **Single-site is now an assumption in the code, not just in the roadmap.** Any
  future second site is a schema change, not a data change.
- **Phase 2 must be tested across a DST boundary.** A resolver that only ever
  sees UTC-stable dates will pass its tests and still be wrong in late March. At
  minimum: a 23-hour day, a 25-hour day, and a shift spanning the transition
  hour itself.
- Seed data and tests must not assume the factory timezone equals the machine's
  system timezone. The development machine here runs at +06; the configured
  factory is at +01/+02. That divergence is useful — it will surface any place
  that silently relies on the local clock.
- Nothing in the database records the timezone a stored window was derived from.
  If the setting is changed after a run is committed, previously computed
  windows do not move, and the mismatch is not detectable from the data. Phase 2
  should record the timezone on `schedule_runs` if that matters; deliberately
  not decided here.

## Notes

The default of `Europe/Berlin` follows `docs/domain.md`, which frames the domain
in European manufacturing terms and cites REFA vocabulary. It is a default, not
a claim about any real factory.
