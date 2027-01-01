<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\SessionValue;
use App\Models\User;
use App\Support\Documents;
use Database\Seeders\ProcurementDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StatementReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementDemoSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());
    }

    private function metaId(string $code): int
    {
        return Meta::where('code', $code)->value('id');
    }

    public function test_statement_orders_rows_by_group_and_totals_every_row(): void
    {
        $response = $this->getJson("/api/metas/{$this->metaId('proc_orders_by_supplier')}/statement")
            ->assertOk()
            ->assertJsonCount(4, 'rows')
            ->assertJsonPath('group_by', ['supplier_name'])
            ->assertJsonPath('truncated', false)
            ->assertJsonPath('totals.po_number', 4);

        $this->assertEquals(16225000, $response->json('totals.total_amount'));
        $suppliers = array_column($response->json('rows'), 'supplier_name');
        $this->assertSame($suppliers, collect($suppliers)->sort()->values()->all());
    }

    public function test_statement_filters_fill_its_named_parameters(): void
    {
        $response = $this->getJson("/api/metas/{$this->metaId('proc_orders_by_supplier')}/statement?filter[from_date]=2026-10-12&filter[to_date]=2026-10-16")
            ->assertOk()
            ->assertJsonCount(2, 'rows');

        $this->assertEquals(11420000, $response->json('totals.total_amount'));
    }

    public function test_report_reads_one_record_with_its_lines(): void
    {
        $order = DB::table('proc_purchase_orders')->where('po_number', 'PO-2026-0102')->value('id');

        $this->getJson("/api/metas/{$this->metaId('proc_order_report')}/data/{$order}")
            ->assertOk()
            ->assertJsonPath('po_number', 'PO-2026-0102')
            ->assertJsonCount(2, 'lines');
    }

    public function test_statements_and_reports_only_read(): void
    {
        $order = DB::table('proc_purchase_orders')->value('id');

        $this->putJson("/api/metas/{$this->metaId('proc_order_report')}/data/{$order}", ['notes' => 'changed'])->assertStatus(422);
        $this->deleteJson("/api/metas/{$this->metaId('proc_orders_by_supplier')}/data/{$order}")->assertStatus(422);
        $this->assertNotSame('changed', DB::table('proc_purchase_orders')->where('id', $order)->value('notes'));
    }

    public function test_drilldowns_point_at_the_report(): void
    {
        $report = $this->metaId('proc_order_report');

        $this->assertSame($report, Meta::find($this->metaId('proc_orders_grid'))->json_config['drilldown']['meta_id']);
        $this->assertSame($report, Meta::find($this->metaId('proc_orders_by_supplier'))->json_config['drilldown']['meta_id']);
    }

    public function test_a_statement_prints_its_report_and_group_bands_with_row_totals_and_session_values(): void
    {
        SessionValue::create(['path' => 'sessionbranch', 'query' => "SELECT 'North branch'", 'param' => null]);
        $user = auth()->user();
        $statement = Meta::find($this->metaId('proc_orders_by_supplier'));
        $text = fn (string $text) => ['height' => 6, 'elements' => [['type' => 'text', 'text' => $text]]];
        $this->putJson("/api/metas/{$statement->id}/layout", ['layout' => [
            'header' => $text('Page of {user_name}'),
            'footer' => $text('Every page'),
            'sections' => [
                ['kind' => 'table', 'columns' => [['field' => 'po_number', 'label' => 'Order']]],
                ['kind' => 'free', 'role' => 'group_footer', 'group' => 'supplier_name'] + $text('End {supplier_name}: {rows.count} / {rows.sum.total_amount|integer} / {rows.max.order_date}'),
                ['kind' => 'free', 'role' => 'group_header', 'group' => 'supplier_name'] + $text('Start {supplier_name}'),
                ['kind' => 'free', 'role' => 'group_header', 'group' => 'status'] + $text('Not grouped by this'),
                ['kind' => 'free', 'role' => 'report_header'] + $text('Report of {sessionbranch} from {from_date} ({filters})'),
                ['kind' => 'free', 'role' => 'report_footer'] + $text('All {rows.sum.total_amount|integer}'),
            ],
        ]])->assertOk()->assertJsonCount(5, 'layout.sections');
        $statement->refresh();
        $this->assertSame(['supplier_name'], $statement->json_config['group_by']);

        $rows = $this->getJson("/api/metas/{$statement->id}/statement")->json('rows');
        $html = Documents::html($statement, Documents::layoutOf($statement), [Documents::statement($statement, $rows, ['from_date' => '2026-10-01'], $user)]);

        $expected = ['Page of '.$user->name, 'Every page', 'Report of North branch from 2026-10-01 (Ordered from: 2026-10-01)'];
        foreach (collect($rows)->groupBy('supplier_name') as $supplier => $orders) {
            array_push($expected, "Start {$supplier}", ...$orders->pluck('po_number')->all());
            $expected[] = "End {$supplier}: {$orders->count()} / ".number_format($orders->sum('total_amount')).' / '.$orders->max('order_date');
        }
        $expected[] = 'All 16,225,000';
        $at = -1;
        foreach ($expected as $piece) {
            $next = strpos($html, e($piece), $at + 1);
            $this->assertNotFalse($next, "Missing or out of order: {$piece}");
            $at = $next;
        }
        $this->assertStringNotContainsString('Not grouped by this', $html);
    }

    public function test_a_statement_prints_as_pdf_with_its_filters_for_who_may_read_it(): void
    {
        $id = $this->metaId('proc_orders_by_supplier');
        $layout = $this->getJson("/api/metas/{$id}/layout")->assertOk()->assertJsonPath('saved', false)->json('layout');
        $this->assertSame(['report_header', 'group_header', null, 'group_footer', 'report_footer'], array_map(fn ($s) => $s['role'] ?? null, $layout['sections']));
        $this->postJson("/api/metas/{$id}/layout/preview", ['layout' => $layout])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->get("/api/metas/{$id}/statement/pdf?filter[from_date]=2026-10-12&download=1")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="Orders by supplier.pdf"; filename*=UTF-8\'\'Orders%20by%20supplier.pdf');
        $this->getJson("/api/metas/{$id}/data/1/pdf")->assertStatus(422);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/metas/{$id}/statement/pdf")->assertForbidden();
    }

    public function test_a_field_left_empty_does_not_show_a_session_value_of_its_name(): void
    {
        $page = Documents::normalize([])['page'];
        $record = ['values' => ['user_id' => null], 'names' => [], 'lines' => [], 'session' => ['user_id' => 7, 'branch' => 'North']];

        $this->assertSame('[] North', Documents::fill('[{user_id}] {branch}', $record, $page));
    }
}
