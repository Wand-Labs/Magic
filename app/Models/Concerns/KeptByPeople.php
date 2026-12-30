<?php

namespace App\Models\Concerns;

use App\Models\Meta;
use App\Models\User;
use App\Support\Access;
use App\Support\CustomerSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a person kept on a grid under a name (meta_id, is_shared, company_id, created_by):
 * theirs alone, or shared with the people of the company it was made in, as all companies use the
 * same metas.
 */
trait KeptByPeople
{
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The person's own, and those shared in the current company (or made before that was kept). */
    public function scopeSeenBy(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('created_by', $user->id)->orWhere(fn ($q) => $q->where('is_shared', true)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', CustomerSchema::current()?->id))));
    }

    /** Whose it is, and a shared one also who designs the grid. */
    public function isChangedBy(User $user, Meta $meta): bool
    {
        return $this->created_by === $user->id || ($this->is_shared && Access::designs($user, $meta));
    }
}
