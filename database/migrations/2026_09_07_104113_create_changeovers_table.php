<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The cost of switching a machine from producing one item to another.
     *
     * R8 lives here, and R8 is what makes this an optimisation problem rather
     * than a sorting problem: because the cost depends on which pair, the
     * order jobs run in changes how much the factory can physically produce.
     *
     * Keyed by machine group as well as the item pair
     * ----------------------------------------------
     * docs/domain.md defines a changeover as (previous item, next item) alone.
     * This table adds machine_group_id, because switching A to B on a furnace
     * costs nothing like switching A to B on a paint line, and the scheduler
     * choosing between candidate machines under R10 needs the cost that
     * applies to the group it is considering.
     *
     * That is a deliberate divergence from the source of truth, and
     * docs/domain.md should be amended to match rather than left to disagree.
     *
     * Natural composite primary key, no surrogate id
     * ---------------------------------------------
     * Unlike every other table here, this one has no id column. The triple
     * *is* the identity: there is nothing else a row could be, and every read
     * is a lookup by the triple. A surrogate key would add a column, an index
     * and a uniqueness constraint on the triple anyway, for nothing.
     *
     * One consequence worth naming: a primary key cannot contain NULL, so a
     * factory-wide default matrix — NULL group, overridden per group, the
     * pattern calendar_exceptions uses — is not expressible here. If defaults
     * turn out to be wanted, this becomes a nullable group with a unique index
     * and a precedence rule in the scheduler. Not free, but not a rewrite.
     *
     * Seconds, not minutes
     * -------------------
     * docs/domain.md describes the matrix in minutes. Stored in seconds per
     * the CLAUDE.md convention that durations are seconds and waits are
     * minutes: a changeover is occupied machine time, like setup_seconds, not
     * a wait like min_wait_after_minutes. It is added to placement arithmetic
     * that is already in seconds, and a x60 at every use site is a bug waiting
     * to happen.
     *
     * Asymmetric by construction
     * -------------------------
     * A to B and B to A are separate rows and need not agree. Nothing here
     * requires both to exist, which leaves Phase 3 a question the schema
     * cannot answer for it: what does the scheduler do when a pair is missing?
     * Treating absence as zero is the dangerous reading — it silently makes
     * sequencing free. Absence more likely means "not yet measured".
     *
     * Sparsity
     * -------
     * A full matrix is groups x items x (items - 1); ten groups and two
     * hundred items is roughly 400,000 rows. Real matrices are sparse, and the
     * seed generator should populate only pairs that actually occur in the
     * routings rather than the cross product.
     */
    public function up(): void
    {
        Schema::create('changeovers', function (Blueprint $table) {
            // Meaningless without its group: once a group has no machines
            // (machines.machine_group_id restricts that delete), its
            // changeover costs are dead weight.
            $table->foreignId('machine_group_id')
                ->constrained('machine_groups')
                ->cascadeOnDelete();

            // Restrict, not cascade: an item still referenced by a changeover
            // is an item in use, and silently dropping measured costs because
            // someone tidied the item catalogue is worse than an error.
            $table->foreignId('from_item_id')
                ->constrained('items')
                ->restrictOnDelete();

            $table->foreignId('to_item_id')
                ->constrained('items')
                ->restrictOnDelete();

            $table->unsignedInteger('duration_seconds');

            $table->timestampsTz();

            // Also serves the scheduler's other read — "every cost from this
            // item, in this group" — as a leading-column prefix of the same
            // index. No second index needed.
            $table->primary(['machine_group_id', 'from_item_id', 'to_item_id']);
        });

        // Zero is legal: two items sharing tooling genuinely switch for free,
        // and that is a measurement, not a missing row. Negative is not, and
        // unsignedInteger() does not prevent it on Postgres.
        DB::statement('
            ALTER TABLE changeovers
            ADD CONSTRAINT changeovers_duration_non_negative
            CHECK (duration_seconds >= 0)
        ');

        // docs/domain.md defines a changeover as switching to *another* item,
        // so a row from an item to itself is not a cheap changeover, it is a
        // category error. The scheduler's rule stays "same item, no
        // changeover" rather than "look it up and hope it says zero".
        //
        // If re-setup between consecutive batches of the same item ever needs
        // modelling — mould cleaning, for instance — that is a different
        // quantity and belongs in its own column, not disguised as a
        // changeover to itself.
        DB::statement('
            ALTER TABLE changeovers
            ADD CONSTRAINT changeovers_items_differ
            CHECK (from_item_id <> to_item_id)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('changeovers');
    }
};
