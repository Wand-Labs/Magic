<?php

namespace App\Models;

use App\Models\Concerns\KeptByPeople;
use Illuminate\Database\Eloquent\Model;

/**
 * A pivot version: how someone laid out a grid's pivot table, under a name. layout is what
 * MetaDataController::pivot takes: rows, cols, agg and value. A shared one is there for everyone
 * of the company who can open the grid; is_default is the shared one the pivot opens with at first.
 */
class MetaPivot extends Model
{
    use KeptByPeople;

    protected $fillable = ['meta_id', 'name', 'layout', 'is_shared', 'is_default', 'company_id', 'created_by'];

    protected $casts = ['layout' => 'array', 'is_shared' => 'boolean', 'is_default' => 'boolean', 'created_by' => 'integer'];
}
