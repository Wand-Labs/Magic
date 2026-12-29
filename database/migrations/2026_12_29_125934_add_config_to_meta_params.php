<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The setting (config.code) a form's field keeps its value in, on a form with no table (UserSettings). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meta_params', function (Blueprint $table) {
            $table->string('config', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('meta_params', function (Blueprint $table) {
            $table->dropColumn('config');
        });
    }
};
