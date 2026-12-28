<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** A meta's SQL query and scripts. They live in "queries" and "scripts"; several metas may link to one. */
class CodeBlocks
{
    /** Meta field => the script's event; null for the query. */
    public const FIELDS = [
        'query_string' => null,
        'load_expression_string' => 'load',
        'event_expression_string' => 'change',
        'before_save_expression_string' => 'before_save',
        'after_save_expression_string' => 'after_save',
        'var_fnc_expression_string' => 'functions',
    ];

    /** @return array<string, ?string> every field of the meta */
    public static function values(int $metaId): array
    {
        $scripts = DB::table('meta_script_map')->join('scripts', 'scripts.id', '=', 'script_id')
            ->where('meta_id', $metaId)->pluck('body', 'event');
        $values = [];
        foreach (self::FIELDS as $field => $event) {
            $values[$field] = $event === null
                ? DB::table('meta_query_map')->join('queries', 'queries.id', '=', 'query_id')->where('meta_id', $metaId)->value('body')
                : $scripts->get($event);
        }

        return $values;
    }

    /** Takes the fields out of a metas row (e.g. from a version or an imported file). */
    public static function pull(array &$row): array
    {
        $values = array_intersect_key($row, self::FIELDS);
        $row = array_diff_key($row, self::FIELDS);

        return $values;
    }

    /** Saves the given fields. Changing a shared query or script changes it for every meta linked to it. */
    public static function write(int $metaId, array $values): bool
    {
        $changed = false;
        foreach ($values as $field => $body) {
            $event = self::FIELDS[$field];
            [$table, $map, $column] = $event === null ? ['queries', 'meta_query_map', 'query_id'] : ['scripts', 'meta_script_map', 'script_id'];
            $key = ['meta_id' => $metaId] + ($event === null ? [] : ['event' => $event]);
            $id = DB::table($map)->where($key)->value($column);
            $old = $id ? DB::table($table)->where('id', $id)->value('body') : null;
            $body = $body === '' ? null : $body;
            if ($body === $old) {
                continue;
            }
            $changed = true;

            if ($body === null) {
                DB::table($map)->where($key)->delete();
                // Nothing else links to it: it goes too.
                if (! DB::table($map)->where($column, $id)->exists()) {
                    DB::table($table)->where('id', $id)->delete();
                }
            } elseif ($id) {
                DB::table($table)->where('id', $id)->update(['body' => $body, 'updated_at' => now()]);
            } else {
                $code = self::freeCode($table, (string) DB::table('metas')->where('id', $metaId)->value('code'), $event);
                $new = DB::table($table)->insertGetId(['code' => $code, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
                DB::table($map)->insert($key + [$column => $new]);
            }
        }

        return $changed;
    }

    /** A code that is safe as a file name and not taken yet. */
    private static function freeCode(string $table, string $meta, ?string $event): string
    {
        $base = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $meta).($event === null ? '' : ".{$event}");
        $code = $base;
        for ($n = 2; DB::table($table)->where('code', $code)->exists(); $n++) {
            $code = "{$base}_{$n}";
        }

        return $code;
    }
}
