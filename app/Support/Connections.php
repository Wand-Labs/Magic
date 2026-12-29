<?php

namespace App\Support;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Connector fields: a param of type "connector" connects a record to any number of records of
 * its ref_meta_id. Each connection is a meta_record_map row (src_meta_id and src_record_id, the
 * record that holds it; trg_meta_id and trg_record_id, the one it connects), so the field needs
 * no table column.
 *
 * As with files (Contents), a record's connections are found by its table and the field's
 * field_path, so every form and grid on the table shows the same. A form's value is a list of
 * {id, label}; saving sends the same, or just ids.
 *
 * A grid's connector button (MetaAction) shows every connection from a row to records of its
 * form_meta_id, whichever field made it, as if by a field without a name (forButton). What it
 * adds goes in the table's connector field to those records when there is one, so forms and
 * grids show it; else it is kept without a field.
 */
class Connections
{
    public const TYPE = 'connector';

    /** @return Collection<int, MetaParam> the meta's connector fields */
    public static function params(Meta $meta): Collection
    {
        return MetaParam::where('main_meta_id', $meta->id)->where('data_type', self::TYPE)->whereNotNull('ref_meta_id')->orderBy('order_number')->get();
    }

    /**
     * The records each connector field in the input connects, checked: ones already connected,
     * or ones this user may read. Fields not sent stay as they are.
     *
     * @return array<int, list<int>> by param id
     */
    public static function validated(Meta $meta, string $table, array $input, ?User $user, ?int $recordId, ?int $copyOf = null): array
    {
        $out = [];
        $errors = [];
        foreach (self::params($meta) as $param) {
            $field = $param->field_path;
            if (! array_key_exists($field, $input) && $recordId !== null) {
                continue;
            }
            $ids = self::ids($input[$field] ?? null);
            if ($ids === [] && $param->is_required) {
                $errors[$field] = __(':field needs a connected record.', ['field' => $param->label()]);

                continue;
            }
            if (! self::mayConnect($param, $table, array_values(array_filter([$recordId, $copyOf])), $ids, $user)) {
                $errors[$field] = __(':field has a record that does not exist or that you may not see.', ['field' => $param->label()]);

                continue;
            }
            $out[$param->id] = $ids;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * Connects each field's records and takes off the ones left out. Connected records this
     * user can't see were never in the form, so they stay.
     *
     * @param  array<int, list<int>>  $connections  as validated() gives them
     */
    public static function sync(Meta $meta, string $table, int $recordId, array $connections, ?User $user): void
    {
        foreach (self::params($meta)->whereIn('id', array_keys($connections)) as $param) {
            self::connect($meta->id, $table, $recordId, $param, $connections[$param->id], $param->id, $user);
        }
    }

    /** @param  list<int>  $ids  what the record is connected to from now on, in this field */
    private static function connect(int $metaId, string $table, int $recordId, MetaParam $param, array $ids, ?int $keptIn, ?User $user): void
    {
        $current = self::mapped($table, $param, [$recordId]);
        $have = $current->pluck('trg_record_id')->all();
        $gone = array_diff(array_keys(self::labels($param, $have, $user)), $ids);
        DB::table('meta_record_map')->whereIn('id', $current->whereIn('trg_record_id', $gone)->pluck('id'))->delete();
        DB::table('meta_record_map')->insertOrIgnore(array_map(fn (int $id) => [
            'src_meta_id' => $metaId, 'src_record_id' => $recordId, 'trg_meta_id' => $param->ref_meta_id, 'trg_record_id' => $id,
            'src_param_id' => $keptIn, 'created_by' => $user?->id, 'created_at' => now(), 'updated_at' => now(),
        ], array_values(array_diff($ids, $have))));
    }

    /** What a connector button to this meta works with: a field without a name stands for every field. */
    public static function forButton(int $targetId): MetaParam
    {
        return new MetaParam(['data_type' => self::TYPE, 'ref_meta_id' => $targetId]);
    }

    /** @return list<array{id: int, label: string}> what a row is connected to, for a connector button */
    public static function ofRecord(string $table, int $recordId, MetaParam $button, ?User $user): array
    {
        $labels = self::labels($button, self::mapped($table, $button, [$recordId])->pluck('trg_record_id')->unique()->values()->all(), $user);

        return array_map(fn (int $id, string $label) => ['id' => $id, 'label' => $label], array_keys($labels), $labels);
    }

    /** Saves what a connector button's dialog says a row is connected to. */
    public static function saveRecord(Meta $grid, string $table, int $recordId, MetaParam $button, mixed $sent, ?User $user): void
    {
        $ids = self::ids($sent);
        abort_unless(self::mayConnect($button, $table, [$recordId], $ids, $user), 422, __(':field has a record that does not exist or that you may not see.', ['field' => __('Connections')]));
        // The connector field on this table to the same records: the grid's own first.
        $field = MetaParam::where('data_type', self::TYPE)
            ->whereIn('main_meta_id', DB::table('metas')->where('table_name', $table)->select('id'))
            ->whereIn('ref_meta_id', DB::table('metas')->where('table_name', ParamRules::lookupTable($button))->select('id'))
            ->orderByRaw('case when main_meta_id = ? then 0 else 1 end', [$grid->id])->orderBy('id')->value('id');
        DB::transaction(fn () => self::connect($grid->id, $table, $recordId, $button, $ids, $field, $user));
    }

    /** @return list<int> the ids in a sent list of ids or {id} */
    private static function ids(mixed $sent): array
    {
        $ids = array_map(fn ($item) => is_array($item) ? ($item['id'] ?? null) : $item, is_array($sent) ? $sent : []);

        return array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
    }

    /** Whether these are all connected to one of the records already, or records this user may read. */
    private static function mayConnect(MetaParam $param, string $table, array $recordIds, array $ids, ?User $user): bool
    {
        $new = array_diff($ids, self::mapped($table, $param, $recordIds)->pluck('trg_record_id')->all());

        return ! $new || (Access::canReadRecords($user, $param->ref_meta_id) && ! array_diff($new, array_keys(self::labels($param, $new, $user))));
    }

    /** A record is gone: so are its connections, both the ones it holds and the ones to it. */
    public static function forget(string $table, int $recordId): void
    {
        $metas = DB::table('metas')->where('table_name', $table)->select('id');
        DB::table('meta_record_map')->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('src_record_id', $recordId)->whereIn('src_meta_id', $metas))
            ->orWhere(fn ($q) => $q->where('trg_record_id', $recordId)->whereIn('trg_meta_id', $metas)))->delete();
    }

