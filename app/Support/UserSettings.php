<?php

namespace App\Support;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Settings people make screens for themselves: a form with no table whose fields name a setting
 * (meta_params.config = config.code). It has one "record", the settings, kept in config_user_value:
 * each person's own, or the whole company's with json_config.settings_for "company". Scripts read
 * them with getConfig(code): the person's own wins over the company's, and that over everyone's.
 * Everything else has them by name (named()): sales.rows is :config_sales_rows in a query,
 * {config_sales_rows} in a default value or filter, config_sales_rows in criteria.
 */
class UserSettings
{
    /** Params that hold no value a setting could keep. */
    private const NO_VALUE = ['detail', 'subgrid', 'singlefile', 'multifile', 'connector', 'document', 'gl', 'signature', 'button'];

    /** @return Collection<int, MetaParam>|null the settings form's fields that hold a value; null for any other meta */
    public static function params(Meta $meta): ?Collection
    {
        if ($meta->type?->code !== 'form' || filled($meta->table_name)) {
            return null;
        }
        $params = MetaParam::where('main_meta_id', $meta->id)->orderBy('order_number')->get();

        return $params->contains(fn (MetaParam $p) => filled($p->config)) ? $params->whereNotIn('data_type', self::NO_VALUE)->values() : null;
    }

    /**
     * Every setting's value for this person, or with $own false, the company's.
     *
     * @return array<string, string|null> by code
     */
    public static function values(User $user, bool $own = true): array
    {
        $rows = DB::table('config as c')
            ->join('config_user_value as u', 'u.config_id', '=', 'c.id')
            ->leftJoin('config_value as v', fn ($join) => $join->on('v.id', '=', 'u.config_value_id')->on('v.config_id', '=', 'c.id'))
            ->where(fn ($q) => $q->whereNull('u.user_id')->when($own, fn ($q) => $q->orWhere('u.user_id', $user->id)))
            ->where(fn ($q) => $q->whereNull('u.customer_id')->orWhere('u.customer_id', CustomerSchema::current()?->id))
            // Everyone's value first, then the company's, then the person's own: the last one read wins.
            ->orderByRaw('CASE WHEN u.user_id IS NULL THEN 0 ELSE 1 END, CASE WHEN u.customer_id IS NULL THEN 0 ELSE 1 END')->orderBy('u.id')
            ->get(['c.code', 'u.value', 'v.value as picked']);

        return $rows->mapWithKeys(fn (object $row) => [$row->code => $row->picked ?? $row->value])->all();
    }

    /** The prefix keeps a setting from taking the name of a value that decides what a person may see (user_id…). */
    public const PREFIX = 'config_';

    /**
     * Every setting by the name queries, defaults and criteria use, null when it isn't set.
     *
     * @return array<string, string|int|null>
     */
    public static function named(?User $user): array
    {
        $values = $user ? self::values($user) : [];

        return DB::table('config')->pluck('code')->mapWithKeys(function (string $code) use ($values) {
            $value = $values[$code] ?? null;

            // A yes/no as a number: criteria on the web take the text "0" for yes.
            return [self::PREFIX.preg_replace('/\W/', '_', $code) => in_array($value, ['0', '1'], true) ? (int) $value : $value];
        })->all();
    }

    /** Lists the field's setting in config, so its name is known before it has a value. */
    public static function define(MetaParam $param): void
    {
        DB::table('config')->insertOrIgnore(['code' => $param->config, 'description' => $param->label_name ?: $param->param_name, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @param  Collection<int, MetaParam>  $params
     * @return array<string, string|null> the form's values, by field
     */
    public static function shown(Meta $meta, Collection $params, User $user): array
    {
        $values = self::values($user, ! self::ofCompany($meta));

        return $params->filter(fn (MetaParam $p) => filled($p->config) && $p->render_type !== SecretFields::RENDER_TYPE)
            ->mapWithKeys(fn (MetaParam $p) => [$p->field_path => $values[$p->config] ?? null])->all();
    }

    /**
     * Keeps the values that changed; an emptied one goes back to the company's or everyone's.
     *
     * @param  Collection<int, MetaParam>  $params
     * @param  array<string, mixed>  $data  checked values, by field
     */
    public static function save(Meta $meta, Collection $params, array $data, User $user): void
    {
        $company = CustomerSchema::current()?->id;
        $forCompany = self::ofCompany($meta);
        // Without a company the values would be everyone's, in every company.
        abort_if($forCompany && $company === null && ! Customers::single() && ! $user->is_platform_owner, 422, __('Open a company first to change its settings.'));

        $lost = $params->filter(fn (MetaParam $p) => filled($data[$p->field_path] ?? null) && (blank($p->config) || $p->render_type === SecretFields::RENDER_TYPE));
        if ($lost->isNotEmpty()) {
            throw ValidationException::withMessages($lost->mapWithKeys(fn (MetaParam $p) => [$p->field_path => __('This field has no setting to be kept in.')])->all());
        }

        $before = self::shown($meta, $params, $user);
        DB::transaction(function () use ($params, $data, $before, $user, $company, $forCompany) {
            foreach ($params as $param) {
                if (blank($param->config) || ! array_key_exists($param->field_path, $data)) {
                    continue;
                }
                $value = $data[$param->field_path];
                $value = is_bool($value) ? (string) (int) $value : (string) $value;
                // Left as shown it isn't kept again, so a person goes on following the company's value.
                if ($value === (string) $before[$param->field_path]) {
                    continue;
                }
                self::define($param);
                $place = ['config_id' => DB::table('config')->where('code', $param->config)->value('id'), 'user_id' => $forCompany ? null : $user->id, 'customer_id' => $company];
                DB::table('config_user_value')->where($place)->delete();
                if ($value !== '') {
                    DB::table('config_user_value')->insert($place + ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }

    private static function ofCompany(Meta $meta): bool
    {
        return ($meta->json_config['settings_for'] ?? null) === 'company';
    }
}
