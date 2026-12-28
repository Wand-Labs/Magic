<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * One app as files for its own Git repository: app.json, metas/<code>.json for the app and
 * every meta it uses, and their queries and scripts (see CodeFiles).
 */
class AppFiles
{
    private const FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /** Columns that change without the screen changing. */
    private const NOISE = ['created_at', 'updated_at', 'created_by', 'updated_by'];

    public static function export(string $app, string $path): int
    {
        $id = DB::table('metas')->join('meta_types', 'meta_types.id', '=', 'type_id')
            ->where('meta_types.code', 'app')->where('metas.code', $app)->value('metas.id')
            ?? throw new RuntimeException("There is no app with the code \"{$app}\".");
        // A folder belongs to one app: never clear out another's files.
        if (File::exists("{$path}/app.json") && ($other = json_decode(File::get("{$path}/app.json"), true)['app'] ?? null) !== $app) {
            throw new RuntimeException("{$path} holds the app \"{$other}\". Choose another folder.");
        }

        $package = MetaTransfer::export([$id], true);
        File::ensureDirectoryExists("{$path}/metas");
        File::delete(File::glob("{$path}/metas/*.json"));
        $ids = [];
        foreach ($package['metas'] as $snapshot) {
            $ids[] = (int) $snapshot['meta']['id'];
            File::put("{$path}/metas/".self::fileName($snapshot['meta']['code']), self::current((int) $snapshot['meta']['id']));
        }
        File::put("{$path}/app.json", json_encode(['app' => $app], self::FLAGS)."\n");
        CodeFiles::export($path, $ids);

        return count($ids);
    }

    /** @return list<string> what changed (or would change) */
    public static function import(string $path, bool $dryRun = false): array
    {
        $changed = [];
        $refs = [];
        foreach (File::glob("{$path}/metas/*.json") as $file) {
            $text = File::get($file);
            $data = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
            $id = DB::table('metas')->where('code', $data['meta']['code'])->value('id');
            if ($id) {
                if (self::current($id) === $text) {
                    continue;
                }
            }
            $changed[] = $data;
            $refs = array_replace_recursive($refs, $data['refs']);
        }

        DB::beginTransaction();
        try {
            $done = [];
            if ($changed) {
                $result = MetaTransfer::import([
                    'format' => MetaTransfer::FORMAT, 'version' => MetaTransfer::VERSION,
                    'metas' => $changed, 'refs' => $refs,
                ], 'replace', null, false, 'Before importing it from Git');
                foreach ($result['metas'] as $meta) {
                    $done[] = "{$meta['action']} meta/{$meta['code']}";
                }
                $done = [...$done, ...$result['warnings']];
            }
            // After the metas, so new ones can be linked.
            $done = [...$done, ...array_diff(CodeFiles::import($path), ['Nothing to change.'])];
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $done ?: ['Nothing to change.'];
    }

    /** A meta's file as the database has it now. */
    private static function current(int $id): string
    {
        $package = MetaTransfer::export([$id]);

        return self::render(collect($package['metas'])->firstWhere('meta.id', $id), $package['refs']);
    }

    private static function fileName(string $code): string
    {
        return preg_replace('/[^A-Za-z0-9_.-]+/', '_', $code).'.json';
    }

    /** A meta's file: its rows without dates and authors, and the names of what it points at. */
    private static function render(array $snapshot, array $refs): string
    {
        $clean = fn (array $row) => array_diff_key($row, array_flip(self::NOISE));
        $meta = $clean($snapshot['meta']);
        CodeBlocks::pull($meta);
        $parts = array_map(fn (array $rows) => array_map($clean, $rows), $snapshot['parts']);

        // Only the names this meta needs, so another meta's change leaves its file alone.
        $used = [];
        $walk = function (mixed $value) use (&$walk, &$used) {
            if (is_array($value)) {
                array_walk($value, $walk);
            } elseif (is_numeric($value)) {
                $used[(int) $value] = true;
            } elseif (is_string($value) && str_starts_with($value, '{') && is_array($json = json_decode($value, true))) {
                array_walk($json, $walk);
            }
        };
        $walk([$meta, $parts]);
        $names = [];
        foreach ($refs as $table => $list) {
            $list = array_intersect_key($list, $used);
            ksort($list);
            if ($list !== []) {
                $names[$table] = $list;
            }
        }
        ksort($names);

        return json_encode(['meta' => $meta, 'parts' => $parts, 'refs' => (object) $names], self::FLAGS)."\n";
    }
}
