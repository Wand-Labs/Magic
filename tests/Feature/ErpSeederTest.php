<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\User;
use App\Models\WfmStatus;
use App\Models\WfmTransition;
use Database\Seeders\ErpSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The Selling, Buying and Stock apps: what submitting and cancelling their documents does. */
class ErpSeederTest extends TestCase
{
    use RefreshDatabase;

    private int $item;

    private int $stores;

    private int $goods;

    private int $customer;

    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ErpSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->stores = DB::table('erp_warehouses')->where('name', 'Stores')->value('id');
        $this->goods = DB::table('erp_warehouses')->where('name', 'Finished goods')->value('id');
        $this->item = $this->add('erp_items', ['code' => 'A1', 'name' => 'Chair', 'uom_id' => DB::table('erp_uoms')->value('id'), 'is_stock_item' => true, 'selling_price' => 100, 'buying_price' => 60, 'reorder_level' => 5])['id'];
        $this->customer = $this->add('erp_customers', ['name' => 'Bat', 'customer_type' => 'Individual', 'credit_limit' => 5000])['id'];
        $this->supplier = $this->add('erp_suppliers', ['name' => 'Wood', 'supplier_type' => 'Company'])['id'];
    }

    public function test_buying_fills_the_warehouse_at_its_average_cost(): void
    {
        $request = $this->add('erp_material_requests', $this->doc(['warehouse_id' => $this->stores, 'lines' => [$this->line(10)]]));
        $this->assertSame(['Draft', 0], [$request['state'], $request['docstatus']]);
        $this->move('erp_material_requests', $request['id'], 'submitted');
        $this->bin(['requested_qty' => 10, 'projected_qty' => 10]);

        $rfq = $this->next('erp_material_requests', 'erp_rfqs', [$request['id']], ['suppliers' => [['supplier_id' => $this->supplier]]]);
        $this->move('erp_rfqs', $rfq, 'submitted');
        $offer = $this->next('erp_rfqs', 'erp_supplier_quotations', [$rfq], ['supplier_id' => $this->supplier], ['price' => 50]);
        $this->move('erp_supplier_quotations', $offer, 'submitted');
        $order = $this->next('erp_supplier_quotations', 'erp_purchase_orders', [$offer], ['warehouse_id' => $this->stores]);
        $this->move('erp_purchase_orders', $order, 'submitted');
        $this->bin(['requested_qty' => 0, 'ordered_qty' => 10, 'actual_qty' => 0]);
        $this->assertSame('Ordered', $this->record('erp_material_requests', $request['id'])->state);
        $this->assertSame('Ordered', $this->record('erp_supplier_quotations', $offer)->state);

        // Part of it comes in, then the rest at what is left of the order.
        $first = $this->next('erp_purchase_orders', 'erp_purchase_receipts', [$order], [], ['qty' => 4]);
        $this->move('erp_purchase_receipts', $first, 'submitted');
        $this->bin(['ordered_qty' => 6, 'actual_qty' => 4, 'stock_value' => 200, 'valuation_rate' => 50]);
        $this->assertSame(['Partly received', 40.0], [$this->record('erp_purchase_orders', $order)->state, (float) $this->record('erp_purchase_orders', $order)->progress]);
        $second = $this->next('erp_purchase_orders', 'erp_purchase_receipts', [$order], [], ['price' => 80]);
        $this->move('erp_purchase_receipts', $second, 'submitted');
        $this->bin(['ordered_qty' => 0, 'actual_qty' => 10, 'stock_value' => 680, 'valuation_rate' => 68]);
        $this->assertSame('Completed', $this->record('erp_purchase_orders', $order)->state);

        $this->tryMove('erp_purchase_orders', $order, 'cancelled')->assertUnprocessable()->assertJsonPath('message', $this->record('erp_purchase_receipts', $first)->doc_no.' was made from this. Cancel it first.');
        $this->move('erp_purchase_receipts', $second, 'cancelled');
        $this->bin(['ordered_qty' => 6, 'actual_qty' => 4, 'stock_value' => 200]);
        $this->assertSame([4.0, 10.0, 4.0], DB::table('erp_stock_ledger')->orderBy('id')->pluck('balance_qty')->map(fn ($v) => (float) $v)->all());
    }

    public function test_selling_reserves_then_takes_from_stock_and_cancelling_gives_it_back(): void
    {
        $this->opening(10, 60);
        $quotation = $this->add('erp_quotations', $this->doc(['customer_id' => $this->customer, 'tax_rate' => 10, 'lines' => [$this->line(8, ['price' => 100, 'discount' => 25])]]));
        $this->assertEquals([600, 660], [$quotation['net_total'], $quotation['total']]);
        $this->move('erp_quotations', $quotation['id'], 'submitted');
        $order = $this->next('erp_quotations', 'erp_sales_orders', [$quotation['id']], ['warehouse_id' => $this->stores]);
        $this->assertEquals(660, $this->record('erp_sales_orders', $order)->total);
        $this->move('erp_sales_orders', $order, 'submitted');
        $this->bin(['reserved_qty' => 8, 'actual_qty' => 10, 'projected_qty' => 2]);
        $this->assertSame('Ordered', $this->record('erp_quotations', $quotation['id'])->state);
        $this->assertSame(['Chair'], array_column($this->getJson($this->path('erp_reorder'))->assertOk()->json('data'), 'item'));

        $note = $this->next('erp_sales_orders', 'erp_delivery_notes', [$order]);
        $this->move('erp_delivery_notes', $note, 'submitted');
        $this->bin(['reserved_qty' => 0, 'actual_qty' => 2, 'stock_value' => 120]);
        $this->assertSame('Completed', $this->record('erp_sales_orders', $order)->state);
        $this->putJson($this->path('erp_delivery_notes')."/{$note}", ['posting_date' => '2026-01-01'])->assertUnprocessable();

        $this->move('erp_delivery_notes', $note, 'cancelled');
        $this->bin(['reserved_qty' => 8, 'actual_qty' => 10, 'stock_value' => 600]);
        $this->assertSame('To deliver', $this->record('erp_sales_orders', $order)->state);

        $this->move('erp_sales_orders', $order, 'closed');
        $this->bin(['reserved_qty' => 0]);
        $late = $this->add('erp_delivery_notes', $this->doc(['customer_id' => $this->customer, 'warehouse_id' => $this->stores, 'lines' => [$this->line(1, ['price' => 1, 'order_line_id' => DB::table('erp_sales_order_lines')->value('id')])]]));
        $this->tryMove('erp_delivery_notes', $late['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Order '.$this->record('erp_sales_orders', $order)->doc_no.' is not open.');
        $this->move('erp_sales_orders', $order, 'submitted');
        $this->bin(['reserved_qty' => 8]);
        $this->move('erp_delivery_notes', $late['id'], 'submitted');
        $this->bin(['reserved_qty' => 7, 'actual_qty' => 9]);
    }

    public function test_what_cannot_be_is_refused_and_nothing_changes(): void
    {
        $this->opening(3, 60);
        $note = $this->add('erp_delivery_notes', $this->doc(['customer_id' => $this->customer, 'warehouse_id' => $this->stores, 'docstatus' => 1, 'lines' => [$this->line(2, ['price' => 1]), $this->line(2.5, ['price' => 1])]]));
        $this->assertSame(0, $note['docstatus'], 'only a move submits');
        $this->tryMove('erp_delivery_notes', $note['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Not enough Chair in Stores: 1.5 short.');
        $this->bin(['actual_qty' => 3]);
        $this->assertSame(1, DB::table('erp_stock_ledger')->count());
        $this->assertNull($this->record('erp_delivery_notes', $note['id'])->status_id);

        $order = $this->add('erp_sales_orders', $this->doc(['customer_id' => $this->customer, 'warehouse_id' => $this->stores, 'lines' => [$this->line(51, ['price' => 100])]]));
        $this->tryMove('erp_sales_orders', $order['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Bat would have 5100 on open orders; the credit limit is 5000.');

        $order = $this->add('erp_sales_orders', $this->doc(['customer_id' => $this->customer, 'warehouse_id' => $this->stores, 'lines' => [$this->line(1, ['price' => 100])]]));
        $this->move('erp_sales_orders', $order['id'], 'submitted');
        $much = $this->next('erp_sales_orders', 'erp_delivery_notes', [$order['id']], [], ['qty' => 2]);
        $this->tryMove('erp_delivery_notes', $much, 'submitted')->assertUnprocessable()->assertJsonPath('message', "Chair: order {$order['doc_no']} has 1, this would make it 2.");
        $empty = $this->add('erp_delivery_notes', $this->doc(['customer_id' => $this->customer, 'warehouse_id' => $this->stores, 'lines' => []]));
        $this->tryMove('erp_delivery_notes', $empty['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Add at least one line.');
        $this->postJson($this->path('erp_stock_entries'), $this->doc(['purpose' => 'Transfer', 'to_warehouse_id' => $this->goods, 'lines' => [$this->line(1)]]))->assertJsonValidationErrors('from_warehouse_id');
    }

    public function test_stock_entries_and_counts(): void
    {
        $receipt = $this->add('erp_stock_entries', $this->doc(['purpose' => 'Receipt', 'to_warehouse_id' => $this->stores, 'lines' => [$this->line(4, ['price' => 50]), $this->line(6, ['price' => 100])]]));
        $this->move('erp_stock_entries', $receipt['id'], 'submitted');
        $this->bin(['actual_qty' => 10, 'stock_value' => 800]);
        $transfer = $this->add('erp_stock_entries', $this->doc(['purpose' => 'Transfer', 'from_warehouse_id' => $this->stores, 'to_warehouse_id' => $this->goods, 'lines' => [$this->line(4)]]));
        $this->move('erp_stock_entries', $transfer['id'], 'submitted');
        $this->bin(['actual_qty' => 6, 'stock_value' => 480]);
        $this->bin(['actual_qty' => 4, 'stock_value' => 320], $this->goods);

        $count = $this->add('erp_stock_counts', $this->doc(['warehouse_id' => $this->stores, 'lines' => [$this->line(5), $this->line(3, ['warehouse_id' => $this->goods, 'price' => 90])]]));
        $this->move('erp_stock_counts', $count['id'], 'submitted');
        $this->bin(['actual_qty' => 5, 'stock_value' => 400]);
        $this->bin(['actual_qty' => 3, 'stock_value' => 270], $this->goods);
        $this->tryMove('erp_stock_entries', $receipt['id'], 'cancelled')->assertUnprocessable()->assertJsonPath('message', 'Not enough Chair in Stores: 5 short.');

        $twice = $this->add('erp_stock_counts', $this->doc(['warehouse_id' => $this->stores, 'lines' => [$this->line(5), $this->line(5)]]));
        $this->tryMove('erp_stock_counts', $twice['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Chair is counted twice for the same warehouse.');
    }

    public function test_seeding_again_keeps_the_records_and_what_people_added(): void
    {
        $this->opening(3, 60);
        $before = [Meta::where('code', 'like', 'erp_%')->count(), WfmStatus::count(), WfmTransition::count(), DB::table('meta_process_workflow')->count(), MetaAction::count(), DB::table('erp_warehouses')->count()];
        $this->seed(ErpSeeder::class);
        $this->assertSame($before, [Meta::where('code', 'like', 'erp_%')->count(), WfmStatus::count(), WfmTransition::count(), DB::table('meta_process_workflow')->count(), MetaAction::count(), DB::table('erp_warehouses')->count()]);
        $this->bin(['actual_qty' => 3]);
    }

    private function opening(float $qty, float $price): void
    {
        $count = $this->add('erp_stock_counts', $this->doc(['warehouse_id' => $this->stores, 'lines' => [$this->line($qty, ['price' => $price])]]));
        $this->move('erp_stock_counts', $count['id'], 'submitted');
    }

    private function doc(array $values): array
    {
        return $values + ['posting_date' => '2026-12-30', 'tax_rate' => null];
    }

    private function line(float $qty, array $more = []): array
    {
        return $more + ['item_id' => $this->item, 'qty' => $qty, 'discount' => null];
    }

    private function path(string $code): string
    {
        return '/api/metas/'.Meta::where('code', $code)->value('id').'/data';
    }

    private function add(string $code, array $values): array
    {
        return $this->postJson($this->path($code), $values)->assertCreated()->json();
    }

    private function record(string $code, int $id): object
    {
        return DB::table($code)->find($id);
    }

    private function bin(array $expected, ?int $warehouse = null): void
    {
        $bin = DB::table('erp_bins')->where('item_id', $this->item)->where('warehouse_id', $warehouse ?? $this->stores)->sole();
        $this->assertEquals($expected, array_map(fn ($v) => (float) $v, array_intersect_key((array) $bin, $expected)));
    }

    private function tryMove(string $code, int $id, string $to): TestResponse
    {
        $flow = Meta::where('code', "{$code}_flow")->value('id');
        $move = WfmTransition::where('workflow_meta_id', $flow)->where('prev_status_id', $this->record($code, $id)->status_id)
            ->where('next_status_id', WfmStatus::where('workflow_meta_id', $flow)->where('code', $to)->value('id'))->sole();

        return $this->postJson("/api/workflows/{$flow}/records/{$id}/move", ['transition_id' => $move->id]);
    }

    private function move(string $code, int $id, string $to): void
    {
        $this->tryMove($code, $id, $to)->assertOk();
    }

    /** Presses the button that makes the next document, changes what it is filled with, and saves it. */
    private function next(string $from, string $to, array $ids, array $more = [], array $line = []): int
    {
        $grid = Meta::where('code', $from)->value('id');
        $button = MetaAction::where('grid_meta_id', $grid)->where('action', 'consolidate')->where('form_meta_id', Meta::where('code', $to)->value('id'))->sole();
        $filled = $this->postJson("/api/metas/{$grid}/consolidate/{$button->id}", ['ids' => array_map(strval(...), $ids)])->assertOk()->json();
        $filled['lines'] = array_map(fn (array $l) => $line + $l + ['discount' => null], $filled['lines']);

        return $this->add($to, $this->doc($more + $filled))['id'];
    }
}
