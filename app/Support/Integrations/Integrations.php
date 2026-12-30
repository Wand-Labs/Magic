<?php

namespace App\Support\Integrations;

use App\Models\Integration;
use App\Support\IntegrationTables;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The outside services a company can connect to, one Provider each. Its connections are rows of
 * the service's own table (IntegrationTables), made and changed through its form meta
 * (IntegrationMetas). Written by the team only: there is no way to add a provider from the app.
 */
class Integrations
{
    /** @var list<class-string<Provider>> */
    public const PROVIDERS = [
        KhanBank::class,
        GolomtBank::class,
        TdbBank::class,
    ];

    /** @return array<string, Provider> by key */
    public static function providers(): array
    {
        static $providers = null;

        return $providers ??= collect(self::PROVIDERS)->map(fn (string $class) => new $class)->keyBy(fn (Provider $p) => $p->key())->all();
    }

    public static function provider(?string $key): ?Provider
    {
        return $key === null ? null : (self::providers()[$key] ?? null);
    }

    /** The provider whose connections a table holds (int_khan_bank), or null for any other table. */
    public static function ofTable(string $table): ?Provider
    {
        return str_starts_with($table, IntegrationTables::PREFIX) ? self::provider(substr($table, strlen(IntegrationTables::PREFIX))) : null;
    }

    /** @return Collection<int, Integration> every integration of this kind switched on, by id */
    public static function allActive(string $kind): Collection
    {
        $keys = collect(self::providers())->filter(fn (Provider $p) => $p->kind() === $kind)->keys()->all();
        if ($keys === [] || ! Schema::hasTable('integrations')) {
            return new Collection;
        }

        return Integration::whereIn('provider', $keys)->where('is_active', true)->orderBy('id')->get();
    }
}
