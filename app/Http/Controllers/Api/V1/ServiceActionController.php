<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use App\Models\MetaAction;
use App\Support\Access;
use App\Support\IntegrationTables;
use App\Support\ModelColumns;
use App\Support\ServiceActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Runs a grid's service buttons (see ServiceActions). */
class ServiceActionController extends Controller
{
    /** GET /service-actions — what a service button can do, for the builder. */
    public function index(Request $request): JsonResponse
    {
        Access::requireAdmin($request->user());

        return response()->json(collect(ServiceActions::OPERATIONS)
            ->map(fn (array $o, string $key) => ['key' => $key, 'label' => __($o['label']), 'needs_row' => $o['needs_row']])->values());
    }

    /**
     * POST /metas/{meta}/service/{action} {id?, answer?, search?, file?}
     * Runs the button on the picked record of its form's table; editing with that form is what it
     * takes, and connections are for administrators only. Answers {message}, or {ask} when it
     * needs something first: send it again with the answer.
     */
    public function run(Request $request, Meta $meta, MetaAction $action): JsonResponse
    {
        Access::requireRecords($request->user(), $meta);
        abort_unless($action->grid_meta_id === $meta->id && $action->action === 'service', 404);
        $form = Meta::find($action->form_meta_id) ?? abort(422, __('This button needs a form.'));
        Access::require($request->user(), $form, 'edit');
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'answer' => ['nullable', 'string', 'max:1000'],
            'search' => ['nullable', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:xlsx,csv,txt'],
        ]);

        $service = (string) ($action->json_config['service'] ?? '');
        $table = strtolower(trim((string) $form->table_name));
        abort_unless(ServiceActions::worksOn($service, $table), 422, __('This button’s form is not over a table its service works on.'));
        if (str_starts_with($table, IntegrationTables::PREFIX)) {
            Access::requireAdmin($request->user());
        }
        $id = isset($data['id']) ? (int) $data['id'] : null;
        if (ServiceActions::OPERATIONS[$service]['needs_row']) {
            abort_if($id === null, 422, __('Pick a record first.'));
            app(MetaDataController::class)->requireOwnRecord($request, $meta, $id);
            abort_unless(ModelColumns::forCompany(DB::table($table), $table)->where('id', $id)->exists(), 404, __('Record not found.'));
        }

        try {
            // Middleware turns an empty answer into null; sent empty, it still is one.
            $answer = $request->has('answer') ? (string) ($data['answer'] ?? '') : null;

            return response()->json(ServiceActions::run($service, $table, $id, ['answer' => $answer, 'search' => $data['search'] ?? null, 'file' => $request->file('file')], $request->user()));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
