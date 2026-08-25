<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        
         DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
    }

     /**
     * Deliberately empty.
     *
     * DROP EXTENSION would fail as soon as any exclusion constraint depends
     * on it, and rolling back a database capability is not a meaningful
     * operation the way rolling back a table is. Nothing to reverse.
     */
    public function down(): void
    {
        //
    }
};
