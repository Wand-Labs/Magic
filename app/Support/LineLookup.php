<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Rule::exists for a whole-number lookup on lines ("lines.*.item_id"): every line's value is
 * looked for in one query, where Rule::exists would send one for each line.
 */
class LineLookup implements DataAwareRule, ValidationRule
{
    private array $data = [];

    /** @var array<int, true>|null the values that exist, once the first line asks */
    private ?array $found = null;

    public function __construct(private string $table, private string $column, private string $path) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Not a whole number: the integer rule beside this one says so.
        if (($value = $this->number($value)) !== null && ! isset($this->found()[$value])) {
            $fail('validation.exists')->translate();
        }
    }

    /** @return array<int, true> */
    private function found(): array
    {
        return $this->found ??= collect(Arr::flatten([data_get($this->data, $this->path)]))
            ->map($this->number(...))->whereNotNull()->unique()->chunk(1000)
            ->flatMap(fn ($values) => ModelColumns::forCompany(DB::table($this->table), $this->table)->whereIn($this->column, $values->values())->pluck($this->column))
            ->mapWithKeys(fn ($value) => [(int) $value => true])->all();
    }

    private function number(mixed $value): ?int
    {
        return is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) : null;
    }
}
