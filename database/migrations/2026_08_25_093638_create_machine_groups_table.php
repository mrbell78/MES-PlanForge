<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A machine group is a family of interchangeable machines — saws,
     * furnaces, coating lines.
     *
     * Operations target a group rather than a machine, and the scheduler
     * chooses which member runs the work. That indirection is what R10 is
     * about: prefer the least loaded candidate, unless a busier one avoids a
     * materially larger changeover. With no group, there is no choice to make
     * and R10 has nothing to decide.
     *
     * Same shape as items deliberately: a surrogate id, a unique human code.
     */
    public function up(): void
    {
        Schema::create('machine_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_groups');
    }
};
