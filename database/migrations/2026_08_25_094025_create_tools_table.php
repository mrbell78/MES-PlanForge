<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A tool is a mould, die or fixture that must be mounted in a machine for
     * certain operations.
     *
     * The defining property of a tool is that it exists exactly once. That is
     * not a column here, and cannot be: it is a statement about time, not
     * about the tool. R2 — a tool is used by at most one operation at any
     * instant, across all machines — is therefore enforced by the exclusion
     * constraint on placements, not by anything in this table.
     *
     * What this table gives R2 is the identity to key that constraint on.
     *
     * Deliberately no machine_group_id: "this die only fits furnaces" is not
     * in docs/domain.md and the scheduler does not need it to satisfy R2.
     * Phase 3 can add it if placement turns out to require it.
     */
    public function up(): void
    {
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tools');
    }
};
