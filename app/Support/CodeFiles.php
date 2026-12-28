<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Queries and scripts as files for Git: queries/<code>.sql, scripts/<code>.js, and maps.json
 * saying which meta uses which (by meta code, then "query" or the script's event).
 */
class CodeFiles
{
    private const KINDS = ['queries' => 'sql', 'scripts' => 'js'];

    public static function export(string $path, ?array $metaIds = null): int
    {
        // With $metaIds, only what those metas link to.
        $used = fn (string $map, string $column) => DB::table($map)->whereIn('meta_id', $metaIds)->pluck($column);
        $count = 0;
        foreach (self::KINDS as $table => $extension) {
            File::ensureDirectoryExists("{$path}/{$table}");
            File::delete(File::glob("{$path}/{$table}/*.{$extension}"));
            $rows = DB::table($table)->orderBy('code')->when($metaIds !== null, fn ($q) => $q->whereIn('id', $table === 'queries'
                ? $used('meta_query_map', 'query_id') : $used('meta_script_map', 'script_id')));
            foreach ($rows->get() as $row) {
                File::put("{$path}/{$table}/{$row->code}.{$extension}", $row->body);
                $count++;
            }
        }

        $maps = [];
        foreach (DB::table('meta_query_map')->join('metas', 'metas.id', '=', 'meta_id')->join('queries', 'queries.id', '=', 'query_id')
            ->when($metaIds !== null, fn ($q) => $q->whereIn('metas.id', $metaIds))->get(['metas.code as meta', 'queries.code']) as $row) {
            $maps[$row->meta]['query'] = $row->code;
        }
        foreach (DB::table('meta_script_map')->join('metas', 'metas.id', '=', 'meta_id')->join('scripts', 'scripts.id', '=', 'script_id')
            ->when($metaIds !== null, fn ($q) => $q->whereIn('metas.id', $metaIds))->get(['metas.code as meta', 'event', 'scripts.code']) as $row) {
            $maps[$row->meta][$row->event] = $row->code;
        }
        ksort($maps);
        array_walk($maps, fn (array &$links) => ksort($links));
        File::put("{$path}/maps.json", json_encode((object) $maps, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        return $count;
    }

    /**
     * Adds and updates from the files. A meta listed in maps.json ends up with exactly those
     * links; metas not listed, and queries with no file, are left alone.
     *
     * @return list<string> what changed (or would change)
     */
    public static function import(string $path, bool $dryRun = false): array
    {
        if (! File::exists("{$path}/maps.json")) {
            throw new RuntimeException("No maps.json in {$path}.");
        }
        $maps = json_decode(File::get("{$path}/maps.json"), true, flags: JSON_THROW_ON_ERROR);

        DB::beginTransaction();
        try {
            $done = [];
            foreach (self::KINDS as $table => $extension) {
                foreach (File::glob("{$path}/{$table}/*.{$extension}") as $file) {
                    $code = basename($file, ".{$extension}");
                    $body = File::get($file);
                    $old = DB::table($table)->where('code', $code)->first();
                    if ($old?->body === $body) {
                        continue;
                    }
                    $done[] = ($old ? 'update' : 'add')." {$table}/{$code}";
                    DB::table($table)->updateOrInsert(['code' => $code], ['body' => $body, 'updated_at' => now()] + ($old ? [] : ['created_at' => now()]));
                }
            }

            foreach ($maps as $meta => $links) {
                $metaId = DB::table('metas')->where('code', $meta)->value('id');
                if (! $metaId) {
                    $done[] = "skip {$meta}: no such meta";

                    continue;
                }
                $before = CodeBlocks::values($metaId);
                DB::table('meta_query_map')->where('meta_id', $metaId)->delete();
                DB::table('meta_script_map')->where('meta_id', $metaId)->delete();
                foreach ($links as $event => $code) {
                    $table = $event === 'query' ? 'queries' : 'scripts';
                    $id = DB::table($table)->where('code', $code)->value('id')
                        ?? throw new RuntimeException("{$meta}: there is no {$table} file \"{$code}\".");
                    $event === 'query'
                        ? DB::table('meta_query_map')->insert(['meta_id' => $metaId, 'query_id' => $id])
                        : DB::table('meta_script_map')->insert(['meta_id' => $metaId, 'event' => $event, 'script_id' => $id]);
                }
                if (CodeBlocks::values($metaId) !== $before) {
                    $done[] = "change {$meta}";
                    DB::table('metas')->where('id', $metaId)->update(['updated_at' => now()]);
                }
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $done ?: ['Nothing to change.'];
    }
}
