<?php

namespace Database\Seeders;

use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\MetaProcessBehaviour;
use App\Models\MetaProcessWorkflow;
use App\Models\MetaType;
use App\Models\WfmStatus;
use App\Models\WfmTransition;
use App\Support\Structure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Selling, Buying and Stock, working the way ERPNext's do, built from model metas only (needs PostgreSQL):
 *
 *   Quotation -> Sales order -> Delivery note
 *   Material request -> Request for quotation -> Supplier quotation -> Purchase order -> Purchase receipt
 *   Stock entry (receipt, issue, transfer), Stock count
 *
 * Every document is a model with a model of its lines, and a workflow: Submitted, Cancelled (and
 * Closed or Lost), all of them locked. A move runs the document's "post" stage query, then the
 * checks (gets with a stop message) that may refuse it, which undoes the move.
 *
 * docstatus follows the workflow, as queries can't read statuses: 0 draft, 1 submitted, 2 cancelled,
 * 3 closed or lost. Its formula is 0, so whatever a form sends, only a move changes it.
 *
 * Stock moves are rows of erp_stock_ledger, never changed: cancelling adds the opposite rows.
 * Everything else a post touches (erp_bins, delivered and ordered quantities, progress) is counted
 * again from the documents. A post first locks its items, so two of them never count at once.
 * Goods leave at the warehouse's average value (moving average).
 *
 * Run on its own (php artisan db:seed --class=ErpSeeder): DatabaseSeeder turns off the model events it needs.
 * Idempotent: metas are matched by code and params by field, and what people added stays. The starting
 * units, groups and warehouses are only added to empty tables. No permission rows: admins only until
 * roles are given.
 */
class ErpSeeder extends Seeder
{
    /** @var array<string, int> */
    private array $types = [];

    /** @var array<string, Meta> */
    private array $metas = [];

    /** @var array<string, array<string, int>> each document's status ids by code */
    private array $statuses = [];

    public function run(): void
    {
        $this->call(MetaTypeSeeder::class);
        $this->types = MetaType::pluck('id', 'code')->all();

        $this->masters();
        $this->stock();
        $this->selling();
        $this->buying();
        $this->stockDocuments();

        DB::transaction(function () {
            $this->checks();
            $this->posts();
            $this->nextDocuments();
            $this->dashboards();
            $this->apps();
            $this->startingRecords();
        });
    }

    // ---- The models -----------------------------------------------------------------------------

