<?php

namespace App\Models\Concerns;

use App\Support\CodeBlocks;

/** Keeps query_string and the script fields working on Meta, though they are stored in their own tables. */
trait HasCodeBlocks
{
    private ?array $codeValues = null;

    private array $codeChanges = [];

    public static function bootHasCodeBlocks(): void
    {
        static::saved(function ($meta) {
            if ($meta->codeChanges === []) {
                return;
            }
            if (CodeBlocks::write($meta->id, $meta->codeChanges) && ! $meta->wasRecentlyCreated) {
                $meta->touch();
            }
            $meta->codeChanges = [];
            $meta->codeValues = null;
        });
    }

    public function getAttribute($key)
    {
        if (! array_key_exists($key, CodeBlocks::FIELDS)) {
            return parent::getAttribute($key);
        }
        if (array_key_exists($key, $this->codeChanges)) {
            return $this->codeChanges[$key];
        }
        $this->codeValues ??= $this->getKey() ? CodeBlocks::values($this->getKey()) : [];

        return $this->codeValues[$key] ?? null;
    }

    public function setAttribute($key, $value)
    {
        if (! array_key_exists($key, CodeBlocks::FIELDS)) {
            return parent::setAttribute($key, $value);
        }
        $this->codeChanges[$key] = $value;

        return $this;
    }

    public function refresh()
    {
        $this->codeValues = null;
        $this->codeChanges = [];

        return parent::refresh();
    }

    protected function mutateAttributeForArray($key, $value)
    {
        return array_key_exists($key, CodeBlocks::FIELDS) ? $this->getAttribute($key) : parent::mutateAttributeForArray($key, $value);
    }

    /** Only whole rows carry the code, as before: a list that selects a few columns stays without SQL. */
    protected function getArrayableAppends()
    {
        $whole = $this->wasRecentlyCreated || array_key_exists('table_name', $this->attributes);

        return $this->getArrayableItems(array_combine($k = array_keys(CodeBlocks::FIELDS), $k)) && $whole
            ? array_merge(parent::getArrayableAppends(), array_values(array_diff($k, $this->getHidden())))
            : parent::getArrayableAppends();
    }
}
