<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The model type: one meta that makes its table and is the grid, form, get and Excel import over it. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('meta_types')->updateOrInsert(['code' => 'model'], [
            'name' => 'Model',
            'is_active' => true,
            'description' => 'Data kept in one meta: its params make the table, and are the columns of its grid, the fields of its form and the headings of its Excel import.',
        ]);
    }

    public function down(): void
    {
        DB::table('meta_types')->where('code', 'model')->delete();
    }
};
