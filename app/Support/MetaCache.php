<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps what the requests that run metas (saves, records, screens) read from the tables metas are
 * made of, so the next request like it asks the cache once instead of the database dozens of times.
 *
 * It works under the queries (MetaCachedConnection), so nothing that reads metas has to know: a
 * request's reads are kept together, by route and meta. Any write to one of TABLES, from any code,
 * starts a new version, and what was kept under the old one is not used again. What people may do
 * (roles, permissions) and records are never kept.
 *
 * shortcut: a change made straight in the database, past the app, shows after MINUTES; run
 * php artisan cache:clear to see it at once.
 */
class MetaCache
{
    public const TABLES = [
        'metas', 'meta_types', 'meta_params', 'meta_actions', 'meta_apps', 'meta_calendars', 'meta_datagrids', 'meta_forms',
        'meta_meta_map', 'meta_notification_map', 'meta_param_map', 'meta_process_behaviour', 'meta_process_transition',
        'meta_process_workflow', 'meta_query_map', 'meta_script_map', 'meta_structures', 'meta_styles', 'queries', 'scripts',
        'wfm_status', 'wfm_transition', 'widgets', 'config',
    ];

    public const MINUTES = 10;

    /** More reads than this in one request are not one screen's: keeping them would cost more than it saves. */
    private const MAX_READS = 600;

    private const VERSION_KEY = 'meta_cache:version';

    private static ?string $key = null;

    private static ?string $version = null;

    /** @var array<string, list<array<string, mixed>>>|null rows by query, once the first read asks; null before */
    private static ?array $reads = null;

    private static bool $added = false;

    /** When what is kept is read afresh, however often it is added to (a timestamp). */
    private static int $until = 0;

    /** Writes to TABLES so far, and how many of them a new version has been started for. */
    private static int $writes = 0;

    private static int $announced = 0;

    /** From here this request's reads of metas are kept, when its route runs metas and doesn't design them. */
    public static function begin(Request $request): void
    {
        self::stop();
        $route = $request->route();
        if (! $route || ! preg_match('#^api/(c/\{customer_code\}/)?(metas/\{meta\}|workflows/\{meta\}|run/meta)#', $route->uri()) || in_array('meta.version', $route->gatherMiddleware(), true)) {
            return;
        }
        self::$key = 'meta_cache:'.md5(implode(' ', [$request->method(), $route->uri(), $request->route()->originalParameter('meta', '')]));
    }

    /** Keeps what was read for the next request. */
    public static function end(): void
    {
        if (self::$key !== null && self::$added && self::usable() && count(self::$reads) <= self::MAX_READS) {
            [$key, $kept] = [self::$key, ['version' => self::$version, 'until' => self::$until, 'reads' => gzcompress(serialize(self::$reads))]];
            // One of a batch's calls runs inside the batch's transaction: kept when that is committed.
            DB::afterCommit(fn () => rescue(fn () => Cache::put($key, $kept, now()->setTimestamp($kept['until']))));
        }
        self::stop();
    }

    private static function stop(): void
    {
        self::$key = self::$version = self::$reads = null;
        self::$added = false;
    }

    /** Not while this process has changed metas and not committed yet: nobody else may see those. */
    private static function usable(): bool
    {
        return self::$writes === self::$announced;
    }

    /**
     * @param  callable(): array<int, object>  $read
     * @return array<int, object>
     */
    public static function rows(string $sql, array $bindings, callable $read): array
    {
        if (self::$key === null || ! self::usable() || ! self::keeps($sql)) {
            return $read();
        }
        if (self::$reads === null) {
            self::$reads = [];
            self::$until = now()->addMinutes(self::MINUTES)->getTimestamp();
            $kept = rescue(fn () => Cache::many([self::VERSION_KEY, self::$key]), []);
            self::$version = $kept[self::VERSION_KEY] ?? '';
            if (($kept[self::$key]['version'] ?? null) === self::$version) {
                try {
                    $reads = unserialize(gzuncompress($kept[self::$key]['reads']), ['allowed_classes' => false]);
                    [self::$until, self::$reads] = [$kept[self::$key]['until'], $reads];
                } catch (Throwable) {
                    // Kept by another release, or damaged: read afresh.
                }
            }
        }
        $query = md5($sql.serialize($bindings));
        if (! isset(self::$reads[$query])) {
            self::$reads[$query] = array_map(fn (object $row) => (array) $row, $read());
            self::$added = true;
        }

        return array_map(fn (array $row) => (object) $row, self::$reads[$query]);
    }

    /** Only the query builder's reads (it quotes names) of TABLES and nothing else, that lock nothing. */
    private static function keeps(string $sql): bool
    {
        if (! str_starts_with($sql, 'select ') || preg_match('/ for (update|share|no key)|\b(now|random|nextval|clock_timestamp)\(|\bcurrent_|\b(from|join)\s+[^\s(]+(\s+(as\s+)?\S+)?\s*,/i', $sql)) {
            return false;
        }
        preg_match_all('/\b(?:from|join)\s+(\S+)/i', $sql, $m);
        $tables = array_filter($m[1], fn (string $name) => $name[0] !== '(');

        return $tables !== [] && array_diff($tables, array_map(fn (string $table) => "\"{$table}\"", self::TABLES)) === [];
    }

    /**
     * Some SQL other than a plain read has run. What is kept is out of date once it is committed when it
     * writes one of TABLES: the query builder's own writes name the table first, any other SQL counts
     * as soon as it mentions one.
     */
    public static function ran(string $sql): void
    {
        $written = preg_match('/^(?:insert into|update|delete from) "(\w+)"(?!\.)[^;]*$/', $sql, $m) ? $m[1] : $sql;
        if (! preg_match('/\b('.implode('|', self::TABLES).')\b/i', $written)) {
            return;
        }
        self::$writes++;
        DB::afterCommit(function () {
            // The first of a transaction's writes answers for all of them.
            if (self::$announced === self::$writes) {
                return;
            }
            self::$announced = self::$writes;
            self::stop();
            try {
                Cache::forever(self::VERSION_KEY, Str::random(20));
            } catch (Throwable) {
                // While the database is being built there is no cache table yet, and nothing kept.
            }
        });
    }
}
