<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An unstaffed gap inside a staffed stretch — lunch, handover, cleaning.
     *
     * Belongs to a shift_pattern_day, not to the pattern
     * ------------------------------------------------
     * A two-shift factory does not take lunch at the same time on both
     * shifts, and the late shift often has a shorter one. Hanging breaks off
     * the pattern would force one rule across every shift and every weekday,
     * which is precisely the case this table exists to express. The cost is
     * verbosity: a ten-row pattern needs ten lunch rows. That is the right
     * trade — a table that cannot say the true thing is worse than one that
     * repeats itself.
     *
     * starts_at is wall-clock, and duration_minutes rather than an end time,
     * for the same reason as shift_pattern_days: a break inside a night shift
     * can legitimately start at 01:30, and nothing here should have to know
     * whether that is "before" or "after" its shift's 22:00 start.
     *
     * Not enforced here
     * -----------------
     * Two things this table cannot check, both for the same underlying
     * reason — a shift may spill past midnight, so its span is not a range
     * contained within one weekday:
     *
     *   - that a break falls inside the shift it belongs to
     *   - that two breaks on one shift do not overlap each other
     *
     * Both become Phase 2 validations and tests, alongside the shift-overlap
     * check already owed by shift_pattern_days. A break declared outside its
     * shift is not dangerous — Phase 2 subtracts breaks from windows, so an
     * out-of-range break simply subtracts nothing — but it is silent, which
     * is worse for a planner than an error.
     */
    public function up(): void
    {
        Schema::create('shift_breaks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('shift_pattern_day_id')
                ->constrained('shift_pattern_days')
                ->cascadeOnDelete();

            $table->time('starts_at');
            $table->unsignedInteger('duration_minutes');
            $table->string('reason', 80)->nullable();

            $table->timestampsTz();

            $table->unique(['shift_pattern_day_id', 'starts_at']);
        });

        // A zero-length break subtracts nothing and is data entry noise. The
        // upper bound is a full day rather than the parent shift's length,
        // which cannot be referenced from a CHECK on this table.
        DB::statement('
            ALTER TABLE shift_breaks
            ADD CONSTRAINT shift_breaks_duration_sane
            CHECK (duration_minutes > 0 AND duration_minutes <= 1440)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_breaks');
    }
};
