<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * GET /metas/{meta}/document?record=12 — all a form needs to open, in one answer: itself, its line
 * forms and the metas its lookups pick from, each {meta, params, actions} as GET /metas/{id}?translated=1,
 * /params and /actions give them, and the record with its lines. What this user may
 * not open is left out.
 */
class FormDocumentController extends Controller
{
    public function __invoke(Request $request, Meta $meta): JsonResponse
    {
        $screen = $request->duplicate(['translated' => '1', 'effective' => '1', 'layout' => '1']);
        $metas = [];
        $this->add($metas, $screen, $meta, 0);

        $record = null;
        if ($request->filled('record')) {
            try {
                $record = app(MetaDataController::class)->show($request, $meta, (string) $request->string('record'))->getData();
            } catch (HttpExceptionInterface) {
                // The form asks for it itself then, and shows why it can't be opened.
            }
        }

        return response()->json(['metas' => $metas, 'record' => $record]);
    }

    /**
     * @param  array<int, array{meta: object, params: array<int, object>, actions: array<int, object>}>  $metas
     * @param  int|null  $level  how deep in lines this form is; null for a lookup's meta, whose own fields aren't followed
     */
    private function add(array &$metas, Request $request, Meta $meta, ?int $level): void
    {
        $params = $metas[$meta->id]['params'] ?? null;
        if ($params === null) {
            $params = app(MetaParamController::class)->index($request, $meta)->getData();
            $metas[$meta->id] = [
                'meta' => app(MetaController::class)->show($request, $meta)->getData(),
                'params' => $params,
                'actions' => app(MetaActionController::class)->index($request, $meta)->getData(),
            ];
        }
        if ($level === null || $level > MetaDataController::DETAIL_DEPTH) {
            return;
        }
        foreach ($this->fields($params) as $field) {
            $isLines = $field->data_type === 'detail';
            if (! $field->is_show || ! $field->ref_meta_id || ! ($isLines || $field->is_select) || (isset($metas[$field->ref_meta_id]) && ! $isLines)) {
                continue;
            }
            $other = Meta::find($field->ref_meta_id);
            try {
                if ($other) {
                    $this->add($metas, $request, $other, $isLines ? $level + 1 : null);
                }
            } catch (HttpExceptionInterface) {
                continue;
            }
        }
    }

    /** @return iterable<object> every field, whatever section or tab it is in */
    private function fields(array $params): iterable
    {
        foreach ($params as $param) {
            yield $param;
            yield from $this->fields($param->children ?? []);
        }
    }
}
