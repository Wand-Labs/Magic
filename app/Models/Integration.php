<?php

namespace App\Models;

use App\Support\Integrations\Integrations;
use App\Support\Integrations\Provider;
use App\Support\IntegrationTables;
use App\Support\SecretFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * One of a company's connections to an outside service (see App\Support\Integrations). This is its
 * row in the list of them all; its settings and secrets are the columns of the service's own table
 * (IntegrationTables), the row with the same id. Rows are made and changed in that table only.
 */
class Integration extends Model
{
    protected $guarded = ['*'];

    /** The row of the service's own table, once read. */
    private ?array $row = null;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'last_error_at' => 'datetime',
        ];
    }

    public function provider(): ?Provider
    {
        return Integrations::provider($this->provider);
    }

    /** A setting, else its default. */
    public function setting(string $key, mixed $default = null): mixed
    {
        $value = $this->row()[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public function secret(string $key): ?string
    {
        return SecretFields::decrypt($this->row()[$key] ?? null);
    }

    /** Runs a call to the service, keeping how it went (last_used_at, or last_error). */
    public function track(callable $call): mixed
    {
        try {
            $result = $call();
            $this->keep(['last_used_at' => now(), 'last_error' => null, 'last_error_at' => null]);

            return $result;
        } catch (Throwable $e) {
            $this->keep(['last_error' => Str::limit($e->getMessage(), 1000), 'last_error_at' => now()]);
            throw $e;
        }
    }

    /** The service's own table. */
    public function ownTable(): string
    {
        return IntegrationTables::PREFIX.$this->provider;
    }

    /** @return array<string, mixed> */
    private function row(): array
    {
        return $this->row ??= (array) DB::table($this->ownTable())->where('id', $this->id)->first();
    }

    /** Writes to the service's own table; its trigger brings the list up to date. */
    private function keep(array $values): void
    {
        DB::table($this->ownTable())->where('id', $this->id)->update($values);
        $this->row = null;
        $this->forceFill($values)->syncOriginal();
    }
}
