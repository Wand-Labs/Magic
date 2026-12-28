<?php

use App\Support\CodeBlocks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Queries and scripts get their own tables, linked to metas by map tables, so metas can share them. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['queries', 'scripts'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->text('body');
                $table->timestamps();
            });
        }
        Schema::create('meta_query_map', function (Blueprint $table) {
            $table->foreignId('meta_id')->primary()->constrained('metas')->cascadeOnDelete();
            $table->foreignId('query_id')->constrained('queries')->cascadeOnDelete();
        });
        Schema::create('meta_script_map', function (Blueprint $table) {
            $table->foreignId('meta_id')->constrained('metas')->cascadeOnDelete();
            $table->string('event', 20);
            $table->foreignId('script_id')->constrained('scripts')->cascadeOnDelete();
            $table->primary(['meta_id', 'event']);
        });

        $columns = array_keys(CodeBlocks::FIELDS);
        foreach (DB::table('metas')->orderBy('id')->get(['id', ...$columns]) as $row) {
            CodeBlocks::write($row->id, array_intersect_key((array) $row, CodeBlocks::FIELDS));
        }
        Schema::table('metas', fn (Blueprint $table) => $table->dropColumn($columns));
    }
};
