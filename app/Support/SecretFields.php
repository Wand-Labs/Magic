<?php

namespace App\Support;

use App\Models\MetaParam;
use App\Support\Integrations\Integrations;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/**
 * A form's secret fields (render_type "secret"): passwords and keys, encrypted in the database and
 * never sent back. A filled one shows as MASK; saving MASK keeps the stored value, and emptying it
 * clears it. Only a record's own fields can be secret, not its lines'.
 */
class SecretFields
{
    public const RENDER_TYPE = 'secret';

    public const MASK = '••••••••';

    public static function encrypt(?string $value): ?string
    {
        return $value === null || $value === '' ? null : Crypt::encryptString($value);
    }

    /** The value itself, or null when it is empty or was not encrypted here. */
    public static function decrypt(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * @param  Collection<int, MetaParam>  $params
     * @return list<string> the secret fields' columns; a connection's secrets are always among them
     */
    public static function of(Collection $params, ?string $table): array
    {
        $service = $table === null ? null : Integrations::ofTable(strtolower(trim($table)));

        return $params->where('render_type', self::RENDER_TYPE)->pluck('field_path')->merge($service?->secretKeys() ?? [])->unique()->values()->all();
    }

    /**
     * Rows as they may leave the server: filled secrets as MASK.
     *
     * @param  Collection<int, MetaParam>  $params
     * @param  array<int, object|array<string, mixed>>  $rows
     * @return array<int, object|array<string, mixed>>
     */
    public static function hide(Collection $params, ?string $table, array $rows): array
    {
        $fields = self::of($params, $table);
        if ($fields === []) {
            return $rows;
        }

        return array_map(function (object|array $row) use ($fields) {
            foreach ($fields as $field) {
                if (is_object($row) && ! empty($row->{$field})) {
                    $row->{$field} = self::MASK;
                } elseif (is_array($row) && ! empty($row[$field])) {
                    $row[$field] = self::MASK;
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * The sent values without the secrets left as they were.
     *
     * @param  Collection<int, MetaParam>  $params
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function changed(Collection $params, ?string $table, array $data): array
    {
        $fields = self::of($params, $table);

        return array_filter($data, fn (mixed $value, string $key) => $value !== self::MASK || ! in_array($key, $fields, true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The values as they are stored: secrets encrypted.
     *
     * @param  Collection<int, MetaParam>  $params
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function encrypted(Collection $params, ?string $table, array $data): array
    {
        foreach (self::of($params, $table) as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = self::encrypt($data[$field]);
            }
        }

        return $data;
    }
}
