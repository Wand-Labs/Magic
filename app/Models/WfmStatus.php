<?php

namespace App\Models;

use App\Support\ModelColumns;
use App\Support\Structure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One status of a workflow, or a global one (workflow_meta_id null): a ready-made status the
 * project manager offers to drop into any workflow, which then gets its own copy of it.
 * meta_id is the form opened for a record moving into it. is_locked: people can't change or
 * delete its records (stage queries still can); only a move takes them on.
 */
class WfmStatus extends Model
{
    protected $table = 'wfm_status';

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'workflow_meta_id', 'color', 'meta_id', 'label_name', 'is_locked'];

    protected $casts = ['is_locked' => 'boolean'];

    /**
     * Those of these statuses that records have been in, or that a process flow's steps wait for:
     * replacing or restoring their workflow keeps them.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, int>
     */
    public static function inUse(Collection $ids): Collection
    {
        return WfmStatusLog::whereIn('status_id', $ids)->pluck('status_id')
            ->merge(WfmStatusLog::whereIn('prev_status_id', $ids)->pluck('prev_status_id'))
            ->merge(MetaProcessWorkflow::whereIn('on_status_id', $ids)->pluck('on_status_id'))->unique();
    }

    /**
     * The status that locks a record of this table, or the record it is a line of; null when
     * nothing does. Other tables may have a status_id of their own, so its workflow must run the table.
     */
    public static function locking(string $table, ?object $row): ?self
    {
        $status = ($row->status_id ?? null) === null ? null : self::whereKey($row->status_id)->where('is_locked', true)
            ->whereHas('workflow', fn ($q) => $q->whereRaw('LOWER(TRIM(table_name)) = ?', [strtolower($table)]))->first();
        if ($status || ! ModelColumns::hasSource($table) || empty($row->src_meta_id) || empty($row->src_record_id)) {
            return $status;
        }
        $of = Structure::modelTable((int) $row->src_meta_id, '');

        return $of === '' ? null : self::locking($of, DB::table($of)->where('id', $row->src_record_id)->first());
    }

    public static function requireUnlocked(string $table, ?object $row): void
    {
        $status = self::locking($table, $row);
        abort_if($status !== null, 422, __('This record is ":status", so it can\'t be changed.', ['status' => $status?->label_name ?: $status?->name]));
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Meta::class, 'workflow_meta_id');
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Meta::class, 'meta_id');
    }
}
