<?php

use App\Support\IntegrationMetas;
use App\Support\IntegrationTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The bank integrations: a table per bank for its connections (int_*), the list of all
 * connections they keep up to date, and the banks' accounts, lines and matching rules, each with
 * its grid and form metas. Tables left from before are kept with their rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        IntegrationTables::createList();
        IntegrationTables::create('khan_bank', function (Blueprint $table) {
            $table->string('environment')->default('production');
            $table->string('username');
            $table->text('password');
        });
        IntegrationTables::create('golomt_bank', function (Blueprint $table) {
            $table->string('environment')->default('production');
            $table->string('username');
            $table->text('password');
            $table->string('register_no');
            $table->text('session_key');
            $table->text('iv_key');
        });
        IntegrationTables::create('tdb_bank', function (Blueprint $table) {
            $table->string('environment')->default('production');
            $table->string('client_id');
            $table->text('client_secret');
        });

        if (! Schema::hasTable('bank_accounts')) {
            Schema::create('bank_accounts', function (Blueprint $table) {
                $table->id();
                // Empty for an account read from statement files.
                $table->unsignedBigInteger('integration_id')->nullable()->index();
                $table->string('bank_name')->nullable();
                $table->string('account_number', 64);
                $table->string('iban', 64)->nullable();
                $table->string('currency', 3)->nullable();
                $table->string('name')->nullable();
                $table->boolean('is_active')->default(true);
                $table->date('read_until')->nullable();
                $table->timestamp('last_read_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('last_error_at')->nullable();
                $table->json('import_map')->nullable();
                $table->timestamps();
                $table->unique(['integration_id', 'account_number']);
            });
        }
        if (! Schema::hasTable('bank_transactions')) {
            Schema::create('bank_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bank_account_id')->index();
                $table->string('bank_ref', 64);
                $table->timestamp('posted_at')->nullable()->index();
                $table->string('direction', 3);
                $table->decimal('amount', 18, 2);
                $table->string('currency', 3)->nullable();
                $table->decimal('balance', 18, 2)->nullable();
                $table->text('description')->nullable();
                $table->string('counterparty_name')->nullable();
                $table->string('counterparty_account', 64)->nullable();
                $table->json('raw')->nullable();
                $table->unsignedBigInteger('matched_rule_id')->nullable();
                $table->unsignedBigInteger('matched_meta_id')->nullable();
                $table->unsignedBigInteger('matched_record_id')->nullable();
                $table->text('matched_previous')->nullable();
                $table->timestamp('matched_at')->nullable();
                $table->unsignedBigInteger('matched_by')->nullable();
                $table->timestamps();
                $table->unique(['bank_account_id', 'bank_ref']);
                $table->index(['matched_meta_id', 'matched_record_id']);
            });
        }
        if (! Schema::hasTable('bank_match_rules')) {
            Schema::create('bank_match_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('meta_id');
                $table->string('reference_field', 64);
                $table->string('amount_field', 64);
                $table->string('set_field', 64);
                $table->string('set_value');
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // Removing a connection keeps its accounts and their lines; removing an account takes its lines along.
        DB::table('bank_accounts')->whereNotNull('integration_id')->whereNotIn('integration_id', DB::table('integrations')->select('id'))->update(['integration_id' => null]);
        if (Schema::getForeignKeys('bank_accounts') === []) {
            Schema::table('bank_accounts', fn (Blueprint $table) => $table->foreign('integration_id')->references('id')->on('integrations')->nullOnDelete());
        }
        if (Schema::getForeignKeys('bank_transactions') === []) {
            Schema::table('bank_transactions', fn (Blueprint $table) => $table->foreign('bank_account_id')->references('id')->on('bank_accounts')->cascadeOnDelete());
        }

        IntegrationMetas::install();
    }
};
