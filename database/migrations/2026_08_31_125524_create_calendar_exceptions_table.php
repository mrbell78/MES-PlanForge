<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A period that overrides the shift pattern: a closure, or extra staffing.
     *
     * Closes out the calendar group. Together with shift_patterns,
     * shift_pattern_days and shift_breaks this is the complete input to R5;
     * Phase 2 resolves all four into bookable windows.
     *
     * machine_id is nullable
     * ---------------------
     * NULL means factory-wide: Christmas, a stocktake, a power cut. A value
     * means one machine: planned maintenance, a rebuild.
     *
     * "Close a whole machine group" is deliberately not a third case. It is
     * expressible as one row per machine in the group, and a target that can
     * be one of three things needs three nullable columns plus a CHECK
     * enforcing exactly one — machinery that earns its place only once
     * somebody actually needs group-level closures.
     *
     * Instants, not dates
     * ------------------
     * Maintenance is routinely half a day: "machine 7, Tuesday 14:00 to
     * 18:00". A date range cannot say that. A whole-day closure is the easy
     * case of an instant range, so instants cost nothing and buy the harder
     * case. Per ADR 0002 the boundaries are absolute moments, so whoever
     * enters "25 December" is converting from factory wall-clock at entry
     * time, not leaving it ambiguous in the data.
     *
     * `effect` as text with a CHECK, not a native enum
     * -----------------------------------------------
     * This sets the convention for status-like columns in the rest of the
     * schema, including operations.status and schedule_runs.status. A Postgres
     * enum type can gain values but not lose or reorder them without being
     * recreated, and a CHECK is one ALTER to change. The set of things a
     * domain calls a status is exactly the set it gets wrong first.
     *
     * Overlaps are legal
     * ------------------
     * No exclusion constraint here, and that is not an omission. A factory
     * holiday and a machine rebuild may legitimately overlap, as may a
     * closure and an added Saturday shift. Overlap is a resolution question
     * for Phase 2 — later effects apply on top of earlier ones — not a
     * contradiction for the database to refuse.
     */
    public function up(): void
    {
        Schema::create('calendar_exceptions', function (Blueprint $table) {
            $table->id();

            // NULL = factory-wide. An exception naming a machine that no
            // longer exists means nothing, hence cascade rather than restrict.
            $table->foreignId('machine_id')
                ->nullable()
                ->constrained('machines')
                ->cascadeOnDelete();

            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');

            $table->string('effect', 16);
            $table->string('reason', 120)->nullable();

            $table->timestampsTz();
        });

        DB::statement("
            ALTER TABLE calendar_exceptions
            ADD CONSTRAINT calendar_exceptions_effect_known
            CHECK (effect IN ('closed', 'open'))
        ");

        // A zero-length or inverted exception overrides nothing and would
        // resolve to an empty window, silently. The same guard is owed to
        // placements in migration 14, where an empty range would slip past
        // the R1 exclusion constraint entirely: && is false for empty ranges.
        DB::statement('
            ALTER TABLE calendar_exceptions
            ADD CONSTRAINT calendar_exceptions_ends_after_starts
            CHECK (ends_at > starts_at)
        ');

        // Derived, never written. Phase 2 asks "which exceptions touch this
        // window?", which is one && against a range rather than four
        // inequalities against two columns. Generating it means the range can
        // never disagree with the columns it came from, and fixes the '[)'
        // bound in one place — the same bound that decides whether two
        // adjacent periods touch or overlap.
        DB::statement("
            ALTER TABLE calendar_exceptions
            ADD COLUMN during tstzrange
            GENERATED ALWAYS AS (tstzrange(starts_at, ends_at, '[)')) STORED
        ");

        // Phase 2's hot lookup is "exceptions affecting this machine over this
        // window". A btree would serve a table this small, but the GiST index
        // is what makes && fast and rehearses exactly the shape migration 14
        // needs for R1. btree_gist is what allows machine_id to sit in a GiST
        // index alongside a range.
        DB::statement('
            CREATE INDEX calendar_exceptions_machine_during_index
            ON calendar_exceptions USING gist (machine_id, during)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_exceptions');
    }
};
