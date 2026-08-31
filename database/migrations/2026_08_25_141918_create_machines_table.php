<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A physical unit that performs one operation at a time.
     *
     * R1 — one operation per machine per instant — attaches to this table's
     * identity, but is not enforced here. It cannot be: R1 is a statement
     * about intervals, and this table holds no intervals. It becomes the
     * exclusion constraint on placements.
     *
     * shift_pattern_id is nullable
     * ----------------------------
     * NULL means: this machine has no calendar, and is therefore never
     * available. Not "use a default" — there is no default.
     *
     * The tempting alternative was NOT NULL, on the grounds that an
     * unschedulable machine is useless. Rejected for two reasons. First,
     * machine records arrive from the asset side before anyone has decided
     * calendars, and a machine's identity should not depend on a scheduling
     * decision. Second, CLAUDE.md enforces rules at the lowest layer for
     * *physical invariants* — things impossible in reality. A machine without
     * a calendar is not impossible, it is incomplete master data, which is a
     * different category and does not belong in a NOT NULL.
     *
     * R16's principle applies instead: failure is explicit. The scheduler
     * reports "machine skipped: no shift pattern" rather than the database
     * refusing the row hours earlier in an unrelated screen.
     *
     * Deferred: calendars change over time
     * ------------------------------------
     * One column cannot record that this machine moved from single-shift to
     * two-shift in September. The correct model is an effective-dated
     * assignment table (machine_id, shift_pattern_id, effective_from,
     * effective_to), which Phase 6 will want when comparing measured history
     * against what was planned at the time. Not in docs/domain.md, not needed
     * for v1, and cheap to add later because it replaces a column rather than
     * restructuring anything.
     *
     * is_active vs deletion
     * ---------------------
     * A decommissioned machine must stay: historical placements reference it,
     * and R17's decision log names it. So it is flagged, never deleted. Only
     * active machines are candidates for new work under R10.
     *
     * restrictOnDelete on both foreign keys: silently reassigning fifty
     * machines because someone deleted a machine group is worse than an error.
     */
    public function up(): void
    {
        Schema::create('machines', function (Blueprint $table) {
            $table->id();

            $table->foreignId('machine_group_id')
                ->constrained('machine_groups')
                ->restrictOnDelete();

            $table->foreignId('shift_pattern_id')
                ->nullable()
                ->constrained('shift_patterns')
                ->restrictOnDelete();

            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->boolean('is_active')->default(true);

            $table->timestampsTz();

            // R10 walks the candidate machines of a group. Active-only is the
            // normal case, so the flag leads the index.
            $table->index(['machine_group_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machines');
    }
};
