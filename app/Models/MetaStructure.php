<?php

namespace App\Models;

use App\Support\ModelColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The table a structure meta made, with its columns as last applied (name => spec, see Structure::spec).
 * is_shared: every company sees all of a model's records, not only its own (ModelColumns::forCompany).
 */
class MetaStructure extends Model
{
    protected $fillable = ['meta_id', 'table_name', 'columns', 'applied_at', 'applied_by', 'is_shared'];

    protected $casts = ['columns' => 'array', 'applied_at' => 'datetime', 'is_shared' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => ModelColumns::forget());
        static::deleted(fn () => ModelColumns::forget());
    }

    public function meta(): BelongsTo
    {
        return $this->belongsTo(Meta::class);
    }
}
