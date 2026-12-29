<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use App\Models\MetaSavedView;
use App\Models\User;
use App\Support\Access;
use App\Support\CustomerSchema;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The views people make of a grid or model (MetaSavedView): anyone who can open it keeps and shares their own. */
class MetaSavedViewController extends Controller
{
    /** A view's config, as JSON, is at most this long. */
    private const MAX_CONFIG = 20000;

    /** GET /metas/{meta}/views: the person's own and the shared ones */
    public function index(Request $request, Meta $meta): JsonResponse
    {
        Access::requireRecords($request->user(), $meta);

        return response()->json(MetaSavedView::with('creator:id,name')->where('meta_id', $meta->id)->seenBy($request->user())
            ->orderBy('name')->orderBy('id')->get()->map(fn (MetaSavedView $view) => $this->shown($view, $meta, $request->user())));
    }

    /** POST /metas/{meta}/views {name, config, is_shared?} */
    public function store(Request $request, Meta $meta): JsonResponse
    {
        Access::requireRecords($request->user(), $meta);
        $view = new MetaSavedView(['meta_id' => $meta->id, 'created_by' => $request->user()->id, 'company_id' => CustomerSchema::current()?->id]);

        return $this->save($request, $meta, $view)->setStatusCode(201);
    }

    /** PUT /metas/{meta}/views/{view}: any of what POST takes */
    public function update(Request $request, Meta $meta, MetaSavedView $view): JsonResponse
    {
        $this->requireChange($request, $meta, $view);

        return $this->save($request, $meta, $view);
    }

    /** DELETE /metas/{meta}/views/{view} */
    public function destroy(Request $request, Meta $meta, MetaSavedView $view): JsonResponse
    {
        $this->requireChange($request, $meta, $view);
        $view->delete();

        return response()->json(null, 204);
    }

    private function save(Request $request, Meta $meta, MetaSavedView $view): JsonResponse
    {
        $need = $view->exists ? 'sometimes' : 'required';
        $view->fill($request->validate([
            'name' => [$need, 'string', 'max:100'],
            'config' => [$need, 'array:view,search,filters,sort,order,hidden,pinned,widths,pivot,chart', function (string $key, mixed $value, Closure $fail) {
                if (strlen((string) json_encode($value)) > self::MAX_CONFIG) {
                    $fail(__('This view is too big to keep.'));
                }
            }],
            'config.view' => ['required_with:config', 'string', 'max:50'],
            'is_shared' => ['sometimes', 'boolean'],
        ]))->save();

        return response()->json($this->shown($view->load('creator:id,name'), $meta, $request->user()));
    }

    private function requireChange(Request $request, Meta $meta, MetaSavedView $view): void
    {
        Access::requireRecords($request->user(), $meta);
        abort_unless(MetaSavedView::where('meta_id', $meta->id)->seenBy($request->user())->whereKey($view->id)->exists(), 404);
        abort_unless($view->isChangedBy($request->user(), $meta), 403, __('Only the person who made this view or a designer can change it.'));
    }

    /** @return array{id: int, name: string, config: array<string, mixed>, is_shared: bool, by: ?string, can_edit: bool} */
    private function shown(MetaSavedView $view, Meta $meta, User $user): array
    {
        return [
            'id' => $view->id, 'name' => $view->name,
            // The config as saved: validated() keeps only what was checked, which here is every key.
            'config' => $view->config, 'is_shared' => (bool) $view->is_shared,
            // Whose it is, when it isn't this person's own.
            'by' => $view->created_by === $user->id ? null : $view->creator?->name,
            'can_edit' => $view->isChangedBy($user, $meta),
        ];
    }
}
