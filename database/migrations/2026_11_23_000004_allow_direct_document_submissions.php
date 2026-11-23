<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_submissions', function (Blueprint $table) {
            $table->dropForeign(['submission_request_id']);
        });

        Schema::table('document_submissions', function (Blueprint $table) {
            $table->foreignId('submission_request_id')->nullable()->change();
            $table->string('document_code')->nullable()->after('teacher_id');
            $table->string('document_name')->nullable()->after('document_code');
        });

        Schema::table('document_submissions', function (Blueprint $table) {
            $table->foreign('submission_request_id')
                ->references('id')
                ->on('submission_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('document_submissions', function (Blueprint $table) {
            $table->dropForeign(['submission_request_id']);
            $table->dropColumn(['document_code', 'document_name']);
        });

        Schema::table('document_submissions', function (Blueprint $table) {
            $table->foreignId('submission_request_id')->nullable(false)->change();
            $table->foreign('submission_request_id')
                ->references('id')
                ->on('submission_requests')
                ->cascadeOnDelete();
        });
    }
};