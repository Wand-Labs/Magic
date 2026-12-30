<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A status can lock its records; a process flow step can wait for a move to a status, and stop everything with a message. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wfm_status', function (Blueprint $table) {
            $table->boolean('is_locked')->default(false);
        });
        Schema::table('meta_process_workflow', function (Blueprint $table) {
            // Gone with its status: left without one, it would run on every new record.
            $table->foreignId('on_status_id')->nullable()->constrained('wfm_status')->cascadeOnDelete();
            $table->string('stop_message', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('meta_process_workflow', function (Blueprint $table) {
            $table->dropConstrainedForeignId('on_status_id');
            $table->dropColumn('stop_message');
        });
        Schema::table('wfm_status', function (Blueprint $table) {
            $table->dropColumn('is_locked');
        });
    }
};
