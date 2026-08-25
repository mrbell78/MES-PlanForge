<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One staffed stretch of one weekday, within a pattern.
     *
     * Several rows may share a pattern and a weekday: that is how two- and
     * three-shift operation is expressed. "Monday 06:00 for 8h" and "Monday
     * 14:00 for 8h" are two rows, not one row with a flag.
     *
     * Duration, not an end time
     * ------------------------
     * A night shift runs 22:00 to 06:00, so an end time would be numerically
     * smaller than its start and CHECK (ends_at > starts_at) would be
     * impossible — leaving the database unable to distinguish a legitimate
     * night shift from a typo like 14:00-06:00. Storing how long the shift
     * lasts makes the wrap unrepresentable rather than merely discouraged,
     * and matches how a shift is described on the floor.
     *
     * Durations are minutes here, consistent with docs/domain.md: seconds for
     * work content, minutes for spans of calendar.
     *
     * `starts_at` is wall-clock time with no zone. The zone comes from
     * config('planforge.factory_timezone') at resolution time — see
     * docs/adr/0002-factory-timezone.md. Storing an offset here would freeze
     * one side of a daylight-saving transition into the data.
     *
     * Not enforced here
     * -----------------
     * Two shifts on the same pattern and weekday must not overlap, and that is
     * NOT a database constraint. Because a shift may run past midnight, its
     * span is not a range within a single day, so a gist exclusion constraint
     * over (pattern, weekday, span) cannot express it — the overflow belongs
     * to the following weekday. This is the price of choosing duration over an
     * end time, and it is a real one: overlap becomes a Phase 2 validation and
     * a test, not an invariant. The uniqueness below catches exact duplicates
     * only.
     */
    public function up(): void
    {
        Schema::create('shift_pattern_days', function (Blueprint $table) {
            $table->id();

            $table->foreignId('shift_pattern_id')
                ->constrained('shift_patterns')
                ->cascadeOnDelete();

            // ISO-8601 weekday: 1 = Monday … 7 = Sunday. Matches both
            // Postgres EXTRACT(ISODOW) and PHP's date('N'), so no translation
            // layer is needed on either side.
            $table->unsignedSmallInteger('weekday');

            $table->time('starts_at');
            $table->unsignedInteger('duration_minutes');

            $table->timestampsTz();

            $table->unique(['shift_pattern_id', 'weekday', 'starts_at']);
        });

        DB::statement('
            ALTER TABLE shift_pattern_days
            ADD CONSTRAINT shift_pattern_days_weekday_iso
            CHECK (weekday BETWEEN 1 AND 7)
        ');

        // A zero-length shift staffs nothing and would resolve to an empty
        // window; 1440 minutes is a full day, which a continuous pattern
        // legitimately needs. Longer than that is a data-entry error.
        DB::statement('
            ALTER TABLE shift_pattern_days
            ADD CONSTRAINT shift_pattern_days_duration_sane
            CHECK (duration_minutes > 0 AND duration_minutes <= 1440)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_pattern_days');
    }
};
