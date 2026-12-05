<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add a plain index on `status` for the teachers and staffs tables.
 *
 * Both tables are queried by status repeatedly (metrics counts, active-teacher
 * lookups, etc.) but had no index on that column, forcing full table scans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->index('status', 'teachers_status_index');
        });

        Schema::table('staffs', function (Blueprint $table) {
            $table->index('status', 'staffs_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropIndex('teachers_status_index');
        });

        Schema::table('staffs', function (Blueprint $table) {
            $table->dropIndex('staffs_status_index');
        });
    }
};