    private function masters(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $tree = fn (string $code) => ['parent_id', 'Under', 'integer', ['is_parent' => true] + $this->lookup($code)];
        $contact = [['email', 'Email', 'string'], ['phone', 'Phone', 'string'], ['address', 'Address', 'text', ['render_type' => 'textarea']]];

        $this->model('erp_uoms', 'Units', 'What things are counted in.', [$name]);
        $this->model('erp_brands', 'Brands', 'Who makes the items.', [$name]);
        $this->model('erp_taxes', 'Taxes', 'Tax rates a document can add to its total.', [$name, ['rate', 'Rate %', 'decimal', ['is_required' => true, 'min_value' => '0']]]);
        foreach (['erp_item_groups' => 'Item groups', 'erp_customer_groups' => 'Customer groups', 'erp_territories' => 'Territories', 'erp_supplier_groups' => 'Supplier groups', 'erp_warehouses' => 'Warehouses'] as $code => $label) {
            // Made first, so it can look itself up.
            $this->meta($code, $label, 'model');
            $this->model($code, $label, $code === 'erp_warehouses' ? 'Where stock is kept, one inside another.' : null, [$name, $tree($code)]);
        }

        $this->model('erp_items', 'Items', 'What is bought, kept and sold.', [
            ['code', 'Item code', 'string', ['is_required' => true, 'is_unique' => true, 'is_criteria' => true]],
            ['name', 'Name', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['item_group_id', 'Group', 'integer', $this->lookup('erp_item_groups', true)],
            ['brand_id', 'Brand', 'integer', $this->lookup('erp_brands')],
            ['uom_id', 'Unit', 'integer', ['is_required' => true] + $this->lookup('erp_uoms')],
            ['is_stock_item', 'Kept in stock', 'boolean', ['default_value' => '1', 'description' => 'Off for services: they are sold and bought without a stock balance.']],
            ['selling_price', 'Selling price', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['buying_price', 'Buying price', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['reorder_level', 'Reorder level', 'decimal', ['min_value' => '0', 'description' => 'The item is listed in Items to reorder when a warehouse is expected to hold less than this.']],
            ['reorder_qty', 'Reorder quantity', 'decimal', ['min_value' => '0']],
            ['description', 'Description', 'text', ['render_type' => 'textarea']],
        ]);
        $this->model('erp_customers', 'Customers', 'Who we sell to.', [
            $name,
            ['customer_type', 'Type', 'string', ['is_required' => true] + $this->choice(['Company', 'Individual'], 'Company')],
            ['customer_group_id', 'Group', 'integer', $this->lookup('erp_customer_groups', true)],
            ['territory_id', 'Territory', 'integer', $this->lookup('erp_territories', true)],
            ['tax_no', 'Tax number', 'string'],
            ['credit_limit', 'Credit limit', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'How much the orders not delivered yet may add up to. Empty: no limit.']],
            ...$contact,
        ]);
        $this->model('erp_suppliers', 'Suppliers', 'Who we buy from.', [
            $name,
            ['supplier_type', 'Type', 'string', ['is_required' => true] + $this->choice(['Company', 'Individual'], 'Company')],
            ['supplier_group_id', 'Group', 'integer', $this->lookup('erp_supplier_groups', true)],
            ['tax_no', 'Tax number', 'string'],
            ...$contact,
        ]);
    }

    /** What posting writes: the ledger, and a bin for each item in each warehouse. People only read them. */
    private function stock(): void
    {
        $item = ['item_id', 'Item', 'integer', ['is_required' => true] + $this->lookup('erp_items', true)];
        $warehouse = ['warehouse_id', 'Warehouse', 'integer', ['is_required' => true] + $this->lookup('erp_warehouses', true)];
        $this->model('erp_stock_ledger', 'Stock ledger', 'Every stock movement, written when a document is submitted or cancelled.', [
            ['posting_date', 'Date', 'date', ['is_required' => true, 'is_criteria' => true]],
            $item, $warehouse,
            ['qty', 'Quantity', 'decimal'], ['balance_qty', 'Balance', 'decimal'],
            ['rate', 'Rate', 'decimal', ['render_type' => 'money']], ['value', 'Value', 'decimal', ['render_type' => 'money']],
            ['voucher_type', 'Document', 'string', ['is_criteria' => true]], ['voucher_no', 'Number', 'string', ['is_criteria' => true, 'is_label' => true]],
            ['voucher_id', 'Document ID', 'integer', ['is_show' => false]],
        ], buttons: false);
        $this->model('erp_bins', 'Stock balance', 'What each warehouse has of each item, and what is on its way in and out.', [
            $item, $warehouse,
            ['actual_qty', 'In stock', 'decimal'],
            ['reserved_qty', 'Reserved', 'decimal', ['description' => 'Ordered by customers and not delivered yet.']],
            ['ordered_qty', 'On order', 'decimal', ['description' => 'Ordered from suppliers and not received yet.']],
            ['requested_qty', 'Requested', 'decimal', ['description' => 'On material requests and not ordered yet.']],
            ['projected_qty', 'Projected', 'decimal', ['description' => 'In stock + on order + requested - reserved.']],
            ['valuation_rate', 'Average cost', 'decimal', ['render_type' => 'money']], ['stock_value', 'Value', 'decimal', ['render_type' => 'money']],
        ], buttons: false);
    }

    private function selling(): void
    {
        $customer = ['customer_id', 'Customer', 'integer', ['is_required' => true, 'group_type' => 'first'] + $this->lookup('erp_customers', true)];
        $orderStates = ['Draft', 'To deliver', 'Partly delivered', 'Completed', 'Closed', 'Cancelled'];

        $this->document('erp_quotations', 'Quotations', 'QTN', 'Prices offered to a customer.', [
            $customer, ['valid_till', 'Valid till', 'date'], ...$this->totals(), $this->state(['Draft', 'Open', 'Ordered', 'Lost', 'Cancelled']),
        ], $this->priced('selling_price'), ['lost' => 'Lost']);
        $this->document('erp_sales_orders', 'Sales orders', 'SO', 'What customers ordered. Submitting one reserves its items.', [
            $customer, ['delivery_date', 'Delivery date', 'date'], $this->warehouse(), ...$this->totals(), $this->progress('Delivered %'), $this->state($orderStates),
        ], [...$this->priced('selling_price'), $this->lineWarehouse(), $this->done('delivered_qty', 'Delivered'), $this->link('quotation_id', 'Quotation', 'erp_quotations')], ['closed' => 'Closed']);
        $this->document('erp_delivery_notes', 'Delivery notes', 'DN', 'Goods sent to a customer. Submitting one takes them out of stock.', [
            $customer, $this->warehouse(), ...$this->totals(),
        ], [...$this->priced('selling_price'), $this->lineWarehouse(), $this->link('order_line_id', 'Sales order line', 'erp_sales_order_lines')]);
    }

    private function buying(): void
    {
        $supplier = ['supplier_id', 'Supplier', 'integer', ['is_required' => true, 'group_type' => 'first'] + $this->lookup('erp_suppliers', true)];

        $this->document('erp_material_requests', 'Material requests', 'MR', 'What needs to be bought.', [
            ['required_by', 'Required by', 'date'], $this->warehouse(), $this->progress('Ordered %'),
            $this->state(['Draft', 'To order', 'Partly ordered', 'Ordered', 'Closed', 'Cancelled']),
        ], [...$this->item(), $this->lineWarehouse(), $this->done('ordered_qty', 'Ordered')], ['closed' => 'Closed']);

        $request = $this->link('request_line_id', 'Material request line', 'erp_material_request_lines');
        $this->model('erp_rfq_suppliers', 'Suppliers asked', 'The suppliers of a request for quotation.', [['supplier_id', 'Supplier', 'integer', ['is_required' => true] + $this->lookup('erp_suppliers')]]);
        $this->document('erp_rfqs', 'Requests for quotation', 'RFQ', 'Asks suppliers for their prices.', [
            ['required_by', 'Required by', 'date'],
            ['suppliers', 'Suppliers', 'detail', ['is_required' => true, 'render_type' => 'multiselect', 'ref_meta_id' => $this->metas['erp_rfq_suppliers']->id]],
        ], [...$this->item(), $request]);
        $this->document('erp_supplier_quotations', 'Supplier quotations', 'SQ', 'Prices a supplier offered.', [
            $supplier, ['valid_till', 'Valid till', 'date'], ...$this->totals(), $this->state(['Draft', 'Open', 'Ordered', 'Cancelled']),
        ], [...$this->priced('buying_price'), $request]);
        $this->document('erp_purchase_orders', 'Purchase orders', 'PO', 'What we ordered from suppliers.', [
            $supplier, ['required_by', 'Required by', 'date'], $this->warehouse(), ...$this->totals(), $this->progress('Received %'),
            $this->state(['Draft', 'To receive', 'Partly received', 'Completed', 'Closed', 'Cancelled']),
        ], [...$this->priced('buying_price'), $this->lineWarehouse(), $this->done('received_qty', 'Received'), $request, $this->link('supplier_quotation_id', 'Supplier quotation', 'erp_supplier_quotations')], ['closed' => 'Closed']);
        $this->document('erp_purchase_receipts', 'Purchase receipts', 'PR', 'Goods that came in. Submitting one adds them to stock.', [
            $supplier, ['supplier_ref', "Supplier's delivery note", 'string'], $this->warehouse(), ...$this->totals(),
        ], [...$this->priced('buying_price'), $this->lineWarehouse(), $this->link('order_line_id', 'Purchase order line', 'erp_purchase_order_lines')]);
    }

    private function stockDocuments(): void
    {
        $when = fn (string $not) => ['json_config' => ['rules' => [
            ['type' => 'hide', 'when' => [['field' => 'purpose', 'op' => '=', 'value' => $not]]],
            ['type' => 'require', 'when' => [['field' => 'purpose', 'op' => '!=', 'value' => $not]]],
        ]]];
        $this->document('erp_stock_entries', 'Stock entries', 'STE', 'Goods put in, taken out or moved between warehouses.', [
            ['purpose', 'Purpose', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Receipt', 'Issue', 'Transfer'], 'Transfer')],
            ['from_warehouse_id', 'From', 'integer', $when('Receipt') + $this->lookup('erp_warehouses')],
            ['to_warehouse_id', 'To', 'integer', $when('Issue') + $this->lookup('erp_warehouses')],
            ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], [...$this->item(), ['price', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => "For a receipt: what one costs. Empty: the item's buying price."]]]);
        $this->document('erp_stock_counts', 'Stock counts', 'STC', 'Sets the balance to what was counted: opening stock, or a stocktake.', [
            $this->warehouse(), ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], [...$this->item('Counted', '0'), ['price', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'What one is worth. Empty: as it is now.']], $this->lineWarehouse()]);
    }

    /**
     * A document: its lines' model, its workflow and itself. $fields and $lines come after its number,
     * date and docstatus. $more are the statuses it can also be put in once submitted; from Closed it can be opened again.
     */
    private function document(string $code, string $name, string $prefix, string $description, array $fields, array $lines, array $more = []): void
    {
        $lineCode = $this->lines($code);
        $this->model($lineCode, "{$name}: lines", "The lines of {$name}.", $lines);

        $workflow = $this->meta("{$code}_flow", "{$name}: workflow", 'workflow', ['table_name' => $code, 'description' => 'Submit posts the document, Cancel takes back what it did.']);
        $colors = ['submitted' => 'blue', 'cancelled' => 'red'];
        foreach (['submitted' => 'Submitted'] + $more + ['cancelled' => 'Cancelled'] as $status => $label) {
            $this->statuses[$code][$status] = WfmStatus::updateOrCreate(['workflow_meta_id' => $workflow->id, 'code' => $status], ['name' => $label, 'color' => $colors[$status] ?? 'gray', 'is_locked' => true])->id;
        }
        $moves = [[null, 'submitted'], ['submitted', 'cancelled'], ...array_map(fn ($s) => ['submitted', $s], array_keys($more)), ...(isset($more['closed']) ? [['closed', 'submitted']] : [])];
        foreach ($moves as [$from, $to]) {
            WfmTransition::updateOrCreate(['workflow_meta_id' => $workflow->id, 'prev_status_id' => $from ? $this->statuses[$code][$from] : null, 'next_status_id' => $this->statuses[$code][$to]], ['is_transition' => true]);
        }

        $this->model($code, $name, $description, [
            ['doc_no', 'Number', 'string', ['is_unique' => true, 'is_label' => true, 'is_criteria' => true, 'json_config' => ['autonumber' => ['format' => "{$prefix}-{yyyy}-{seq:5}"]]]],
            ['posting_date', 'Date', 'date', ['is_required' => true, 'is_criteria' => true, 'default_value' => '{today}']],
            ['docstatus', 'Document status', 'integer', ['is_show' => false, 'expression_string' => '0']],
            ...$fields,
            ['lines', 'Lines', 'detail', ['ref_meta_id' => $this->metas[$lineCode]->id]],
        ], ['ref_meta_id' => $workflow->id, 'json_config' => ['prints' => true]]);
        MetaAction::where('grid_meta_id', $this->metas[$code]->id)->where('action', 'delete')->get()
            ->each(fn (MetaAction $a) => $a->update(['json_config' => ['when' => 'docstatus == 0'] + ($a->json_config ?? [])]));
    }

    /** A document's lines: erp_sales_orders has erp_sales_order_lines. */
    private function lines(string $document): string
    {
        return ($document === 'erp_stock_entries' ? 'erp_stock_entry' : substr($document, 0, -1)).'_lines';
    }

    private function item(string $qty = 'Quantity', string $default = '1'): array
    {
        return [
            ['item_id', 'Item', 'integer', ['is_required' => true, 'is_label' => true] + $this->lookup('erp_items')],
            ['qty', $qty, 'decimal', ['is_required' => true, 'default_value' => $default, 'min_value' => '0']],
            ['uom_id', 'Unit', 'integer', ['json_config' => ['rules' => [['type' => 'set', 'value' => '{item_id.uom_id}'], ['type' => 'disable']]]] + $this->lookup('erp_uoms')],
        ];
    }

    /** A line that costs something: $price is the item's field it starts with. */
    private function priced(string $price): array
    {
        return [
            ...$this->item(),
            ['price', 'Price', 'decimal', ['is_required' => true, 'render_type' => 'money', 'min_value' => '0', 'json_config' => ['rules' => [['type' => 'set', 'value' => "{item_id.{$price}}"]]]]],
            ['discount', 'Discount %', 'decimal', ['min_value' => '0', 'max_value' => '100']],
            ['amount', 'Amount', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(qty * price * (1 - discount / 100), 2)']],
        ];
    }

    private function totals(): array
    {
        return [
            ['net_total', 'Net total', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.amount), 2)']],
            ['tax_id', 'Tax', 'integer', ['group_type' => 'first'] + $this->lookup('erp_taxes')],
            ['tax_rate', 'Tax %', 'decimal', ['min_value' => '0', 'group_type' => 'first', 'json_config' => ['rules' => [['type' => 'set', 'value' => '{tax_id.rate}']]]]],
            ['total', 'Total', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(net_total * (1 + tax_rate / 100), 2)']],
        ];
    }

    private function warehouse(): array
    {
        return ['warehouse_id', 'Warehouse', 'integer', ['is_required' => true, 'group_type' => 'first'] + $this->lookup('erp_warehouses')];
    }

    private function lineWarehouse(): array
    {
        return ['warehouse_id', 'Warehouse', 'integer', ['description' => "Empty: the document's warehouse."] + $this->lookup('erp_warehouses')];
    }

    /** How far a document is, in the list only; posting works it out, and saving a draft starts it over. */
    private function state(array $states): array
    {
        return ['state', 'Progress', 'string', ['is_criteria' => true, 'render_type' => 'status', 'expression_string' => "'Draft'", 'json_config' => ['options' => $states, 'rules' => [['type' => 'hide']]]]];
    }

    private function progress(string $label): array
    {
        return ['progress', $label, 'decimal', ['expression_string' => '0', 'json_config' => ['rules' => [['type' => 'hide']]]]];
    }

    /** What later documents did of a line: worked out when they are posted. */
    private function done(string $field, string $label): array
    {
        return [$field, $label, 'decimal', ['json_config' => ['rules' => [['type' => 'disable']]]]];
    }

    /** The record of an earlier document a line was made from; the form carries it unseen. */
    private function link(string $field, string $label, string $code): array
    {
        return [$field, $label, 'integer', ['ref_meta_id' => $this->metas[$code]->id, 'json_config' => ['rules' => [['type' => 'hide']]]]];
    }

    private function lookup(string $code, bool $filter = false): array
    {
        return ['is_select' => true, 'ref_meta_id' => $this->metas[$code]->id, 'is_criteria' => $filter];
    }

    private function choice(array $options, string $default): array
    {
        return ['render_type' => 'select', 'default_value' => $default, 'json_config' => ['options' => $options]];
    }

    // ---- What a move does -----------------------------------------------------------------------

    /** The gets that may refuse a move, each with what people read. */
    private function checks(): void
    {
        $num = fn (string $v) => "TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST(CAST({$v} AS numeric(20, 6)) AS text)))";
        $id = 'CAST(:id AS bigint)';

        $this->check('erp_check_stock', 'Not enough in stock', <<<SQL
            SELECT i.name AS item, w.name AS warehouse, {$num('-b.actual_qty')} AS short
            FROM erp_bins b JOIN erp_items i ON i.id = b.item_id JOIN erp_warehouses w ON w.id = b.warehouse_id
            WHERE b.actual_qty < 0 AND EXISTS (SELECT 1 FROM erp_stock_ledger s
                WHERE s.voucher_type = CAST(:type AS text) AND s.voucher_id = {$id} AND s.item_id = b.item_id AND s.warehouse_id = b.warehouse_id)
            LIMIT 1
            SQL, ['id', 'type']);

        $this->check('erp_check_credit', 'Over the credit limit', <<<SQL
            SELECT c.name AS customer, {$num('c.credit_limit')} AS credit_limit, {$num('SUM(o.total * (1 - o.progress / 100))')} AS open_orders
            FROM erp_customers c JOIN erp_sales_orders o ON o.customer_id = c.id AND o.docstatus = 1
            WHERE c.credit_limit > 0 AND c.id = (SELECT customer_id FROM erp_sales_orders WHERE id = {$id})
            GROUP BY c.id, c.name, c.credit_limit HAVING SUM(o.total * (1 - o.progress / 100)) > c.credit_limit
            SQL);

        foreach (['delivery' => ['erp_delivery_notes', 'erp_sales_orders', 'customer_id', 'delivered_qty', 'customer'], 'receipt' => ['erp_purchase_receipts', 'erp_purchase_orders', 'supplier_id', 'received_qty', 'supplier']] as $name => [$doc, $order, $party, $done, $who]) {
            $this->check("erp_check_{$name}", "Fits its order: {$name}", <<<SQL
                SELECT CASE WHEN o.docstatus <> 1 THEN 'Order ' || o.doc_no || ' is not open.'
                    WHEN o.{$party} <> d.{$party} THEN 'Order ' || o.doc_no || ' is of another {$who}.'
                    WHEN s.item_id <> l.item_id THEN i.name || ' is not what order ' || o.doc_no || ' asks for.'
                    ELSE i.name || ': order ' || o.doc_no || ' has ' || {$num('s.qty')} || ', this would make it ' || {$num("s.{$done}")} || '.' END AS message
                FROM {$this->lines($doc)} l JOIN {$doc} d ON d.id = l.src_record_id JOIN {$this->lines($order)} s ON s.id = l.order_line_id
                    JOIN {$order} o ON o.id = s.src_record_id JOIN erp_items i ON i.id = l.item_id
                WHERE d.id = {$id} AND (o.docstatus <> 1 OR o.{$party} <> d.{$party} OR s.item_id <> l.item_id OR s.{$done} > s.qty)
                LIMIT 1
                SQL);
        }

        // Each document that others are made from, with the submitted ones made from it.
        $used = collect([
            ['erp_quotations', 'erp_sales_orders', 'l.quotation_id = '.$id],
            ['erp_supplier_quotations', 'erp_purchase_orders', 'l.supplier_quotation_id = '.$id],
            ['erp_sales_orders', 'erp_delivery_notes', "l.order_line_id IN (SELECT id FROM erp_sales_order_lines WHERE src_record_id = {$id})"],
            ['erp_purchase_orders', 'erp_purchase_receipts', "l.order_line_id IN (SELECT id FROM erp_purchase_order_lines WHERE src_record_id = {$id})"],
            ['erp_material_requests', 'erp_purchase_orders', "l.request_line_id IN (SELECT id FROM erp_material_request_lines WHERE src_record_id = {$id})"],
        ])->map(fn (array $u) => "SELECT d.doc_no FROM {$u[1]} d JOIN {$this->lines($u[1])} l ON l.src_record_id = d.id WHERE CAST(:type AS text) = '{$u[0]}' AND d.docstatus IN (1, 3) AND {$u[2]}");
        $this->check('erp_check_used', 'Used by a later document', "SELECT x.doc_no FROM (\n".$used->implode("\nUNION ALL\n")."\n) x LIMIT 1", ['id', 'type']);

        $empty = array_map(fn (string $doc) => "SELECT 1 AS empty WHERE CAST(:type AS text) = '{$doc}' AND NOT EXISTS (SELECT 1 FROM {$this->lines($doc)} WHERE src_record_id = {$id})", array_keys($this->statuses));
        $this->check('erp_check_lines', 'Nothing on it', implode("\nUNION ALL\n", $empty), ['id', 'type']);
        $this->check('erp_check_transfer', 'Moved to where it is', "SELECT doc_no FROM erp_stock_entries WHERE id = {$id} AND purpose = 'Transfer' AND from_warehouse_id = to_warehouse_id");
        $this->check('erp_check_count', 'Counted twice', <<<SQL
            SELECT i.name AS item FROM erp_stock_count_lines l JOIN erp_stock_counts d ON d.id = l.src_record_id JOIN erp_items i ON i.id = l.item_id
            WHERE d.id = {$id} GROUP BY i.id, i.name, COALESCE(l.warehouse_id, d.warehouse_id) HAVING COUNT(*) > 1 LIMIT 1
            SQL);
    }

    private function check(string $code, string $name, string $sql, array $params = ['id']): void
    {
        $this->query($code, "Check: {$name}", 'get', $sql, $params);
    }

    /** Each document's post, and the steps its moves run. */
    private function posts(): void
    {
        $stock = 'Not enough {item} in {warehouse}: {short} short.';
        $used = '{doc_no} was made from this. Cancel it first.';
        $where = fn (string $doc) => "WHERE id IN (SELECT x.src_record_id FROM {$this->lines($doc)} x WHERE x.id IN (%s))";
        $lineIds = fn (string $doc, string $field) => "SELECT l.{$field} FROM {$this->lines($doc)} l WHERE l.src_record_id = CAST(:id AS bigint)";
        $self = 'WHERE id = CAST(:id AS bigint)';

        $this->post('erp_quotations', [$this->offerState('erp_quotations', 'erp_sales_orders', 'quotation_id', $self, 'Lost')], ['cancelled' => [['erp_check_used', $used]]]);
        $this->post('erp_rfqs', []);
        $this->post('erp_supplier_quotations', [$this->offerState('erp_supplier_quotations', 'erp_purchase_orders', 'supplier_quotation_id', $self)], ['cancelled' => [['erp_check_used', $used]]]);

        $ordered = fn (string $ids) => [
            $this->countDone('erp_material_requests', 'ordered_qty', 'erp_purchase_orders', 'request_line_id', $ids),
        ];
        $this->post('erp_material_requests', [
            ...$ordered("SELECT id FROM erp_material_request_lines {$this->own()}"),
            $this->orderState('erp_material_requests', 'ordered_qty', ['To order', 'Partly ordered', 'Ordered'], $self),
        ], ['cancelled' => [['erp_check_used', $used]]], bins: true);

        $orderStates = ['erp_sales_orders' => ['To deliver', 'Partly delivered', 'Completed'], 'erp_purchase_orders' => ['To receive', 'Partly received', 'Completed']];
        $this->post('erp_sales_orders', [
            $this->countDone('erp_sales_orders', 'delivered_qty', 'erp_delivery_notes', 'order_line_id', "SELECT id FROM erp_sales_order_lines {$this->own()}"),
            $this->orderState('erp_sales_orders', 'delivered_qty', $orderStates['erp_sales_orders'], $self),
            $this->offerState('erp_quotations', 'erp_sales_orders', 'quotation_id', "WHERE id IN ({$lineIds('erp_sales_orders', 'quotation_id')})", 'Lost'),
        ], ['submitted' => [['erp_check_credit', '{customer} would have {open_orders} on open orders; the credit limit is {credit_limit}.']], 'cancelled' => [['erp_check_used', $used]]], bins: true);
        $this->post('erp_purchase_orders', [
            $this->countDone('erp_purchase_orders', 'received_qty', 'erp_purchase_receipts', 'order_line_id', "SELECT id FROM erp_purchase_order_lines {$this->own()}"),
            $this->orderState('erp_purchase_orders', 'received_qty', $orderStates['erp_purchase_orders'], $self),
            ...$ordered($lineIds('erp_purchase_orders', 'request_line_id')),
            $this->orderState('erp_material_requests', 'ordered_qty', ['To order', 'Partly ordered', 'Ordered'], sprintf($where('erp_material_requests'), $lineIds('erp_purchase_orders', 'request_line_id'))),
            $this->offerState('erp_supplier_quotations', 'erp_purchase_orders', 'supplier_quotation_id', "WHERE id IN ({$lineIds('erp_purchase_orders', 'supplier_quotation_id')})"),
        ], ['cancelled' => [['erp_check_used', $used]]], bins: true);

        foreach (['erp_delivery_notes' => ['erp_sales_orders', 'delivered_qty', 'erp_check_delivery'], 'erp_purchase_receipts' => ['erp_purchase_orders', 'received_qty', 'erp_check_receipt']] as $doc => [$order, $done, $check]) {
            $out = $doc === 'erp_delivery_notes';
            $links = $lineIds($doc, 'order_line_id');
            $this->post($doc, [
                $this->countDone($order, $done, $doc, 'order_line_id', $links),
                $this->orderState($order, $done, $orderStates[$order], sprintf($where($order), $links)),
            ], ['submitted' => [[$check, '{message}'], ['erp_check_stock', $stock]], 'cancelled' => [['erp_check_stock', $stock]]], moves: [
                $out ? $this->moves($doc, '-l.qty', $this->atAverage('l.qty')) : $this->moves($doc, 'l.qty', 'COALESCE(l.amount, 0)'),
            ]);
        }

        $refuse = ['submitted' => [['erp_check_transfer', 'Pick another warehouse to move the goods to.'], ['erp_check_stock', $stock]], 'cancelled' => [['erp_check_stock', $stock]]];
        // What a transfer puts in is worth what it takes out.
        $source = '(SELECT f.stock_value / NULLIF(f.actual_qty, 0) FROM erp_bins f WHERE f.item_id = l.item_id AND f.warehouse_id = d.from_warehouse_id ORDER BY f.id LIMIT 1)';
        $this->post('erp_stock_entries', [], $refuse, moves: [
            $this->moves('erp_stock_entries', '-l.qty', $this->atAverage('l.qty'), 'd.from_warehouse_id', "AND d.purpose <> 'Receipt'"),
            $this->moves('erp_stock_entries', 'l.qty', "l.qty * CASE WHEN d.purpose = 'Transfer' THEN COALESCE({$source}, i.buying_price, 0) ELSE COALESCE(l.price, i.buying_price, 0) END", 'd.to_warehouse_id', "AND d.purpose <> 'Issue'"),
        ]);
        $this->post('erp_stock_counts', [], ['submitted' => [['erp_check_count', '{item} is counted twice for the same warehouse.']], 'cancelled' => [['erp_check_stock', $stock]]], moves: [
            $this->moves('erp_stock_counts', 'l.qty - b.actual_qty', 'l.qty * COALESCE(l.price, b.stock_value / NULLIF(b.actual_qty, 0), i.buying_price, 0) - b.stock_value'),
        ]);
    }

    /**
     * A document's post (run with its id and new docstatus) and the steps of its moves.
     *
     * @param  list<string>  $links  what it changes in earlier documents and itself
     * @param  array<string, list<array{0: string, 1: string}>>  $checks  by status: a check and its message
     * @param  list<string>  $moves  selects of what it puts in and takes out (moves())
     */
    private function post(string $doc, array $links, array $checks = [], bool $bins = false, array $moves = []): void
    {
        $lines = $this->lines($doc);
        $items = "SELECT item_id FROM {$lines} WHERE src_record_id = CAST(:id AS bigint)";
        $sql = ["WITH held AS (SELECT id FROM erp_items WHERE id IN ({$items}) ORDER BY id FOR UPDATE)\nUPDATE {$doc} SET docstatus = CAST(:docstatus AS bigint) WHERE id = CAST(:id AS bigint) AND (SELECT COUNT(*) FROM held) >= 0"];

        if ($bins || $moves) {
            $places = $doc === 'erp_stock_entries' ? ["d.from_warehouse_id AND d.purpose <> 'Receipt'", "d.to_warehouse_id AND d.purpose <> 'Issue'"] : ['COALESCE(l.warehouse_id, d.warehouse_id)'];
            foreach ($places as $place) {
                $sql[] = <<<SQL
                    INSERT INTO erp_bins (item_id, warehouse_id, actual_qty, stock_value, company_id, created_at, updated_at)
                    SELECT DISTINCT l.item_id, w.id, 0, 0, d.company_id, CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
                    FROM {$lines} l JOIN {$doc} d ON d.id = l.src_record_id JOIN erp_items i ON i.id = l.item_id JOIN erp_warehouses w ON w.id = {$place}
                    WHERE d.id = CAST(:id AS bigint) AND i.is_stock_item IS NOT FALSE
                        AND NOT EXISTS (SELECT 1 FROM erp_bins b WHERE b.item_id = l.item_id AND b.warehouse_id = w.id)
                    SQL;
            }
        }
        if ($moves) {
            $all = implode("\nUNION ALL\n", $moves);
            $sql[] = <<<SQL
                INSERT INTO erp_stock_ledger (item_id, warehouse_id, posting_date, qty, rate, value, balance_qty, voucher_type, voucher_id, voucher_no, company_id, created_by, created_at, updated_at)
                SELECT x.item_id, x.warehouse_id, d.posting_date, x.qty, x.value / NULLIF(x.qty, 0), x.value,
                    b.actual_qty + SUM(x.qty) OVER (PARTITION BY x.item_id, x.warehouse_id ORDER BY x.line, x.qty),
                    '{$this->metas[$doc]->name}', d.id, d.doc_no, d.company_id, CAST(:user_id AS bigint), CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
                FROM (
                {$all}
                UNION ALL
                SELECT s.id, s.item_id, s.warehouse_id, -s.qty, -s.value FROM erp_stock_ledger s
                WHERE CAST(:docstatus AS bigint) = 2 AND s.voucher_type = '{$this->metas[$doc]->name}' AND s.voucher_id = CAST(:id AS bigint)
                ) x (line, item_id, warehouse_id, qty, value)
                JOIN erp_bins b ON b.item_id = x.item_id AND b.warehouse_id = x.warehouse_id JOIN {$doc} d ON d.id = CAST(:id AS bigint)
                WHERE x.qty <> 0 OR x.value <> 0
                SQL;
        }
        array_push($sql, ...$links);
        if ($bins || $moves) {
            $sql[] = $this->countBins($items);
        }

        $post = $this->query("{$doc}_post", "Post: {$this->metas[$doc]->name}", 'stage_query', implode(";\n\n", $sql), ['id', 'docstatus']);
        $steps = [];
        foreach ($this->statuses[$doc] as $status => $statusId) {
            $steps[] = [$statusId, $post, ['docstatus' => '='.match ($status) {
                'submitted' => 1, 'cancelled' => 2, default => 3
            }], null];
            foreach ([...($status === 'submitted' ? [['erp_check_lines', 'Add at least one line.']] : []), ...($checks[$status] ?? [])] as [$check, $message]) {
                $steps[] = [$statusId, $this->metas[$check], match ($check) {
                    'erp_check_stock' => ['type' => '='.$this->metas[$doc]->name],
                    'erp_check_used', 'erp_check_lines' => ['type' => "={$doc}"],
                    default => [],
                }, $message];
            }
        }
        MetaProcessWorkflow::where('main_process_id', $this->metas[$doc]->id)->whereIn('on_status_id', $this->statuses[$doc])->delete();
        // A row of steps for each status.
        $column = 0;
        foreach ($steps as $i => [$statusId, $process, $values, $message]) {
            $column = $statusId === ($steps[$i - 1][0] ?? null) ? $column + 1 : 0;
            $step = MetaProcessWorkflow::create(['main_process_id' => $this->metas[$doc]->id, 'process_id' => $process->id, 'order_number' => $i + 1, 'pos_x' => 420 + 300 * $column, 'pos_y' => 40 + 160 * array_search($statusId, array_values($this->statuses[$doc]), true), 'on_status_id' => $statusId, 'stop_message' => $message]);
            foreach (['id' => 'main.id'] + $values as $target => $source) {
                MetaProcessBehaviour::create(['workflow_id' => $step->id, 'source_path' => $source, 'target_path' => $target]);
            }
        }
    }

    /** One way a document's lines move stock when it is submitted: a select of line, item, warehouse, quantity and value. */
    private function moves(string $doc, string $qty, string $value, string $warehouse = 'COALESCE(l.warehouse_id, d.warehouse_id)', string $and = ''): string
    {
        return <<<SQL
            SELECT l.id, l.item_id, b.warehouse_id, {$qty}, ROUND({$value}, 6)
            FROM {$this->lines($doc)} l JOIN {$doc} d ON d.id = l.src_record_id JOIN erp_items i ON i.id = l.item_id
                JOIN erp_bins b ON b.item_id = l.item_id AND b.warehouse_id = {$warehouse}
            WHERE CAST(:docstatus AS bigint) = 1 AND d.id = CAST(:id AS bigint) {$and}
            SQL;
    }

    /** The value of goods leaving bin b: at its average. */
    private function atAverage(string $qty): string
    {
        return "-{$qty} * COALESCE(b.stock_value / NULLIF(b.actual_qty, 0), i.buying_price, 0)";
    }

    private function own(): string
    {
        return 'WHERE src_record_id = CAST(:id AS bigint)';
    }

    /** Counts again what submitted documents ($by, whose lines point here with $link) did of these lines. */
    private function countDone(string $doc, string $done, string $by, string $link, string $ids): string
    {
        return <<<SQL
            UPDATE {$this->lines($doc)} s SET {$done} = COALESCE((SELECT SUM(n.qty) FROM {$this->lines($by)} n JOIN {$by} m ON m.id = n.src_record_id WHERE m.docstatus IN (1, 3) AND n.{$link} = s.id), 0)
            WHERE s.id IN ({$ids})
            SQL;
    }

    /** An order's progress and state, by how much of its lines is done. */
    private function orderState(string $doc, string $done, array $states, string $where): string
    {
        return <<<SQL
            UPDATE {$doc} o SET progress = t.pct, state = CASE o.docstatus WHEN 2 THEN 'Cancelled' WHEN 3 THEN 'Closed'
                ELSE CASE WHEN t.pct >= 100 THEN '{$states[2]}' WHEN t.pct > 0 THEN '{$states[1]}' ELSE '{$states[0]}' END END
            FROM (SELECT src_record_id, COALESCE(ROUND(100 * SUM(LEAST(COALESCE({$done}, 0), qty)) / NULLIF(SUM(qty), 0), 2), 0) AS pct FROM {$this->lines($doc)} GROUP BY src_record_id) t
            WHERE t.src_record_id = o.id AND o.id IN (SELECT id FROM {$doc} {$where}) AND o.docstatus > 0
            SQL;
    }

    /** A quotation's state: ordered once a submitted order was made from it. */
    private function offerState(string $doc, string $order, string $link, string $where, string $third = 'Closed'): string
    {
        return <<<SQL
            UPDATE {$doc} o SET state = CASE o.docstatus WHEN 2 THEN 'Cancelled' WHEN 3 THEN '{$third}'
                ELSE CASE WHEN EXISTS (SELECT 1 FROM {$this->lines($order)} n JOIN {$order} m ON m.id = n.src_record_id WHERE m.docstatus IN (1, 3) AND n.{$link} = o.id) THEN 'Ordered' ELSE 'Open' END END
            WHERE o.id IN (SELECT id FROM {$doc} {$where}) AND o.docstatus > 0
            SQL;
    }

    /**
     * The bins of these items, counted again from the ledger and the open documents.
     * shortcut: it adds up an item's whole ledger, add to the bins instead once an item has some 100,000 moves.
     */
    private function countBins(string $items): string
    {
        $open = fn (string $doc, string $done) => "(SELECT COALESCE(SUM(GREATEST(l.qty - COALESCE(l.{$done}, 0), 0)), 0) FROM {$this->lines($doc)} l JOIN {$doc} d ON d.id = l.src_record_id WHERE d.docstatus = 1 AND l.item_id = b.item_id AND COALESCE(l.warehouse_id, d.warehouse_id) = b.warehouse_id)";

        return <<<SQL
            UPDATE erp_bins t SET actual_qty = v.qty, stock_value = v.value, valuation_rate = CASE WHEN v.qty > 0 THEN v.value / v.qty ELSE 0 END,
                reserved_qty = v.reserved, ordered_qty = v.ordered, requested_qty = v.requested, projected_qty = v.qty + v.ordered + v.requested - v.reserved, updated_at = CAST(CURRENT_TIMESTAMP AS timestamp)
            FROM (SELECT b.id,
                (SELECT COALESCE(SUM(s.qty), 0) FROM erp_stock_ledger s WHERE s.item_id = b.item_id AND s.warehouse_id = b.warehouse_id) AS qty,
                (SELECT COALESCE(SUM(s.value), 0) FROM erp_stock_ledger s WHERE s.item_id = b.item_id AND s.warehouse_id = b.warehouse_id) AS value,
                {$open('erp_sales_orders', 'delivered_qty')} AS reserved,
                {$open('erp_purchase_orders', 'received_qty')} AS ordered,
                {$open('erp_material_requests', 'ordered_qty')} AS requested
                FROM erp_bins b WHERE b.item_id IN ({$items})) v
            WHERE v.id = t.id
            SQL;
    }

    // ---- Making the next document from one ------------------------------------------------------

    /** Buttons that open the next document filled in with what is left of the picked ones. */
    private function nextDocuments(): void
    {
        $line = 'l.item_id, l.uom_id';
        $price = 'l.price, l.discount, d.tax_id, d.tax_rate';
        $left = fn (string $done) => "GREATEST(l.qty - COALESCE(l.{$done}, 0), 0) AS qty";
        $still = fn (string $done) => "AND l.qty > COALESCE(l.{$done}, 0)";
        $at = 'COALESCE(l.warehouse_id, d.warehouse_id) AS warehouse_id';

        $this->next('erp_quotations', 'erp_sales_orders', 'Sales order', "d.customer_id, {$line}, l.qty, {$price}, d.id AS quotation_id");
        $this->next('erp_sales_orders', 'erp_delivery_notes', 'Delivery note', "d.customer_id, {$at}, {$line}, {$left('delivered_qty')}, {$price}, l.id AS order_line_id", $still('delivered_qty'));
        $this->next('erp_material_requests', 'erp_rfqs', 'Request for quotation', "d.required_by, {$line}, {$left('ordered_qty')}, l.id AS request_line_id", $still('ordered_qty'));
        $this->next('erp_material_requests', 'erp_purchase_orders', 'Purchase order', "d.required_by, {$at}, {$line}, {$left('ordered_qty')}, (SELECT buying_price FROM erp_items WHERE id = l.item_id) AS price, l.id AS request_line_id", $still('ordered_qty'));
        $this->next('erp_rfqs', 'erp_supplier_quotations', 'Supplier quotation', "{$line}, l.qty, l.request_line_id");
        $this->next('erp_supplier_quotations', 'erp_purchase_orders', 'Purchase order', "d.supplier_id, {$line}, l.qty, {$price}, l.request_line_id, d.id AS supplier_quotation_id");
        $this->next('erp_purchase_orders', 'erp_purchase_receipts', 'Purchase receipt', "d.supplier_id, {$at}, {$line}, {$left('received_qty')}, {$price}, l.id AS order_line_id", $still('received_qty'));

        $reorder = $this->meta('erp_reorder', 'Items to reorder', 'datagrid', [
            'description' => 'Items a warehouse is expected to run low on. Tick some and press Material request.',
            'query_string' => <<<'SQL'
                SELECT b.id, b.item_id, i.name AS item, i.uom_id, b.warehouse_id, w.name AS warehouse, b.actual_qty, b.projected_qty, i.reorder_level, GREATEST(COALESCE(i.reorder_qty, 0), i.reorder_level - b.projected_qty) AS qty
                FROM erp_bins b JOIN erp_items i ON i.id = b.item_id JOIN erp_warehouses w ON w.id = b.warehouse_id
                WHERE b.projected_qty < i.reorder_level AND (b.company_id IS NULL OR b.company_id = CAST(:current_company_id AS bigint))
                SQL,
        ]);
        $this->params($reorder, [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['item', 'Item', 'string', ['is_label' => true, 'is_criteria' => true]], ['warehouse', 'Warehouse', 'string', ['is_criteria' => true]],
            ['actual_qty', 'In stock', 'decimal'], ['projected_qty', 'Projected', 'decimal'], ['reorder_level', 'Reorder level', 'decimal'], ['qty', 'To order', 'decimal'],
            ['item_id', 'Item ID', 'integer', ['is_show' => false]], ['warehouse_id', 'Warehouse ID', 'integer', ['is_show' => false]], ['uom_id', 'Unit ID', 'integer', ['is_show' => false]],
        ]);
        $this->button($reorder, 'erp_material_requests', 'Material request');
    }

    private function next(string $from, string $to, string $label, string $columns, string $and = ''): void
    {
        $get = $this->query(substr($from, 0, -1).'_to_'.substr($to, 4), "{$this->metas[$from]->name} to {$this->metas[$to]->name}", 'get',
            "SELECT {$columns}\nFROM {$from} d JOIN {$this->lines($from)} l ON l.src_record_id = d.id\nWHERE d.id = CAST(:id AS bigint) AND d.docstatus = 1 {$and}\nORDER BY l.id", ['id']);
        $this->button($this->metas[$from], $to, $label, $get, 'docstatus == 1');
    }

    private function button(Meta $grid, string $to, string $label, ?Meta $get = null, ?string $when = null): void
    {
        MetaAction::updateOrCreate(['grid_meta_id' => $grid->id, 'action' => 'consolidate', 'form_meta_id' => $this->metas[$to]->id], [
            'label' => $label, 'icon_cls' => 'file', 'get_meta_id' => $get?->id, 'needs_row' => true, 'show_in_toolbar' => true, 'show_in_row' => false, 'order_number' => 10,
            'json_config' => array_filter(['params' => ['id' => 'id'], 'when' => $when]),
        ]);
    }

    // ---- Dashboards, apps and starting records --------------------------------------------------

    private function dashboards(): void
    {
        $submitted = ['column' => 'docstatus', 'op' => '=', 'value' => '1'];
        $sum = fn (string $column, string $label) => ['measures' => [['agg' => 'sum', 'column' => $column, 'label' => $label]]];
        $count = fn (string $label) => ['measures' => [['agg' => 'count', 'label' => $label]]];
        $by = fn (string $column, string $code) => ['x' => $column, 'x_lookup' => ['meta_id' => $this->metas[$code]->id, 'label_field' => 'name']];
        $dated = ['date_field' => 'posting_date'];
        $money = ['format' => 'money'];
        $kpi = ['type' => 'kpi'];

        foreach (['selling' => ['Selling', 'erp_sales_orders', 'customer_id', 'erp_customers', 'To deliver', 'Sales'], 'buying' => ['Buying', 'erp_purchase_orders', 'supplier_id', 'erp_suppliers', 'To receive', 'Purchases']] as $key => [$name, $table, $party, $parties, $waiting, $label]) {
            $this->dashboard("erp_{$key}_overview", "{$name} overview", [
                ['total', $label, $table, $kpi + $sum('total', $label) + ['filters' => [$submitted]] + $dated + $money, 4, 1],
                ['orders', 'Orders', $table, $kpi + $count('Orders') + ['filters' => [$submitted]] + $dated, 4, 1],
                ['waiting', $waiting, $table, $kpi + $count($waiting) + ['filters' => [$submitted, ['column' => 'progress', 'op' => '<', 'value' => '100']]], 4, 1],
                ['by_month', "{$label} by month", $table, ['type' => 'column', 'x' => 'posting_date', 'bucket' => 'month'] + $sum('total', $label) + ['filters' => [$submitted]] + $dated + $money, 8, 2],
                ['by_state', 'Orders by progress', $table, ['type' => 'donut', 'x' => 'state'] + $count('Orders'), 4, 2],
                ['by_party', "{$label} by {$parties}", $table, ['type' => 'bar'] + $by($party, $parties) + $sum('total', $label) + ['filters' => [$submitted], 'limit' => 10] + $dated + $money, 12, 2],
            ]);
        }
        $this->dashboard('erp_stock_overview', 'Stock overview', [
            ['value', 'Stock value', 'erp_bins', $kpi + $sum('stock_value', 'Stock value') + $money, 6, 1],
            ['kinds', 'Items in stock', 'erp_bins', $kpi + $count('Items in stock') + ['filters' => [['column' => 'actual_qty', 'op' => '>', 'value' => '0']]], 6, 1],
            ['by_warehouse', 'Value by warehouse', 'erp_bins', ['type' => 'donut'] + $by('warehouse_id', 'erp_warehouses') + $sum('stock_value', 'Value') + $money, 6, 2],
            ['by_item', 'Value by item', 'erp_bins', ['type' => 'bar'] + $by('item_id', 'erp_items') + $sum('stock_value', 'Value') + ['limit' => 10] + $money, 6, 2],
        ]);
    }

    /** @param  list<array{0: string, 1: string, 2: string, 3: array, 4: int, 5: int}>  $charts  key, name, table, settings, width, height */
    private function dashboard(string $code, string $name, array $charts): void
    {
        $dashboard = $this->meta($code, $name, 'dashboard');
        $this->params($dashboard, array_map(fn (array $c) => [$c[0], null, 'chart', [
            'ref_meta_id' => $this->meta("{$code}_{$c[0]}", str_replace(['erp_customers', 'erp_suppliers'], ['customer', 'supplier'], $c[1]), 'chart', ['table_name' => $c[2], 'json_config' => $c[3]])->id,
            'json_config' => ['w' => $c[4], 'h' => $c[5]],
        ]], $charts));
    }

    private function apps(): void
    {
        $this->app('erp_selling', 'Selling', 'Quotations, sales orders and deliveries.', [
            'erp_selling_overview' => 'chart', 'erp_quotations' => 'file', 'erp_sales_orders' => 'cart', 'erp_delivery_notes' => 'package', 'erp_customers' => 'users',
        ], ['erp_items', 'erp_customer_groups', 'erp_territories', 'erp_taxes']);
        $this->app('erp_buying', 'Buying', 'Requests, purchase orders and receipts.', [
            'erp_buying_overview' => 'chart', 'erp_material_requests' => 'clipboard', 'erp_rfqs' => 'mail', 'erp_supplier_quotations' => 'file', 'erp_purchase_orders' => 'cart', 'erp_purchase_receipts' => 'package', 'erp_reorder' => 'bell', 'erp_suppliers' => 'users',
        ], ['erp_items', 'erp_supplier_groups', 'erp_taxes']);
        $this->app('erp_stock', 'Stock', 'What is in each warehouse, and every movement.', [
            'erp_stock_overview' => 'chart', 'erp_bins' => 'boxes', 'erp_stock_ledger' => 'book', 'erp_stock_entries' => 'truck', 'erp_stock_counts' => 'clipboard', 'erp_delivery_notes' => 'package', 'erp_purchase_receipts' => 'package', 'erp_reorder' => 'bell',
        ], ['erp_items', 'erp_item_groups', 'erp_brands', 'erp_uoms', 'erp_warehouses']);
    }

    private function app(string $code, string $name, string $description, array $menu, array $setup): void
    {
        $app = $this->meta($code, $name, 'app', ['description' => $description]);
        $entry = fn (string $target, string $icon) => [$target, str_ends_with($target, '_overview') ? 'Overview' : $this->metas[$target]->name, 'string', ['icon_cls' => $icon, 'ref_meta_id' => $this->metas[$target]->id]];
        $this->params($app, [...array_map($entry, array_keys($menu), $menu), ['setup', 'Setup', 'string', ['icon_cls' => 'settings']]]);
        $group = MetaParam::where('main_meta_id', $app->id)->where('field_path', 'setup')->value('id');
        $this->params($app, array_map(fn (string $target) => $entry($target, 'folder'), $setup), $group);
    }

    private function startingRecords(): void
    {
        $tree = ['erp_item_groups' => ['All item groups', 'Products', 'Raw material', 'Services', 'Consumable'], 'erp_customer_groups' => ['All customer groups', 'Commercial', 'Individual', 'Government'], 'erp_territories' => ['All territories', 'Mongolia', 'Rest of the world'], 'erp_supplier_groups' => ['All supplier groups', 'Local', 'Services', 'Raw material'], 'erp_warehouses' => ['All warehouses', 'Stores', 'Finished goods', 'Goods in transit']];
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ($tree as $table => $names) {
            if (DB::table($table)->doesntExist()) {
                $root = DB::table($table)->insertGetId(['name' => array_shift($names)] + $now);
                DB::table($table)->insert(array_map(fn (string $name) => ['name' => $name, 'parent_id' => $root] + $now, $names));
            }
        }
        if (DB::table('erp_uoms')->doesntExist()) {
            DB::table('erp_uoms')->insert(array_map(fn (string $name) => ['name' => $name] + $now, ['Pcs', 'Box', 'Kg', 'Litre', 'Metre', 'Hour']));
        }
    }

    // ---- Metas ----------------------------------------------------------------------------------

    /** A model with its table; $buttons false: one only posting writes to. */
    private function model(string $code, string $name, ?string $description, array $params, array $more = [], bool $buttons = true): void
    {
        $meta = $this->meta($code, $name, 'model', ['description' => $description] + $more);
        $this->params($meta, $params);
        Structure::apply($meta->fresh(), false, null);
        if (! $buttons) {
            MetaAction::where('grid_meta_id', $meta->id)->delete();
        }
    }

    private function query(string $code, string $name, string $type, string $sql, array $params): Meta
    {
        $meta = $this->meta($code, $name, $type, ['query_string' => $sql]);
        $this->params($meta, array_map(fn (string $p) => [$p, $p, $p === 'type' ? 'string' : 'integer', ['is_required' => true]], $params));

        return $meta;
    }

    private function meta(string $code, string $name, string $type, array $more = []): Meta
    {
        return $this->metas[$code] = Meta::updateOrCreate(['code' => $code], ['name' => $name, 'type_id' => $this->types[$type], 'is_active' => true] + $more);
    }

    /** @param  list<array{0: string, 1: string|null, 2: string, 3?: array}>  $params  field, label, type, settings */
    private function params(Meta $meta, array $params, ?int $parentId = null): void
    {
        foreach ($params as $i => $param) {
            MetaParam::updateOrCreate(['main_meta_id' => $meta->id, 'field_path' => $param[0], 'parent_id' => $parentId],
                ($param[3] ?? []) + ['param_name' => $param[0], 'label_name' => $param[1], 'data_type' => $param[2], 'order_number' => $i + 1, 'is_show' => true]);
        }
    }
}
