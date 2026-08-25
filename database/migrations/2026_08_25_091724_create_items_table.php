<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Items are the things the factory makes.
     *
     * A catalogue, nothing more. Two tables name items: order_lines (what a
     * customer asked for) and changeovers (both ends of a switching cost).
     *
     * `code` is unique and is what a human recognises, but it is not the
     * primary key: changeovers holds two item references in its own key, and
     * a pair of bigints indexes far more cheaply than a pair of varchars.
     * Item codes are also renamed in real factories, and a rename must not
     * cascade through historical placements.
     */
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
