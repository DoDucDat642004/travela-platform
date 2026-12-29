<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            && Schema::hasColumn('tbl_checkout', 'paymentDate')) {
            DB::statement('ALTER TABLE tbl_checkout MODIFY paymentDate TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
    }

    public function down(): void
    {
        // Never restore automatic changes to historical receipt dates.
    }
};
