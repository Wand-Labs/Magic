<?php

namespace App\Models;

use App\Models\Concerns\KeptByPeople;
use Illuminate\Database\Eloquent\Model;

/**
 * A view of a grid or model someone made for themselves or their company. config is how the grid
 * looked: view (table, pivot, chart or a widget view's id), search, filters, sort, the columns'
 * order, hidden, pinned and widths, and the pivot's layout or the chart's settings. It holds
 * choices only: the records still come through the grid, with its permissions.
 */
class MetaSavedView extends Model
{
    use KeptByPeople;

    protected $fillable = ['meta_id', 'name', 'config', 'is_shared', 'company_id', 'created_by'];

    protected $casts = ['config' => 'array', 'is_shared' => 'boolean', 'created_by' => 'integer'];
}
