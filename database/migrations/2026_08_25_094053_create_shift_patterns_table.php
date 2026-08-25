<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A shift pattern is a named weekly template — "two-shift standard",
     * "day shift only", "continuous".
     *
     * A header, like items and machine_groups: the substance lives in
     * shift_pattern_days, which carries the actual weekday and clock times.
     * Machines reference a pattern rather than owning their own hours, so
     * changing a factory's working week is one edit rather than fifty.
     *
     * Together with shift_pattern_days, shift_breaks and calendar_exceptions,
     * this is the raw input to R5 — operations run only inside working
     * windows. Phase 2 resolves these four tables into concrete bookable
     * intervals; nothing here is bookable on its own.
     */
    public function up(): void
    {
        Schema::create('shift_patterns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_patterns');
    }
};
