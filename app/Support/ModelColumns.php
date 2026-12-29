<?php

namespace App\Support;

use App\Models\MetaStructure;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * The columns every model's table has besides its params: status_id, the company the record belongs
 * to, and who made and last changed it (created_at, updated_at and id come with every structure).
 * The server fills them in, forms and imports never do, and no screen shows them unless the model
 * has a param of that name.
 *
 * All companies share one database, so whatever reads such a table goes through forCompany().
 */
class ModelColumns
{
    private const LABELS = ['status_id' => 'Status', 'company_id' => 'Company', 'created_by' => 'Created by', 'updated_by' => 'Changed by'];

    /**
     * The columns as Structure makes them; own marks them, as a param made into a column of the
     * same name before models had these is a plain column.
     *
     * @return array<string, array{name: string, label: string, type: string, length: null, required: bool, unique: bool, own: bool}>
     */
    public static function specs(): array
    {
        return collect(self::LABELS)->map(fn (string $label, string $name) => [
            'name' => $name, 'label' => $label, 'type' => 'integer', 'length' => null, 'required' => false, 'unique' => false, 'own' => true,
        ])->all();
    }

    /** @return list<string> the columns of this table the server fills in; none when no model made it */
    public static function of(string $table): array
    {
        app()->scopedIf('model.columns', fn () => MetaStructure::get(['table_name', 'columns'])
            ->mapWithKeys(fn (MetaStructure $s) => [strtolower($s->table_name) => array_keys(array_filter($s->columns ?? [], fn (array $c) => $c['own'] ?? false))])
            ->filter()->all());

        return app('model.columns')[strtolower($table)] ?? [];
    }

    /** Read again after a table is made or changed. */
    public static function forget(): void
    {
        app()->forgetInstance('model.columns');
    }

    public static function byCompany(string $table): bool
    {
        return in_array('company_id', self::of($table), true);
    }

    /**
     * Keeps a query on a model's table to the current company's records, and to those of no company
     * (made before the table had the column). Any other table is left as it is.
     *
     * @template T of Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function forCompany(Builder $query, string $table): Builder
    {
        if (self::byCompany($table)) {
            $company = CustomerSchema::current()?->id;
            $query->where(fn ($q) => $q->whereNull('company_id')->when($company, fn ($q) => $q->orWhere('company_id', $company)));
        }

        return $query;
    }

    /** @return array<string, int|null> what a save sets on a record of this table */
    public static function stamp(string $table, bool $creating, ?User $user): array
    {
        $values = ['updated_by' => $user?->id] + ($creating ? ['created_by' => $user?->id, 'company_id' => CustomerSchema::current()?->id] : []);

        return array_intersect_key($values, array_flip(self::of($table)));
    }
}
