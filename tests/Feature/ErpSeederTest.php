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

/** The ERP apps: what submitting and cancelling their documents does. */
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
        $this->assertSame(['To receive and bill', 40.0], [$this->record('erp_purchase_orders', $order)->state, (float) $this->record('erp_purchase_orders', $order)->progress]);
        $second = $this->next('erp_purchase_orders', 'erp_purchase_receipts', [$order], [], ['price' => 80]);
        $this->move('erp_purchase_receipts', $second, 'submitted');
        $this->bin(['ordered_qty' => 0, 'actual_qty' => 10, 'stock_value' => 680, 'valuation_rate' => 68]);
        $this->assertSame('To bill', $this->record('erp_purchase_orders', $order)->state);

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
        $this->assertSame('To bill', $this->record('erp_sales_orders', $order)->state);
        $this->putJson($this->path('erp_delivery_notes')."/{$note}", ['posting_date' => '2026-01-01'])->assertUnprocessable();

        $this->move('erp_delivery_notes', $note, 'cancelled');
        $this->bin(['reserved_qty' => 8, 'actual_qty' => 10, 'stock_value' => 600]);
        $this->assertSame('To deliver and bill', $this->record('erp_sales_orders', $order)->state);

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
        $this->tryMove('erp_sales_orders', $order['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Bat would owe 5100, with the orders not invoiced yet; the credit limit is 5000.');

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

        $count = $this->add('erp_stock_counts', $this->doc(['purpose' => 'Stocktake', 'warehouse_id' => $this->stores, 'lines' => [$this->line(5), $this->line(3, ['warehouse_id' => $this->goods, 'price' => 90])]]));
        $this->move('erp_stock_counts', $count['id'], 'submitted');
        $this->bin(['actual_qty' => 5, 'stock_value' => 400]);
        $this->bin(['actual_qty' => 3, 'stock_value' => 270], $this->goods);
        $this->tryMove('erp_stock_entries', $receipt['id'], 'cancelled')->assertUnprocessable()->assertJsonPath('message', 'Not enough Chair in Stores: 5 short.');

        $twice = $this->add('erp_stock_counts', $this->doc(['purpose' => 'Stocktake', 'warehouse_id' => $this->stores, 'lines' => [$this->line(5), $this->line(5)]]));
        $this->tryMove('erp_stock_counts', $twice['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Chair is counted twice for the same warehouse.');
    }

    public function test_a_sale_is_invoiced_paid_and_in_the_accounts(): void
    {
        $this->opening(10, 60);
        $this->books(['1310' => 600, '3300' => -600]);
        $order = $this->add('erp_sales_orders', $this->doc(['customer_id' => $this->customer, 'warehouse_id' => $this->stores, 'tax_rate' => 10, 'lines' => [$this->line(4, ['price' => 100])]]))['id'];
        $this->move('erp_sales_orders', $order, 'submitted');
        $note = $this->next('erp_sales_orders', 'erp_delivery_notes', [$order], [], ['qty' => 3]);
        $this->move('erp_delivery_notes', $note, 'submitted');
        $this->books(['1310' => 420, '3300' => -600, '5100' => 180]);

        $invoice = $this->next('erp_delivery_notes', 'erp_sales_invoices', [$note]);
        $this->move('erp_sales_invoices', $invoice, 'submitted');
        $this->books(['1310' => 420, '3300' => -600, '5100' => 180, '1210' => 330, '4100' => -300, '2210' => -30]);
        $this->assertSame(['Completed', 'To deliver and bill', 75.0, 'Unpaid', 330.0], [$this->record('erp_delivery_notes', $note)->state, $this->record('erp_sales_orders', $order)->state, (float) $this->record('erp_sales_orders', $order)->billed, $this->record('erp_sales_invoices', $invoice)->state, (float) $this->record('erp_sales_invoices', $invoice)->outstanding]);
        $rest = $this->next('erp_sales_orders', 'erp_sales_invoices', [$order]);
        $this->assertEquals(1, DB::table('erp_sales_invoice_lines')->where('src_record_id', $rest)->value('qty'));
        $this->tryMove('erp_delivery_notes', $note, 'cancelled')->assertUnprocessable();
        $more = $this->next('erp_sales_orders', 'erp_sales_invoices', [$order], [], ['qty' => 2]);
        $this->tryMove('erp_sales_invoices', $more, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Chair: order '.$this->record('erp_sales_orders', $order)->doc_no.' has 4, this would make it 5.');

        // A part, then more than is left, then the rest with an advance.
        $bank = ['account_id' => $this->account('1120')];
        $this->move('erp_payments', $this->pay('erp_sales_invoices', $invoice, 100, 100, $bank), 'submitted');
        $this->assertSame(['Partly paid', 230.0], [$this->record('erp_sales_invoices', $invoice)->state, (float) $this->record('erp_sales_invoices', $invoice)->outstanding]);
        $this->tryMove('erp_payments', $this->pay('erp_sales_invoices', $invoice, 240, 240, $bank), 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Invoice '.$this->record('erp_sales_invoices', $invoice)->doc_no.' would be paid 10 too much.');
        $this->tryMove('erp_payments', $this->pay('erp_sales_invoices', $invoice, 200, 230, $bank), 'submitted')->assertUnprocessable()->assertJsonPath('message', 'The invoices add up to more than the amount.');
        $last = $this->pay('erp_sales_invoices', $invoice, 250, 230, $bank);
        $this->move('erp_payments', $last, 'submitted');
        $this->books(['1310' => 420, '3300' => -600, '5100' => 180, '1210' => -20, '4100' => -300, '2210' => -30, '1120' => 350]);
        $this->assertSame('Paid', $this->record('erp_sales_invoices', $invoice)->state);

        $owed = $this->report('erp_receivable');
        $this->assertEquals([-20], array_column($owed['rows'], 'amount'));
        $this->assertEquals(120, $this->report('erp_profit_loss')['totals']['amount']);
        $sheet = $this->report('erp_balance_sheet')['totals'];
        $this->assertEquals([750, 750], [$sheet['assets'], $sheet['liabilities']]);
        $trial = $this->report('erp_trial_balance', ['from_date' => '2027-01-01'])['totals'];
        $this->assertEquals([0, 0, 0, 0], [$trial['opening'], $trial['debit'], $trial['credit'], $trial['closing']]);
        $ledger = $this->report('erp_general_ledger', ['account_id' => $bank['account_id']])['rows'];
        $this->assertEquals([100, 350], array_column($ledger, 'balance'));

        $this->move('erp_payments', $last, 'cancelled');
        $this->assertSame(['Partly paid', 230.0], [$this->record('erp_sales_invoices', $invoice)->state, (float) $this->record('erp_sales_invoices', $invoice)->outstanding]);
        $this->tryMove('erp_sales_invoices', $invoice, 'cancelled')->assertUnprocessable();
    }

    public function test_a_purchase_is_billed_and_what_does_not_fit_the_accounts_is_refused(): void
    {
        $order = $this->add('erp_purchase_orders', $this->doc(['supplier_id' => $this->supplier, 'warehouse_id' => $this->stores, 'tax_rate' => 10, 'lines' => [$this->line(5, ['price' => 60])]]))['id'];
        $this->move('erp_purchase_orders', $order, 'submitted');
        $receipt = $this->next('erp_purchase_orders', 'erp_purchase_receipts', [$order]);
        $this->move('erp_purchase_receipts', $receipt, 'submitted');
        $this->books(['1310' => 300, '2120' => -300]);
        $bill = $this->next('erp_purchase_receipts', 'erp_purchase_invoices', [$receipt]);
        $this->move('erp_purchase_invoices', $bill, 'submitted');
        $this->books(['1310' => 300, '2110' => -330, '2210' => 30]);
        $this->assertSame('Completed', $this->record('erp_purchase_orders', $order)->state);
        $this->move('erp_payments', $this->pay('erp_purchase_invoices', $bill, 330, 330, ['account_id' => $this->account('1110')]), 'submitted');
        $this->books(['1310' => 300, '2210' => 30, '1110' => -330]);
        $this->assertSame([], $this->report('erp_payable')['rows']);

        $service = $this->add('erp_items', ['code' => 'S1', 'name' => 'Cleaning', 'uom_id' => DB::table('erp_uoms')->value('id'), 'is_stock_item' => false])['id'];
        $cost = $this->add('erp_purchase_invoices', $this->doc(['supplier_id' => $this->supplier, 'lines' => [$this->line(1, ['item_id' => $service, 'price' => 50])]]))['id'];
        $this->move('erp_purchase_invoices', $cost, 'submitted');
        $this->books(['1310' => 300, '2210' => 30, '1110' => -330, '6100' => 50, '2110' => -50]);
        $this->move('erp_purchase_invoices', $cost, 'cancelled');
        $this->books(['1310' => 300, '2210' => 30, '1110' => -330]);

        $refused = fn (array $lines, string $message) => $this->tryMove('erp_journals', $this->journal($lines), 'submitted')->assertUnprocessable()->assertJsonPath('message', $message);
        $refused([['1120', 100, null], ['3100', null, 90]], 'Debit is 100 and credit is 90: they must be the same.');
        $refused([['1210', 100, null], ['3300', null, 100]], 'Owed by customers needs a customer.');
        $refused([['1100', 100, null], ['3300', null, 100]], 'Money is a group: post to an account in it.');
        DB::table('erp_accounts')->where('number', '5200')->update(['account_type' => null]);
        $count = $this->add('erp_stock_counts', $this->doc(['purpose' => 'Stocktake', 'warehouse_id' => $this->goods, 'lines' => [$this->line(1, ['price' => 5])]]))['id'];
        $this->tryMove('erp_stock_counts', $count, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'No account is used for "Stock adjustment". Pick one in the Chart of accounts.');
        DB::table('erp_fiscal_years')->insert(['name' => 'Closed', 'from_date' => '2026-01-01', 'to_date' => '2026-12-31', 'is_closed' => true]);
        $refused([['1120', 100, null], ['3100', null, 100]], 'Closed is closed: nothing can be posted in it.');
        $this->books(['1310' => 300, '2210' => 30, '1110' => -330]);
    }

    public function test_a_work_order_uses_its_materials_and_makes_the_item(): void
    {
        $chair = $this->item;
        $wood = $this->add('erp_items', ['code' => 'W1', 'name' => 'Board', 'uom_id' => DB::table('erp_uoms')->value('id'), 'is_stock_item' => true, 'buying_price' => 10])['id'];
        $cut = $this->add('erp_operations', ['name' => 'Cut'])['id'];
        $bom = $this->add('erp_boms', $this->doc(['item_id' => $chair, 'qty' => 2, 'is_default' => true, 'lines' => [$this->line(6, ['item_id' => $wood, 'price' => 10])], 'operations' => [['operation_id' => $cut, 'minutes' => 30, 'hour_rate' => 20]]]));
        $this->assertEquals([60, 10, 70, 35], [$bom['material_cost'], $bom['operating_cost'], $bom['total'], $bom['unit_cost']]);
        $self = $this->add('erp_boms', $this->doc(['item_id' => $chair, 'qty' => 1, 'operations' => [], 'lines' => [$this->line(1, ['price' => 1])]]))['id'];
        $this->tryMove('erp_boms', $self, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Chair cannot be made of itself.');
        $this->move('erp_boms', $bom['id'], 'submitted');

        $this->item = $wood;
        $this->opening(20, 10);
        $this->item = $chair;
        $this->opening(1, 35);
        // Short of its reorder level and with a bill of materials: it is made, not bought.
        $this->assertSame([], array_column($this->getJson($this->path('erp_reorder'))->json('data'), 'item'));
        $this->assertSame(['Chair'], array_column($this->getJson($this->path('erp_to_make'))->assertOk()->json('data'), 'item'));
        $low = $this->getJson($this->path('erp_to_make'))->json('data.0.id');
        $planned = $this->record('erp_work_orders', $this->next('erp_to_make', 'erp_work_orders', [$low], ['source_warehouse_id' => $this->stores]));
        $this->assertEquals([$chair, $bom['id'], 4], [$planned->make_item_id, $planned->bom_id, $planned->make_qty]);
        $this->assertSame(0, DB::table('erp_work_order_lines')->count(), 'its materials come from the bill when it is submitted');

        $order = $this->next('erp_boms', 'erp_work_orders', [$bom['id']], ['make_qty' => 4, 'source_warehouse_id' => $this->stores, 'warehouse_id' => $this->stores]);
        $this->move('erp_work_orders', $order, 'submitted');
        $this->assertEquals([[$wood, 12]], DB::table('erp_work_order_lines')->get()->map(fn ($l) => [$l->item_id, (float) $l->qty])->all());
        $this->assertCount(1, $this->getJson($this->path('erp_work_orders')."/{$order}")->assertOk()->json('lines'));
        $this->bin(['planned_qty' => 4, 'projected_qty' => 5]);
        $this->binOf($wood, ['actual_qty' => 20, 'reserved_production_qty' => 12, 'projected_qty' => 8]);

        $made = $this->next('erp_work_orders', 'erp_stock_entries', [$order], ['finished_qty' => 1], ['qty' => 3]);
        $this->move('erp_stock_entries', $made, 'submitted');
        $this->bin(['actual_qty' => 2, 'planned_qty' => 3, 'stock_value' => 70]);
        $this->binOf($wood, ['actual_qty' => 17, 'reserved_production_qty' => 9, 'stock_value' => 170]);
        $this->assertSame(['In process', 25.0], [$this->record('erp_work_orders', $order)->state, (float) $this->record('erp_work_orders', $order)->progress]);
        $this->books(['1310' => 240, '3300' => -235, '5300' => -5]);
        $much = $this->next('erp_work_orders', 'erp_stock_entries', [$order], ['finished_qty' => 4]);
        $this->tryMove('erp_stock_entries', $much, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Work order '.$this->record('erp_work_orders', $order)->doc_no.' is for 4, this would make it 5.');

        $rest = $this->next('erp_work_orders', 'erp_stock_entries', [$order]);
        $this->assertEquals(9, DB::table('erp_stock_entry_lines')->where('src_record_id', $rest)->value('qty'));
        $this->move('erp_stock_entries', $rest, 'submitted');
        $this->assertSame('Completed', $this->record('erp_work_orders', $order)->state);
        $this->bin(['actual_qty' => 5, 'planned_qty' => 0, 'stock_value' => 175]);
        $this->tryMove('erp_work_orders', $order, 'cancelled')->assertUnprocessable();
        $this->move('erp_stock_entries', $rest, 'cancelled');
        $this->binOf($wood, ['actual_qty' => 17, 'reserved_production_qty' => 9, 'stock_value' => 170]);

        $card = fn (float $done) => $this->next('erp_work_orders', 'erp_job_cards', [$order], ['operation_id' => $cut, 'lines' => [['work_date' => '2026-12-30', 'minutes' => 45, 'done_qty' => $done]]]);
        $this->move('erp_job_cards', $card(3), 'submitted');
        $this->tryMove('erp_job_cards', $card(2), 'submitted')->assertUnprocessable();
    }

    public function test_hours_on_a_project_are_invoiced_and_show_in_its_summary(): void
    {
        $service = $this->add('erp_items', ['code' => 'S1', 'name' => 'Design', 'uom_id' => DB::table('erp_uoms')->value('id'), 'is_stock_item' => false])['id'];
        $activity = $this->add('erp_activity_types', ['name' => 'Designing', 'cost_rate' => 20, 'bill_rate' => 50, 'item_id' => $service])['id'];
        $employee = $this->add('erp_employees', ['name' => 'Saraa', 'status' => 'Active'])['id'];
        $project = $this->add('erp_projects', ['name' => 'Office', 'status' => 'Open', 'customer_id' => $this->customer])['id'];
        foreach ([['Plan', 'Completed', 1, 0], ['Draw', 'Working', 3, 20]] as [$name, $status, $weight, $progress]) {
            $this->add('erp_tasks', ['name' => $name, 'status' => $status, 'weight' => $weight, 'progress' => $progress, 'project_id' => $project]);
        }
        $hours = fn (float $qty, bool $billable) => ['activity_type_id' => $activity, 'work_date' => '2026-12-30', 'qty' => $qty, 'is_billable' => $billable, 'cost_rate' => 20, 'price' => 50];
        $sheet = $this->add('erp_timesheets', $this->doc(['employee_id' => $employee, 'project_id' => $project, 'customer_id' => $this->customer, 'lines' => [$hours(6, true), $hours(2, false)]]));
        $this->assertEquals([8, 160, 300], [$sheet['total_hours'], $sheet['cost_total'], $sheet['total']]);
        $this->move('erp_timesheets', $sheet['id'], 'submitted');
        $this->assertSame('To bill', $this->record('erp_timesheets', $sheet['id'])->state);

        $invoice = $this->next('erp_timesheets', 'erp_sales_invoices', [$sheet['id']]);
        $this->assertEquals([300, $project], [$this->record('erp_sales_invoices', $invoice)->total, $this->record('erp_sales_invoices', $invoice)->project_id]);
        $this->move('erp_sales_invoices', $invoice, 'submitted');
        $this->assertSame('Completed', $this->record('erp_timesheets', $sheet['id'])->state);
        $this->tryMove('erp_timesheets', $sheet['id'], 'cancelled')->assertUnprocessable();

        $row = $this->getJson($this->path('erp_project_summary'))->assertOk()->json('data.0');
        $this->assertEquals([40, 1, 8, 300, 0, 160, 140], [$row['progress'], $row['open_tasks'], $row['hours'], $row['income'], $row['costs'], $row['time_cost'], $row['margin']]);
    }

    public function test_a_lead_becomes_a_customer_and_its_opportunity_follows_the_sale(): void
    {
        $campaign = $this->add('erp_campaigns', ['name' => 'Spring fair', 'cost' => 50])['id'];
        $lead = $this->add('erp_leads', ['name' => 'Saraa', 'company_name' => 'Saraa LLC', 'status' => 'New', 'phone' => '99', 'campaign_id' => $campaign, 'notes' => [['noted_on' => '2026-12-30', 'note' => 'Wants chairs']]])['id'];
        $stage = DB::table('erp_sales_stages')->where('probability', 60)->value('id');
        $chance = $this->next('erp_leads', 'erp_opportunities', [$lead], ['status' => 'Open', 'stage_id' => $stage, 'probability' => 60, 'estimate' => null, 'lines' => [$this->line(2, ['price' => 100])]]);
        $this->assertEquals(['Saraa LLC', 200, 120, $campaign], [$this->record('erp_opportunities', $chance)->title, $this->record('erp_opportunities', $chance)->total, $this->record('erp_opportunities', $chance)->weighted, $this->record('erp_opportunities', $chance)->campaign_id]);
        $this->assertSame('Opportunity', $this->record('erp_leads', $lead)->status);

        $customer = $this->next('erp_leads', 'erp_customers', [$lead]);
        $this->assertSame(['Saraa LLC', '99'], [$this->record('erp_customers', $customer)->name, $this->record('erp_customers', $customer)->phone]);
        $this->assertSame(['Converted', $customer], [$this->record('erp_leads', $lead)->status, $this->record('erp_leads', $lead)->customer_id]);
        $this->assertSame($customer, $this->record('erp_opportunities', $chance)->customer_id);

        $offer = $this->next('erp_opportunities', 'erp_quotations', [$chance]);
        $this->assertSame($customer, $this->record('erp_quotations', $offer)->customer_id);
        $this->move('erp_quotations', $offer, 'submitted');
        $this->assertSame('Quotation', $this->record('erp_opportunities', $chance)->status);
        $order = $this->next('erp_quotations', 'erp_sales_orders', [$offer], ['warehouse_id' => $this->stores]);
        $this->move('erp_sales_orders', $order, 'submitted');
        $this->assertSame('Converted', $this->record('erp_opportunities', $chance)->status);
        $row = $this->getJson($this->path('erp_campaign_results'))->assertOk()->json('data.0');
        $this->assertEquals([1, 1, 1, 1, 200], [$row['leads'], $row['converted'], $row['opportunities'], $row['won'], $row['ordered']]);

        $this->move('erp_sales_orders', $order, 'cancelled');
        $this->assertSame('Quotation', $this->record('erp_opportunities', $chance)->status);
        $this->move('erp_quotations', $offer, 'lost');
        $this->assertSame('Lost', $this->record('erp_opportunities', $chance)->status);
        $this->postJson($this->path('erp_opportunities'), ['posting_date' => '2026-12-30', 'title' => 'x', 'status' => 'Lost', 'customer_id' => $customer])->assertJsonValidationErrors('lost_reason_id');
    }

    public function test_an_asset_is_bought_loses_value_moves_and_is_sold(): void
    {
        $laptop = $this->add('erp_items', ['code' => 'L1', 'name' => 'Laptop', 'uom_id' => DB::table('erp_uoms')->value('id'), 'is_stock_item' => false, 'is_fixed_asset' => true])['id'];
        $bill = $this->add('erp_purchase_invoices', $this->doc(['posting_date' => '2026-10-15', 'supplier_id' => $this->supplier, 'lines' => [$this->line(2, ['item_id' => $laptop, 'price' => 1200])]]))['id'];
        $this->move('erp_purchase_invoices', $bill, 'submitted');
        $this->books(['1590' => 2400, '2110' => -2400]);

        $kind = ['category_id' => DB::table('erp_asset_categories')->where('name', 'Computers')->value('id'), 'method' => 'Straight line', 'months' => 12, 'salvage' => null];
        $asset = $this->next('erp_purchase_invoices', 'erp_assets', [$bill], $kind);
        $this->move('erp_assets', $asset, 'submitted');
        $this->books(['1510' => 1200, '1590' => 1200, '2110' => -2400]);
        $plan = DB::table('erp_asset_lines')->where('src_record_id', $asset)->orderBy('due_date');
        $this->assertEquals([12, 1200, '2026-10-31', '2027-09-30'], [$plan->count(), $plan->sum('amount'), $plan->min('due_date'), $plan->max('due_date')]);
        $this->tryMove('erp_purchase_invoices', $bill, 'cancelled')->assertUnprocessable();

        // The second one was half used before, on the declining balance; there is no third.
        $second = $this->next('erp_purchase_invoices', 'erp_assets', [$bill], ['method' => 'Declining balance', 'months' => 4, 'salvage' => 100] + $kind);
        $third = $this->add('erp_assets', $this->doc(['name' => 'More', 'cost' => 1, 'available_from' => '2026-10-15', 'purchase_line_id' => $this->record('erp_assets', $asset)->purchase_line_id] + $kind))['id'];
        $this->move('erp_assets', $second, 'submitted');
        $this->assertEquals([600, 300, 150, 50], DB::table('erp_asset_lines')->where('src_record_id', $second)->orderBy('due_date')->pluck('amount')->all());
        $this->tryMove('erp_assets', $third, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'All of that purchase is registered already.');

        $sale = $this->add('erp_asset_disposals', $this->doc(['kind' => 'Sold', 'lines' => [['asset_id' => $asset]]]))['id'];
        $this->tryMove('erp_asset_disposals', $sale, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Laptop has depreciation to post up to this date. Submit that first.');
        $lost = $this->add('erp_depreciations', $this->doc([]))['id'];
        $this->move('erp_depreciations', $lost, 'submitted');
        $this->assertEquals([1100, 'Partly depreciated', 1000], [$this->record('erp_depreciations', $lost)->total, $this->record('erp_assets', $asset)->state, $this->record('erp_assets', $asset)->book_value]);
        $this->books(['1510' => 2400, '1520' => -1100, '2110' => -2400, '6700' => 1100]);
        $again = $this->add('erp_depreciations', $this->doc([]))['id'];
        $this->tryMove('erp_depreciations', $again, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'No asset has depreciation to post up to this date.');
        $this->move('erp_depreciations', $lost, 'cancelled');
        $this->assertEquals([1200, 'In use'], [$this->record('erp_assets', $asset)->book_value, $this->record('erp_assets', $asset)->state]);
        $this->move('erp_depreciations', $again, 'submitted');

        [$office, $shed] = DB::table('erp_asset_locations')->whereNotNull('parent_id')->orderBy('id')->pluck('id');
        $moves = [];
        foreach ([$office, $shed] as $place) {
            $moves[] = $this->add('erp_asset_movements', $this->doc(['lines' => [['asset_id' => $asset, 'to_location_id' => $place]]]))['id'];
            $this->move('erp_asset_movements', end($moves), 'submitted');
        }
        $this->tryMove('erp_asset_movements', $moves[0], 'cancelled')->assertUnprocessable()->assertJsonPath('message', 'Laptop was moved again since. Cancel that first.');
        $this->assertSame($shed, $this->record('erp_assets', $asset)->location_id);
        $this->move('erp_asset_movements', $moves[1], 'cancelled');
        $this->assertSame($office, $this->record('erp_assets', $asset)->location_id);
        $this->move('erp_asset_movements', $moves[0], 'cancelled');
        $this->assertNull($this->record('erp_assets', $asset)->location_id);

        // Sold for 1100 while 1000 is left of it: 100 gained.
        $this->move('erp_asset_disposals', $sale, 'submitted');
        $this->assertEquals(['Sold', 0], [$this->record('erp_assets', $asset)->state, $this->record('erp_assets', $asset)->book_value]);
        $this->tryMove('erp_depreciations', $again, 'cancelled')->assertUnprocessable();
        $invoice = $this->next('erp_asset_disposals', 'erp_sales_invoices', [$sale], ['customer_id' => $this->customer], ['price' => 1100]);
        $this->move('erp_sales_invoices', $invoice, 'submitted');
        $this->books(['1210' => 1100, '1510' => 1200, '1520' => -900, '2110' => -2400, '4800' => -100, '6700' => 1100]);
        $twice = $this->next('erp_asset_disposals', 'erp_sales_invoices', [$sale], ['customer_id' => $this->customer], ['price' => 1]);
        $this->tryMove('erp_sales_invoices', $twice, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Laptop is already invoiced.');
        $this->assertCount(1, $this->report('erp_asset_register')['rows'] ?? $this->report('erp_asset_register')['data']);
    }

    public function test_an_asset_from_before_keeps_only_what_is_left_to_lose(): void
    {
        $values = ['name' => 'Van', 'category_id' => DB::table('erp_asset_categories')->where('name', 'Vehicles')->value('id'), 'method' => 'Straight line', 'months' => 10, 'cost' => 1000, 'salvage' => 100, 'available_from' => '2026-01-31', 'is_existing' => true, 'opening_months' => 7];
        $van = $this->add('erp_assets', $this->doc($values + ['opening_depreciation' => 1100]))['id'];
        $this->tryMove('erp_assets', $van, 'submitted')->assertUnprocessable()->assertJsonPath('message', 'It cannot have lost more than its cost.');
        $van = $this->add('erp_assets', $this->doc($values + ['opening_depreciation' => 600]))['id'];
        $this->move('erp_assets', $van, 'submitted');
        $this->books(['1510' => 1000, '1520' => -600, '3300' => -400]);
        $this->assertEquals(['2026-08-31' => 100, '2026-09-30' => 100, '2026-10-31' => 100], DB::table('erp_asset_lines')->where('src_record_id', $van)->pluck('amount', 'due_date')->all());
        $this->move('erp_depreciations', $this->add('erp_depreciations', $this->doc([]))['id'], 'submitted');
        $this->assertEquals(['Fully depreciated', 100], [$this->record('erp_assets', $van)->state, $this->record('erp_assets', $van)->book_value]);
        $this->move('erp_asset_disposals', $this->add('erp_asset_disposals', $this->doc(['kind' => 'Scrapped', 'lines' => [['asset_id' => $van]]]))['id'], 'submitted');
        $this->books(['3300' => -400, '4800' => 100, '6700' => 300]);
    }

    public function test_an_issue_gets_the_times_its_customer_was_promised(): void
    {
        $times = fn (int $hours) => [['priority' => 'High', 'response_hours' => $hours, 'resolve_hours' => 10 * $hours]];
        $this->add('erp_service_levels', ['name' => 'Everyone', 'is_active' => true, 'lines' => $times(8)]);
        $this->add('erp_service_levels', ['name' => 'Bat', 'customer_id' => $this->customer, 'is_active' => true, 'lines' => $times(2)]);
        $values = ['subject' => 'Leg broke', 'customer_id' => $this->customer, 'priority' => 'High', 'status' => 'Open'];
        $issue = $this->add('erp_issues', $values)['id'];
        $other = $this->add('erp_issues', ['customer_id' => null] + $values)['id'];
        $hours = fn (int $id, string $to) => (int) round((strtotime($this->record('erp_issues', $id)->{$to}) - strtotime($this->record('erp_issues', $id)->opened_at)) / 3600);
        $this->assertSame([2, 20, 8], [$hours($issue, 'answer_by'), $hours($issue, 'solve_by'), $hours($other, 'answer_by')]);
        $this->assertNull($this->record('erp_issues', $issue)->answered_at);

        DB::table('erp_issues')->where('id', $issue)->update(['opened_at' => DB::raw("opened_at - INTERVAL '3 hours'")]);
        $this->move('erp_issues', $issue, 'on_hold');
        $this->move('erp_issues', $issue, 'open');
        $this->assertSame([[$issue, 'Answering']], array_map(fn (array $r) => [$r['id'], $r['late']], $this->getJson($this->path('erp_late_issues'))->assertOk()->json('data')));
        $this->move('erp_issues', $issue, 'replied');
        $this->assertSame([], $this->getJson($this->path('erp_late_issues'))->json('data'));
        $this->move('erp_issues', $issue, 'resolved');
        $this->assertNotNull($this->record('erp_issues', $issue)->solved_at);
        $this->move('erp_issues', $issue, 'open');
        $this->assertSame([null, 'Open'], [$this->record('erp_issues', $issue)->solved_at, $this->record('erp_issues', $issue)->status]);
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
        $count = $this->add('erp_stock_counts', $this->doc(['purpose' => 'Opening stock', 'warehouse_id' => $this->stores, 'lines' => [$this->line($qty, ['price' => $price])]]));
        $this->move('erp_stock_counts', $count['id'], 'submitted');
    }

    /** What each account has now, by number: debit more than 0, credit less; those with nothing are left out. */
    private function books(array $expected): void
    {
        $have = DB::table('erp_gl_entries as e')->join('erp_accounts as a', 'a.id', '=', 'e.account_id')->groupBy('a.number')->havingRaw('SUM(debit - credit) <> 0')
            ->selectRaw('a.number, SUM(debit - credit) AS balance')->pluck('balance', 'number')->map(fn ($v) => (float) $v)->all();
        $this->assertEquals($expected, $have);
        $this->assertEquals(0, array_sum($have));
    }

    private function account(string $number): int
    {
        return DB::table('erp_accounts')->where('number', $number)->value('id');
    }

    /** @param  list<array{0: string, 1: float|null, 2: float|null}>  $lines  account number, debit, credit */
    private function journal(array $lines): int
    {
        return $this->add('erp_journals', $this->doc(['kind' => 'Journal', 'lines' => array_map(fn (array $l) => ['account_id' => $this->account($l[0]), 'debit' => $l[1], 'credit' => $l[2]], $lines)]))['id'];
    }

    /** The invoice's Payment button, with another amount and part of it for the invoice. */
    private function pay(string $invoices, int $id, float $amount, float $allocated, array $more): int
    {
        return $this->next($invoices, 'erp_payments', [$id], ['amount' => $amount] + $more, ['amount' => $allocated]);
    }

    private function report(string $code, array $filter = []): array
    {
        return $this->getJson('/api/metas/'.Meta::where('code', $code)->value('id').'/statement?'.http_build_query(['filter' => $filter]))->assertOk()->json();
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
        $this->binOf($this->item, $expected, $warehouse);
    }

    private function binOf(int $item, array $expected, ?int $warehouse = null): void
    {
        $bin = DB::table('erp_bins')->where('item_id', $item)->where('warehouse_id', $warehouse ?? $this->stores)->sole();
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
        if (isset($filled['lines'])) {
            $filled['lines'] = array_map(fn (array $l) => $line + $l + ['discount' => null], $filled['lines']);
        }

        return $this->add($to, $this->doc($more + $filled))['id'];
    }
}
