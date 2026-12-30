<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pivot versions: layouts of a grid's pivot table people named and kept, for themselves or for everyone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_pivots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meta_id')->constrained('metas')->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('layout');
            $table->boolean('is_shared')->default(false);
            // The one a person who hasn't picked a layout yet starts with: at most one per meta.
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_pivots');
    }
};
