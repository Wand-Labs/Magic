<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use App\Models\MetaPivot;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The versions of a grid's pivot table (MetaPivot). Anyone who can open the grid keeps and shares
 * their own; a shared one is also changed by those who design the grid, who alone choose the one
 * it opens with.
 */
class MetaPivotController extends Controller
{
    /** GET /metas/{meta}/pivots: {versions: the person's own and the shared ones, can_default} */
    public function index(Request $request, Meta $meta): JsonResponse
    {
        Access::requireRecords($request->user(), $meta);
        $user = $request->user();

        return response()->json([
            'versions' => MetaPivot::with('creator:id,name')->where('meta_id', $meta->id)
                ->where(fn ($q) => $q->where('is_shared', true)->orWhere('created_by', $user->id))
                ->orderBy('name')->orderBy('id')->get()->map(fn (MetaPivot $pivot) => $this->shown($pivot, $meta, $user)),
            'can_default' => Access::designs($user, $meta),
        ]);
    }

    /** POST /metas/{meta}/pivots {name, layout, is_shared?, is_default?} */
    public function store(Request $request, Meta $meta): JsonResponse
    {
        Access::requireRecords($request->user(), $meta);

        return $this->save($request, $meta, new MetaPivot(['meta_id' => $meta->id, 'created_by' => $request->user()->id]))->setStatusCode(201);
    }

    /** PUT /metas/{meta}/pivots/{pivot}: any of what POST takes */
    public function update(Request $request, Meta $meta, MetaPivot $pivot): JsonResponse
    {
        $this->requireChange($request, $meta, $pivot);

        return $this->save($request, $meta, $pivot);
    }

    /** DELETE /metas/{meta}/pivots/{pivot} */
    public function destroy(Request $request, Meta $meta, MetaPivot $pivot): JsonResponse
    {
        $this->requireChange($request, $meta, $pivot);
        $pivot->delete();

        return response()->json(null, 204);
    }

    private function save(Request $request, Meta $meta, MetaPivot $pivot): JsonResponse
    {
        $need = $pivot->exists ? 'sometimes' : 'required';
        $data = $request->validate([
            'name' => [$need, 'string', 'max:100'],
            'layout' => [$need, 'array:rows,cols,agg,value'],
            'layout.rows' => ['present_with:layout', 'array', 'max:4'],
            'layout.rows.*' => ['string', 'max:255', 'distinct'],
            'layout.cols' => ['present_with:layout', 'array', 'max:3'],
            'layout.cols.*' => ['string', 'max:255', 'distinct'],
            'layout.agg' => ['required_with:layout', Rule::in(MetaDataController::PIVOT_AGGS)],
            'layout.value' => ['nullable', 'string', 'max:255'],
            'is_shared' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $pivot->fill($data);
        // Only a shared one can be what everyone starts with.
        $pivot->is_default = $pivot->is_default && $pivot->is_shared;
        if ($pivot->is_default && $pivot->isDirty('is_default')) {
            Access::requireDesign($request->user(), $meta);
        }
        DB::transaction(function () use ($pivot, $meta) {
            if ($pivot->is_default) {
                MetaPivot::where('meta_id', $meta->id)->where('is_default', true)->whereKeyNot($pivot->id ?? 0)->update(['is_default' => false]);
            }
            $pivot->save();
        });

        return response()->json($this->shown($pivot->load('creator:id,name'), $meta, $request->user()));
    }

    private function requireChange(Request $request, Meta $meta, MetaPivot $pivot): void
    {
        Access::requireRecords($request->user(), $meta);
        $user = $request->user();
        abort_unless($pivot->meta_id === $meta->id && ($pivot->is_shared || $pivot->created_by === $user->id), 404);
        abort_unless($this->mayChange($pivot, $meta, $user), 403, __('Only the person who made this pivot version or a designer can change it.'));
    }

    private function mayChange(MetaPivot $pivot, Meta $meta, User $user): bool
    {
        return $pivot->created_by === $user->id || ($pivot->is_shared && Access::designs($user, $meta));
    }

    /** @return array{id: int, name: string, layout: array<string, mixed>, is_shared: bool, is_default: bool, by: ?string, can_edit: bool} */
    private function shown(MetaPivot $pivot, Meta $meta, User $user): array
    {
        return [
            'id' => $pivot->id, 'name' => $pivot->name, 'layout' => $pivot->layout,
            'is_shared' => (bool) $pivot->is_shared, 'is_default' => (bool) $pivot->is_default,
            // Whose it is, when it isn't this person's own.
            'by' => $pivot->created_by === $user->id ? null : $pivot->creator?->name,
            'can_edit' => $this->mayChange($pivot, $meta, $user),
        ];
    }
}
