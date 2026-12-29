<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A form field's criteria (a param's json_config.rules): what other fields' values do to it. Each
 * rule is {type, when: [{field, op, value}], …} and applies while all of its conditions hold;
 * without conditions, always. A condition's value may be another field in braces: {country}. Its
 * field may be a detail's: lines.kind is met by any line of that kind (all conditions on the same
 * detail by one line), and lines alone, with empty or not_empty, by whether anything is filled in.
 *  - show, hide, enable, disable, require: the field, or a detail with its lines;
 *  - filter {field, value}: a lookup offers only the records with this value;
 *  - set {value}: gives the field this value; add_line {values}: gives a detail this line.
 * The form acts on them (Wand's render/fieldRules.ts, the same rules; there a
 * value may also be a looked-up record's: {item.price}). The server only decides
 * what a save must hold: a hidden field need not be filled in, a "require" one must.
 *
 * As a validation rule it takes the place of "required" for a field that has such rules.
 */
class FieldRules implements DataAwareRule, ValidationRule
{
    public const TYPES = ['show', 'hide', 'enable', 'disable', 'require', 'filter', 'set', 'add_line'];

    private const OPS = ['=' => '==', '!=' => '!=', '>' => '>', '<' => '<', '>=' => '>=', '<=' => '<=', 'empty' => '==', 'not_empty' => '!='];

    /** Runs on empty values too, as "required" does. */
    public bool $implicit = true;

    /** @var array<string, mixed> */
    private array $data = [];

    /** @param list<array<string, mixed>> $rules */
    public function __construct(private array $rules, private bool $required, private string $table, private string $key, private ?int $id) {}

    /** Whether these rules can change if the field must be filled in. */
    public static function decide(mixed $rules): bool
    {
        return is_array($rules) && array_intersect(array_column($rules, 'type'), ['show', 'hide', 'require']) !== [];
    }

    /** Whether the rules hide the field: a hide rule holds, or it has show rules and none does. */
    public static function hidden(mixed $rules, array $vars): bool
    {
        $rules = is_array($rules) ? $rules : [];

        return self::any($rules, 'hide', $vars)
            || (in_array('show', array_column($rules, 'type'), true) && ! self::any($rules, 'show', $vars));
    }

    /** Why these rules can't be kept, or null. */
    public static function problem(mixed $rules): ?string
    {
        if ($rules === null) {
            return null;
        }
        if (! is_array($rules) || ! array_is_list($rules)) {
            return __('The criteria must be a list of rules.');
        }
        foreach ($rules as $rule) {
            if (! is_array($rule) || ! in_array($rule['type'] ?? null, self::TYPES, true)) {
                return __('Pick what each criteria does.');
            }
            foreach (is_array($rule['when'] ?? []) ? $rule['when'] ?? [] : [null] as $condition) {
                if (! is_array($condition) || ! preg_match('/^\w+(\.\w+)?$/', (string) ($condition['field'] ?? '')) || ! isset(self::OPS[$condition['op'] ?? ''])) {
                    return __('Each condition of a criteria needs a field and a comparison.');
                }
            }
            if ($rule['type'] === 'filter' && ! preg_match('/^\w+$/', (string) ($rule['field'] ?? ''))) {
                return __('Pick the field the choices are filtered by.');
            }
        }

        return null;
    }

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && $value !== '' && $value !== []) {
            return;
        }
        // The record itself, or the line this field is on ("lines.2.quantity") over the records above it.
        $vars = [];
        $path = '';
        foreach (explode('.', $attribute) as $part) {
            $vars = self::vars((array) ($path === '' ? $this->data : Arr::get($this->data, $path))) + $vars;
            $path = ltrim("{$path}.{$part}", '.');
        }
        if ($this->id !== null) {
            $vars += (array) DB::table($this->table)->where($this->key, $this->id)->first();
        }
        $vars += Criteria::userVars(request()->user());

        if (! self::hidden($this->rules, $vars) && ($this->required || self::any($this->rules, 'require', $vars))) {
            $fail('validation.required')->translate();
        }
    }

    /** What conditions can use of sent values: fields as they are, details as lists of lines (a one-to-one's is one line). */
    public static function vars(array $values): array
    {
        return array_filter(
            array_map(fn ($v) => is_array($v) && $v !== [] && ! array_is_list($v) ? [$v] : $v, $values),
            fn ($v) => ! is_array($v) || is_array($v[0] ?? null),
        );
    }

    private static function any(array $rules, string $type, array $vars): bool
    {
        foreach ($rules as $rule) {
            if (($rule['type'] ?? null) === $type && self::holds((array) ($rule['when'] ?? []), $vars)) {
                return true;
            }
        }

        return false;
    }

    /** Whether all conditions hold; a field the record doesn't have counts as empty. */
    private static function holds(array $conditions, array $vars): bool
    {
        // Conditions on a detail's lines, together: one line must meet them all.
        $ofLines = [];
        foreach ($conditions as $c) {
            [$field, $column] = explode('.', $c['field'], 2) + [1 => null];
            if ($column !== null) {
                $ofLines[$field][] = ['field' => $column] + $c;
            } elseif (! self::meets(is_array($vars[$field] ?? null) ? [...$c, 'field' => '_lines'] : $c, $vars + ['_lines' => self::filledIn($vars[$field] ?? null)])) {
                return false;
            }
        }
        foreach ($ofLines as $field => $wanted) {
            $lines = is_array($vars[$field] ?? null) ? $vars[$field] : [];
            if (! Arr::first($lines, fn ($line) => is_array($line) && self::holds($wanted, self::vars($line) + $vars))) {
                return false;
            }
        }

        return true;
    }

    /** '1' when any of the lines has a value, else ''. */
    private static function filledIn(mixed $lines): string
    {
        return is_array($lines) && Arr::first(Arr::flatten($lines), fn ($v) => $v !== null && $v !== '' && $v !== false) !== null ? '1' : '';
    }

    private static function meets(array $c, array $vars): bool
    {
        $names = [$c['field']];
        $value = (string) ($c['value'] ?? '');
        $right = match (true) {
            in_array($c['op'], ['empty', 'not_empty'], true) => "''",
            (bool) preg_match('/^\{(\w+)\}$/', $value, $m) => $names[] = $m[1],
            in_array($value, ['true', 'false'], true) => $value,
            // An expression has no escapes: text with a ' goes in ".
            default => Str::contains($value, "'") ? '"'.str_replace('"', '', $value).'"' : "'{$value}'",
        };
        try {
            return Criteria::passes("{$c['field']} ".self::OPS[$c['op']]." {$right}", $vars + array_fill_keys($names, null));
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
