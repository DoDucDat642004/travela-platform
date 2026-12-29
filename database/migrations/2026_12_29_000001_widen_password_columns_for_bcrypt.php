<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_users') && Schema::hasColumn('tbl_users', 'password')) {
            Schema::table('tbl_users', function (Blueprint $table) {
                $table->string('password', 255)->change();
            });
        }
        if (Schema::hasTable('tbl_admin') && Schema::hasColumn('tbl_admin', 'password')) {
            Schema::table('tbl_admin', function (Blueprint $table) {
                $table->string('password', 255)->change();
            });
        }
    }

    public function down(): void
    {
        // Do not narrow bcrypt password hashes back to 50 characters.
    }
};
