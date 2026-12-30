<?php

namespace App\Support;

use App\Support\Integrations\Integrations;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the integrations' tables, for migrations. Each service has its own table (int_khan_bank)
 * with a column per setting, so ordinary form and grid metas edit its connections. A trigger keeps
 * the integrations table, the list of them all, in step: a connection has the same id in both, so
 * bank accounts, payments and messages can point at any service's connection by one id.
 */
class IntegrationTables
{
    public const PREFIX = 'int_';

    /** The list of every service's connections, and the trigger function that fills it. */
    public static function createList(): void
    {
        if (! Schema::hasTable('integrations')) {
            Schema::create('integrations', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 32)->index();
                $table->string('service')->nullable();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_used_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('last_error_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('integrations', 'service')) {
            Schema::table('integrations', fn (Blueprint $table) => $table->string('service')->nullable());
        }
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION integration_sync() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.id IS NULL THEN
                        INSERT INTO integrations (provider, service, name, is_active, created_at, updated_at)
                        VALUES (TG_ARGV[0], TG_ARGV[1], NEW.name, NEW.is_active, NEW.created_at, NEW.updated_at) RETURNING id INTO NEW.id;
                    ELSIF NOT EXISTS (SELECT 1 FROM integrations WHERE id = NEW.id AND provider = TG_ARGV[0]) THEN
                        RAISE EXCEPTION 'Connection % is not in the list of integrations', NEW.id;
                    END IF;
                    RETURN NEW;
                ELSIF TG_OP = 'UPDATE' THEN
                    UPDATE integrations SET name = NEW.name, is_active = NEW.is_active, last_used_at = NEW.last_used_at,
                        last_error = NEW.last_error, last_error_at = NEW.last_error_at, updated_at = NEW.updated_at WHERE id = NEW.id;
                    RETURN NEW;
                END IF;
                DELETE FROM integrations WHERE id = OLD.id;
                RETURN OLD;
            END;
            $$
            SQL);
    }

    /** A service's table: its own columns after the name and switch, then how the last call went. */
    public static function create(string $provider, Closure $columns): void
    {
        $name = self::PREFIX.$provider;
        if (Schema::hasTable($name)) {
            return;
        }
        Schema::create($name, function (Blueprint $table) use ($columns) {
            // Given by the trigger, from the integrations table's counter.
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $columns($table);
            $table->timestamp('last_used_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
        });
        $label = DB::getPdo()->quote(Integrations::provider($provider)?->label() ?? $provider);
        DB::table('integrations')->where('provider', $provider)->update(['service' => Integrations::provider($provider)?->label()]);
        DB::unprepared("CREATE TRIGGER {$name}_add BEFORE INSERT ON {$name} FOR EACH ROW EXECUTE FUNCTION integration_sync('{$provider}', {$label})");
        DB::unprepared("CREATE TRIGGER {$name}_sync AFTER UPDATE OR DELETE ON {$name} FOR EACH ROW EXECUTE FUNCTION integration_sync('{$provider}')");
        self::moveOld($provider, $name);
    }

    /**
     * Connections kept the old way (settings and secrets in the integrations row) move into the
     * service's table. One whose secrets can't be read any more stays where it is.
     */
    private static function moveOld(string $provider, string $table): void
    {
        if (! Schema::hasColumn('integrations', 'secrets')) {
            return;
        }
        $columns = Schema::getColumnListing($table);
        $fields = collect(Integrations::provider($provider)?->fields() ?? [])->keyBy('key');
        foreach (DB::table('integrations')->where('provider', $provider)->orderBy('id')->get() as $old) {
            try {
                $secrets = $old->secrets ? (json_decode(Crypt::decryptString($old->secrets), true) ?: []) : [];
            } catch (DecryptException) {
                continue;
            }
            $values = array_filter([...(json_decode((string) $old->settings, true) ?: [])], fn ($v) => $v !== null && $v !== '');
            foreach ($secrets as $key => $value) {
                $values[$key] = SecretFields::encrypt($value);
            }
            $values = array_intersect_key($values, array_flip($columns));
            // One saved half done has no place in the table: its required columns are missing.
            if ($fields->contains(fn (array $f) => ($f['required'] ?? false) && ! isset($values[$f['key']]))) {
                continue;
            }
            DB::table($table)->insert([
                ...$values, 'id' => $old->id, 'name' => $old->name, 'is_active' => $old->is_active, 'last_used_at' => $old->last_used_at,
                'last_error' => $old->last_error, 'last_error_at' => $old->last_error_at, 'created_at' => $old->created_at, 'updated_at' => $old->updated_at,
            ]);
            DB::table('integrations')->where('id', $old->id)->update(['settings' => null, 'secrets' => null]);
        }
    }
}
