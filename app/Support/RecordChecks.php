<?php

namespace App\Support;

use App\Support\Integrations\Integrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Checks some built-in tables need besides their params' rules when a form saves them: a
 * connection's settings (its Provider's check) and a bank matching rule's columns.
 */
class RecordChecks
{
    /**
     * @param  array<string, mixed>  $data  the values being saved, secrets not yet encrypted
     * @return array<string, mixed> the values to save
     */
    public static function run(string $table, array $data, ?int $id): array
    {
        if ($table === 'bank_match_rules') {
            $rule = (object) ($data + (array) ($id ? DB::table($table)->find($id) : null));
            try {
                BankMatcher::target($rule);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['meta_id' => $e->getMessage()]);
            }

            return $data;
        }
        $provider = Integrations::ofTable($table);
        if (! $provider) {
            return $data;
        }

        $current = $id ? (array) DB::table($table)->find($id) : [];
        $settings = [];
        $secrets = [];
        foreach ($provider->fields() as $field) {
            $key = $field['key'];
            if ($field['type'] === 'secret') {
                $secrets[$key] = array_key_exists($key, $data) ? $data[$key] : SecretFields::decrypt($current[$key] ?? null);
            } else {
                $settings[$key] = array_key_exists($key, $data) ? $data[$key] : ($current[$key] ?? null);
            }
        }
        [$checked, $errors] = $provider->check($settings, $secrets);
        if ($errors !== []) {
            throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn (string $message, string $key) => [preg_replace('/^(settings|secrets)\./', '', $key) => $message])->all());
        }

        // Settings the provider worked out from the rest.
        return array_filter($checked, fn (mixed $value, string $key) => $value !== $settings[$key], ARRAY_FILTER_USE_BOTH) + $data;
    }
}