    /**
     * Each row's connected records in these connector fields, as lists of {id, label}, without
     * the ones the user can't see. Rows are objects or arrays; returns them the same.
     *
     * @param  Collection<int, MetaParam>  $params
     */
    public static function attach(?string $table, Collection $params, array $rows, string $key, ?User $user): array
    {
        if (! $table || $params->isEmpty() || ! $rows) {
            return $rows;
        }
        $ids = array_values(array_filter(array_map(fn ($row) => data_get($row, $key), $rows), 'is_numeric'));
        foreach ($params as $param) {
            $maps = self::mapped($table, $param, $ids);
            $labels = self::labels($param, $maps->pluck('trg_record_id')->unique()->values()->all(), $user);
            $byRow = $maps->filter(fn ($m) => array_key_exists($m->trg_record_id, $labels))->groupBy('src_record_id');
            foreach ($rows as $i => $row) {
                $list = ($byRow->get(data_get($row, $key)) ?? collect())->unique('trg_record_id')
                    ->map(fn ($m) => ['id' => (int) $m->trg_record_id, 'label' => $labels[$m->trg_record_id]])->values()->all();
                if (is_array($row)) {
                    $rows[$i][$param->field_path] = $list;
                } else {
                    $row->{$param->field_path} = $list;
                }
            }
        }

        return $rows;
    }

    /** The connections records of a table have in this field, made by any meta on the table. */
    private static function mapped(string $table, MetaParam $param, array $recordIds): Collection
    {
        $target = ParamRules::lookupTable($param);
        if (! $recordIds || ! $target) {
            return collect();
        }

        return DB::table('meta_record_map as rm')
            ->join('metas as src', 'src.id', '=', 'rm.src_meta_id')
            ->join('metas as trg', 'trg.id', '=', 'rm.trg_meta_id')
            ->where('src.table_name', $table)
            // Another table once connected here: its ids mean other records.
            ->where('trg.table_name', $target)
            ->when($param->field_path !== null, fn ($q) => $q->join('meta_params as p', 'p.id', '=', 'rm.src_param_id')->where('p.field_path', $param->field_path))
            ->whereIn('rm.src_record_id', $recordIds)
            ->orderBy('rm.id')
            ->get(['rm.id', 'rm.src_record_id', 'rm.trg_record_id']);
    }

    /**
     * The names of the target records that exist and this user may see (their company's, not in
     * a status hidden from them).
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function labels(MetaParam $param, array $ids, ?User $user): array
    {
        $table = ParamRules::lookupTable($param);
        if (! $ids || ! $table || ! Schema::hasColumn($table, 'id')) {
            return [];
        }
        $label = $param->displayField();
        $label = Schema::hasColumn($table, $label) ? $label : 'id';
        $query = ModelColumns::forCompany(DB::table($table)->whereIn('id', $ids), $table);
        if (Schema::hasColumn($table, 'status_id') && $hidden = Access::hiddenStatuses($user)) {
            $query->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', $hidden));
        }

        return $query->pluck($label, 'id')->map(fn ($name, $id) => $label === 'id' || blank($name) ? "#{$id}" : (string) $name)->all();
    }
}
