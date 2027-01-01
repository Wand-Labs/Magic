<?php

namespace App\Support;

use App\Http\Controllers\Api\V1\MetaDataController;
use App\Models\Meta;
use App\Models\MetaParam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Validation rules from a meta's params: required, data type, min/max, unique and lookups.
 * Forms (MetaDataController) and Excel imports check records with the same rules.
 */
class ParamRules
{
    /** Columns the database fills in itself; forms and imports never write them. */
    private const MANAGED_COLUMNS = ['id', 'created_at', 'updated_at'];

    /** @return list<string> the columns of this table nobody writes: the database's, and a model's own */
    public static function managed(string $table): array
    {
        return [...self::MANAGED_COLUMNS, ...ModelColumns::of($table)];
    }

    /** A map param's value: "latitude,longitude", latitude -90…90 and longitude -180…180. */
    public const COORDINATES = '/^-?(90(\.0+)?|[1-8]?\d(\.\d+)?)\s*,\s*-?(180(\.0+)?|(1[0-7]\d|[1-9]?\d)(\.\d+)?)$/';

    /**
     * Lines use a prefix like "lines.*."; unique isn't checked there, since each line would
     * need its own exception. $id is the record being changed: it keeps its own unique
     * values, and every rule becomes "sometimes". $unique false leaves out the per-field
     * unique checks: a form with Remove duplicates treats its is_unique fields as one key.
     *
     * @param  Collection<int, MetaParam>  $params
     * @param  list<string>  $skip
     * @return array<string, list<mixed>>
     */
    public static function for(Collection $params, string $table, string $key, ?int $id = null, string $prefix = '', array $skip = [], bool $unique = true): array
    {
        $rules = [];
        $managed = self::managed($table);
        $lookups = self::lookupTables($params);

        foreach ($params as $param) {
            $column = $param->field_path;
            if ($param->is_primary || in_array($column, $managed, true) || in_array($column, $skip, true) || Autonumber::isLocked($param) || Formula::of($param) !== null) {
                continue;
            }

            // An editable autonumber may be left blank: it is numbered when the record is saved.
            $required = $param->is_required && ! ($id === null && Autonumber::config($param));
            $rule = [$id ? 'sometimes' : null, $required ? 'required' : 'nullable'];
            // Its criteria may hide it, or ask for it, by other fields' values.
            if (FieldRules::decide($criteria = $param->json_config['rules'] ?? null)) {
                $rule = [$id ? 'sometimes' : null, 'nullable', new FieldRules($criteria, $required, $table, $key, $id)];
            }

            switch ($param->data_type) {
                case 'integer':
                    $rule[] = 'integer';
                    break;
                case 'decimal':
                    $rule[] = 'numeric';
                    break;
                case 'boolean':
                    $rule[] = 'boolean';
                    break;
                case 'date':
                case 'datetime':
                    $rule[] = 'date';
                    break;
                case 'time':
                    $rule[] = 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';
                    break;
                case 'map':
                    $rule[] = 'regex:'.self::COORDINATES;
                    break;
                case 'text':
                    $rule[] = 'string';
                    break;
                default:
                    $rule[] = 'string';
                    // A key can be long, and is stored in a text column.
                    $rule[] = $param->render_type === SecretFields::RENDER_TYPE ? 'max:10000' : 'max:255';
            }

            if (in_array($param->data_type, ['integer', 'decimal'], true)) {
                if (is_numeric($param->min_value)) {
                    $rule[] = 'min:'.$param->min_value;
                }
                if (is_numeric($param->max_value)) {
                    $rule[] = 'max:'.$param->max_value;
                }
            }

            // Dates and times: now/today (+ offset), another field ({starts_at}) or a fixed value.
            if (in_array($param->data_type, DateLimit::TYPES, true) && (filled($param->min_value) || filled($param->max_value))) {
                $labels = $params->mapWithKeys(fn (MetaParam $p) => [$p->field_path => $p->label_name ?: $p->param_name])->all();
                $rule[] = new DateLimit(
                    $param->data_type, $param->label_name ?: $param->param_name, $param->min_value, $param->max_value,
                    $table, $key, $id, $column, $labels,
                );
            }

            if ($unique && $param->is_unique && $prefix === '') {
                $rule[] = Rule::unique($table, $column)->ignore($id, $key)->where(fn ($q) => ModelColumns::forCompany($q, $table));
            }

            // A lookup must point at a record that exists in the lookup meta's table.
            if ($param->is_select && $param->ref_meta_id) {
                $refTable = $lookups[$param->ref_meta_id] ?? null;
                if ($refTable && $param->data_type === 'integer' && str_contains($prefix, '*')) {
                    $rule[] = new LineLookup($refTable, $param->valueField(), $prefix.$column);
                } elseif ($refTable) {
                    $rule[] = Rule::exists($refTable, $param->valueField())->where(fn ($q) => ModelColumns::forCompany($q, $refTable));
                }
            }

            $rules[$prefix.$column] = array_values(array_filter($rule));
        }

        return $rules;
    }

    /** The table a lookup param's meta reads, when it may be read; null otherwise. */
    public static function lookupTable(MetaParam $param): ?string
    {
        $refTable = Meta::whereKey($param->ref_meta_id)->value('table_name');

        return $refTable && ! in_array(strtolower($refTable), MetaDataController::BLOCKED_TABLES, true) && Schema::hasTable($refTable) ? $refTable : null;
    }

    /**
     * lookupTable() of all these params' lookups at once.
     *
     * @param  Collection<int, MetaParam>  $params
     * @return array<int, string> by the lookup's meta id
     */
    private static function lookupTables(Collection $params): array
    {
        $ids = $params->filter(fn (MetaParam $p) => $p->is_select && $p->ref_meta_id)->pluck('ref_meta_id')->unique();
        if ($ids->isEmpty()) {
            return [];
        }
        $tables = Meta::whereKey($ids)->pluck('table_name', 'id')
            ->filter(fn (?string $table) => $table && ! in_array(strtolower($table), MetaDataController::BLOCKED_TABLES, true));
        $existing = DB::table('information_schema.tables')->whereRaw('table_schema = '.(DbDialect::isMysql() ? 'database()' : 'current_schema()'))
            ->where('table_type', 'BASE TABLE')->whereIn('table_name', $tables->unique()->values())->pluck('table_name as name')->all();

        return $tables->filter(fn (string $table) => in_array($table, $existing, true))->all();
    }
}
