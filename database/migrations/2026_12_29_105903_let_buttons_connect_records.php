<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A connector button connects records where no connector field exists: its connections have no field. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meta_record_map', function (Blueprint $table) {
            $table->unsignedBigInteger('src_param_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('meta_record_map')->whereNull('src_param_id')->delete();
        Schema::table('meta_record_map', function (Blueprint $table) {
            $table->unsignedBigInteger('src_param_id')->nullable(false)->change();
        });
    }
};
