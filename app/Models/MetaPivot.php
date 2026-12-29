<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pivot version: how someone laid out a grid's pivot table, under a name. layout is what
 * MetaDataController::pivot takes: rows, cols, agg and value. A shared one is there for everyone
 * who can open the grid; is_default is the shared one the pivot opens with at first.
 */
class MetaPivot extends Model
{
    protected $fillable = ['meta_id', 'name', 'layout', 'is_shared', 'is_default', 'created_by'];

    protected $casts = ['layout' => 'array', 'is_shared' => 'boolean', 'is_default' => 'boolean', 'created_by' => 'integer'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
