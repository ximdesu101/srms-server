<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('sex')->nullable()->after('suffix');
            $table->string('religion')->nullable()->after('sex');
            $table->string('ethnic_group')->nullable()->after('religion');

            $table->string('tin')->nullable()->after('teacher_id');
            $table->string('fund_source')->nullable()->after('position');
            $table->string('nature_of_appointment')->nullable()->after('fund_source');
            $table->string('hiring_arrangement')->nullable()->after('nature_of_appointment');
            $table->string('item_status')->nullable()->after('hiring_arrangement');

            $table->string('degree_finished')->nullable()->after('item_status');
            $table->string('minor')->nullable()->after('degree_finished');
            $table->string('post_graduate')->nullable()->after('minor');
            $table->string('prc_specialization')->nullable()->after('post_graduate');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn([
                'sex',
                'religion',
                'ethnic_group',
                'tin',
                'fund_source',
                'nature_of_appointment',
                'hiring_arrangement',
                'item_status',
                'degree_finished',
                'minor',
                'post_graduate',
                'prc_specialization',
            ]);
        });
    }
};