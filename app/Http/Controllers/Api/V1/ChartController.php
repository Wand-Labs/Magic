<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use App\Support\Access;
use App\Support\ChartQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * The numbers behind chart metas and the charts of models and datagrids (see ChartQuery for what json_config holds), and the
 * columns the chart builder can pick from.
 */
class ChartController extends Controller
{
    /**
     * GET /metas/{meta}/chart?from=&to=&filter[column]=value&dashboard=id&dash[column]=value — the
     * chart as saved; filter[] changes its filters' values; dash[] are the values of the dashboard's
     * own filters, applied when the chart's data has that column.
     */
    public function show(Request $request, Meta $meta): JsonResponse
    {
        Access::require($request->user(), $meta, 'view');
        $this->requireChart($meta);
        if ($meta->type->code !== 'chart') {
            return $this->ofRecords($request, $meta, (array) ($meta->json_config['view_chart'] ?? []));
        }

        $filters = $request->query('filter');

        return response()->json(ChartQuery::run($meta, $meta->json_config ?? [], $request->user(), $request->query('from'), $request->query('to'), is_array($filters) ? $filters : [], $this->dashboardFilters($request)));
    }

    /**
     * A model's or datagrid's own chart (json_config.view_chart), of the records its search=, filter[] and
     * scope[] leave; chart[column]=value changes the chart's own filters.
     */
    private function ofRecords(Request $request, Meta $model, array $config): JsonResponse
    {
        Access::requireRecords($request->user(), $model);
        [$records, $missing] = app(MetaDataController::class)->records($request, $model);
        if (! $records) {
            return response()->json(['type' => $config['type'] ?? 'column', 'format' => 'number', 'group_by' => null, 'bucket' => null, 'series' => [], 'rows' => [], 'truncated' => false, 'filters' => [], 'missing_filters' => $missing]);
        }
        $own = $request->query('chart');

        return response()->json(ChartQuery::run($model, $config, $request->user(), $request->query('from'), $request->query('to'), is_array($own) ? $own : [], [], $records));
    }

    /**
     * The dashboard's filters with a value: its params marked is_criteria, field_path = the column.
     * Text matches part of the value; a lookup, a list, a number, a date or yes/no the whole value.
     *
     * @return list<array{column: string, op: string, value: string}>
     */
    private function dashboardFilters(Request $request): array
    {
        $values = $request->query('dash');
        if (! is_array($values) || ! $request->filled('dashboard')) {
            return [];
        }
        $dashboard = Meta::with('type')->find((int) $request->query('dashboard'));
        if (! $dashboard || $dashboard->type?->code !== 'dashboard') {
            return [];
        }
        Access::require($request->user(), $dashboard, 'view');

        $out = [];
        foreach ($dashboard->params()->where('is_criteria', true)->get() as $p) {
            $value = $values[$p->field_path] ?? null;
            if (! is_scalar($value) || (string) $value === '') {
                continue;
            }
            $whole = $p->is_select || $p->ref_meta_id || is_array($p->json_config['options'] ?? null) || ! in_array($p->data_type, ['string', 'text'], true);
            $out[] = ['column' => $p->field_path, 'op' => $whole ? '=' : 'contains', 'value' => (string) $value];
        }

        return $out;
    }

    /**
     * POST /metas/{meta}/chart/preview {config, from, to} — its builder tries a config before saving
     * it. Anyone who can open a model or datagrid draws a chart of their own this way, of the records
     * the query's search=, filter[] and scope[] leave.
     */
    public function preview(Request $request, Meta $meta): JsonResponse
    {
        $this->requireOwnChart($request, $meta);
        $data = $request->validate([
            'config' => ['present', 'array'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($meta->type->code !== 'chart') {
            // Names from another meta's table are the designer's to choose.
            return $this->ofRecords($request, $meta, Access::designs($request->user(), $meta) ? $data['config'] : Arr::except($data['config'], 'x_lookup'));
        }

        return response()->json(ChartQuery::run($meta, $data['config'], $request->user(), $data['from'] ?? null, $data['to'] ?? null));
    }

    /** GET /metas/{meta}/columns — what the chart's table or query offers, for the builder. */
    public function columns(Request $request, Meta $meta): JsonResponse
    {
        $this->requireOwnChart($request, $meta);

        return response()->json(ChartQuery::columns($meta, $request->user()));
    }

    private function requireOwnChart(Request $request, Meta $meta): void
    {
        $this->requireChart($meta);
        $meta->type->code === 'chart' ? Access::requireDesign($request->user(), $meta) : Access::requireRecords($request->user(), $meta);
    }

    private function requireChart(Meta $meta): void
    {
        $meta->loadMissing('type');
        abort_unless(in_array($meta->type?->code, ['chart', 'model', 'datagrid'], true), 422, 'Only chart, model and datagrid metas draw charts.');
    }
}
