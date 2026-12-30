<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Views of a grid people named and kept, for themselves or for their company; pivot versions are
 * shared within a company too; and a model may show every company the same records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meta_id')->constrained('metas')->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('config');
            $table->boolean('is_shared')->default(false);
            $table->unsignedBigInteger('company_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('meta_pivots', fn (Blueprint $table) => $table->unsignedBigInteger('company_id')->nullable());
        Schema::table('meta_structures', fn (Blueprint $table) => $table->boolean('is_shared')->default(false));
    }

    public function down(): void
    {
        Schema::table('meta_structures', fn (Blueprint $table) => $table->dropColumn('is_shared'));
        Schema::table('meta_pivots', fn (Blueprint $table) => $table->dropColumn('company_id'));
        Schema::dropIfExists('meta_saved_views');
    }
};
