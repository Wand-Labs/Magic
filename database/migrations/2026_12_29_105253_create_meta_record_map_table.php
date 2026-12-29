<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which records a connector field connects: a source record to target records of another meta (App\Support\Connections). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_record_map', function (Blueprint $table) {
            $table->id();
            $table->foreignId('src_meta_id')->constrained('metas')->cascadeOnDelete();
            $table->unsignedBigInteger('src_record_id');
            $table->foreignId('trg_meta_id')->constrained('metas')->cascadeOnDelete();
            $table->unsignedBigInteger('trg_record_id');
            // The connector field, as content_map keeps a file's: no foreign key.
            $table->unsignedBigInteger('src_param_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['src_param_id', 'src_record_id', 'trg_record_id']);
            $table->index(['src_meta_id', 'src_record_id']);
            $table->index(['trg_meta_id', 'trg_record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_record_map');
    }
};
