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
 * CRM, Selling, Buying, Stock, Accounts, Assets, Manufacturing, Projects, Support and Setup, working the way ERPNext's do, built from model metas only (needs PostgreSQL):
 *
 *   Lead -> Customer, Opportunity -> Quotation -> Sales order -> Delivery note -> Sales invoice -> Payment
 *   Material request -> Request for quotation -> Supplier quotation -> Purchase order -> Purchase receipt -> Purchase invoice -> Payment
 *   Bill of materials -> Work order -> Stock entry (manufacture), Job card
 *   Purchase invoice -> Asset -> Depreciation (monthly), Movement, Disposal -> Sales invoice
 *   Project -> Task, Timesheet -> Sales invoice
 *   Stock entry (receipt, issue, transfer), Stock count, Journal entry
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
 * Invoices, payments, journal entries and every document that moves stock post to erp_gl_entries the
 * same way: never changed, cancelling adds the opposite. Accounts are found by what they are used for
 * (erp_accounts.account_type), and erp_check_ledger refuses a post that doesn't fit them.
 *
 * Run on its own (php artisan db:seed --class=ErpSeeder): DatabaseSeeder turns off the model events it needs.
 * Idempotent: metas are matched by code and params by field, and what people added stays. The starting
 * units, groups, warehouses and accounts are only added to empty tables. No permission rows: admins only until
 * roles are given.
 */
class ErpSeeder extends Seeder
{
    /** What an account can be used for; posting finds its accounts by these (glAccount). */
    private const ACCOUNT_TYPES = ['Receivable', 'Payable', 'Bank', 'Cash', 'Stock', 'Stock received but not billed', 'Tax', 'Sales', 'Purchases', 'Cost of goods sold', 'Stock adjustment', 'Production cost', 'Opening', 'Fixed asset', 'Accumulated depreciation', 'Depreciation', 'Asset purchases', 'Asset disposal'];

    /** The accounts a new chart starts with: number, name, kind, and what it is used for (false: a group). */
    private const CHART = [
        ['1000', 'Assets', 'Asset', false],
        ['1100', 'Money', 'Asset', false], ['1110', 'Cash on hand', 'Asset', 'Cash'], ['1120', 'Bank account', 'Asset', 'Bank'],
        ['1200', 'Receivables', 'Asset', false], ['1210', 'Owed by customers', 'Asset', 'Receivable'],
        ['1300', 'Inventory', 'Asset', false], ['1310', 'Goods in warehouses', 'Asset', 'Stock'],
        ['1500', 'Fixed assets', 'Asset', false], ['1510', 'Equipment', 'Asset', 'Fixed asset'], ['1520', 'Depreciation so far', 'Asset', 'Accumulated depreciation'], ['1590', 'Assets bought, not registered', 'Asset', 'Asset purchases'],
        ['2000', 'Liabilities', 'Liability', false],
        ['2100', 'Payables', 'Liability', false], ['2110', 'Owed to suppliers', 'Liability', 'Payable'], ['2120', 'Received, not billed', 'Liability', 'Stock received but not billed'],
        ['2200', 'Taxes', 'Liability', false], ['2210', 'VAT', 'Liability', 'Tax'],
        ['2300', 'Loans', 'Liability', null], ['2400', 'Salaries to pay', 'Liability', null],
        ['3000', 'Equity', 'Equity', false], ['3100', 'Capital', 'Equity', null], ['3200', 'Retained earnings', 'Equity', null], ['3300', 'Opening balances', 'Equity', 'Opening'],
        ['4000', 'Income', 'Income', false], ['4100', 'Sales income', 'Income', 'Sales'], ['4200', 'Service income', 'Income', null], ['4800', 'Gain or loss on assets', 'Income', 'Asset disposal'], ['4900', 'Other income', 'Income', null],
        ['5000', 'Direct costs', 'Expense', false], ['5100', 'Cost of goods sold', 'Expense', 'Cost of goods sold'], ['5200', 'Stock differences', 'Expense', 'Stock adjustment'], ['5300', 'Production costs put into goods', 'Expense', 'Production cost'],
        ['6000', 'Running costs', 'Expense', false], ['6100', 'Purchases and services', 'Expense', 'Purchases'], ['6200', 'Salaries', 'Expense', null], ['6300', 'Rent', 'Expense', null], ['6400', 'Utilities', 'Expense', null],
        ['6500', 'Marketing', 'Expense', null], ['6600', 'Travel', 'Expense', null], ['6700', 'Depreciation', 'Expense', 'Depreciation'], ['6800', 'Bank charges', 'Expense', null], ['6900', 'Other costs', 'Expense', null],
    ];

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
        $this->accounts();
        $this->projects();
        $this->stock();
        $this->crm();
        $this->selling();
        $this->buying();
        $this->manufacturing();
        $this->stockDocuments();
        $this->timesheets();
        $this->assets();
        $this->invoices();
        $this->support();

        DB::transaction(function () {
            $this->checks();
            $this->posts();
            $this->nextDocuments();
            $this->reports();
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
        foreach (['erp_branches' => 'Branches', 'erp_designations' => 'Designations'] as $code => $label) {
            $this->model($code, $label, null, [$name]);
        }
        foreach (['erp_item_groups' => 'Item groups', 'erp_customer_groups' => 'Customer groups', 'erp_territories' => 'Territories', 'erp_supplier_groups' => 'Supplier groups', 'erp_departments' => 'Departments', 'erp_warehouses' => 'Warehouses'] as $code => $label) {
            // Made first, so it can look itself up.
            $this->meta($code, $label, 'model');
            $this->model($code, $label, $code === 'erp_warehouses' ? 'Where stock is kept, one inside another.' : null, [$name, $tree($code)]);
        }

        $this->meta('erp_employees', 'Employees', 'model');
        $this->model('erp_employees', 'Employees', 'Who works here.', [
            ['name', 'Name', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['employee_no', 'Employee number', 'string', ['is_unique' => true, 'json_config' => ['autonumber' => ['format' => 'EMP-{seq:4}']]]],
            ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Active', 'Inactive', 'Left'], 'Active')],
            ['department_id', 'Department', 'integer', $this->lookup('erp_departments', true)],
            ['designation_id', 'Designation', 'integer', $this->lookup('erp_designations')],
            ['branch_id', 'Branch', 'integer', $this->lookup('erp_branches', true)],
            ['reports_to_id', 'Reports to', 'integer', $this->lookup('erp_employees')],
            ['joined_on', 'Joined on', 'date'], ['left_on', 'Left on', 'date'],
            ...$contact,
        ]);
        $this->meta('erp_sales_persons', 'Sales persons', 'model');
        $this->model('erp_sales_persons', 'Sales persons', 'Who sells, one team inside another.', [$name, $tree('erp_sales_persons'), ['employee_id', 'Employee', 'integer', $this->lookup('erp_employees')]]);
        $this->model('erp_terms', 'Terms and conditions', 'Texts a document can carry.', [$name, ['terms', 'Terms', 'text', ['is_required' => true, 'render_type' => 'textarea']]]);

        $this->model('erp_items', 'Items', 'What is bought, kept and sold.', [
            ['code', 'Item code', 'string', ['is_required' => true, 'is_unique' => true, 'is_criteria' => true]],
            ['name', 'Name', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['item_group_id', 'Group', 'integer', $this->lookup('erp_item_groups', true)],
            ['brand_id', 'Brand', 'integer', $this->lookup('erp_brands')],
            ['uom_id', 'Unit', 'integer', ['is_required' => true] + $this->lookup('erp_uoms')],
            ['is_stock_item', 'Kept in stock', 'boolean', ['default_value' => '1', 'json_config' => ['rules' => [['type' => 'set', 'when' => [['field' => 'is_fixed_asset', 'op' => '=', 'value' => 'true']], 'value' => 'false']]], 'description' => 'Off for services: they are sold and bought without a stock balance.']],
            ['is_fixed_asset', 'Fixed asset', 'boolean', ['default_value' => '0', 'description' => 'Bought to be used, not sold. Register what you buy in Assets, from its purchase invoice.']],
            ['selling_price', 'Selling price', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['buying_price', 'Buying price', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['reorder_level', 'Reorder level', 'decimal', ['min_value' => '0', 'description' => 'The item is listed in Items to reorder when a warehouse is expected to hold less than this.']],
            ['reorder_qty', 'Reorder quantity', 'decimal', ['min_value' => '0']],
            ['description', 'Description', 'text', ['render_type' => 'textarea']],
        ]);
        $this->meta('erp_leads', 'Leads', 'model');
        $this->model('erp_customers', 'Customers', 'Who we sell to.', [
            $name, $this->link('lead_id', 'Lead', 'erp_leads'),
            ['customer_type', 'Type', 'string', ['is_required' => true] + $this->choice(['Company', 'Individual'], 'Company')],
            ['customer_group_id', 'Group', 'integer', $this->lookup('erp_customer_groups', true)],
            ['territory_id', 'Territory', 'integer', $this->lookup('erp_territories', true)],
            ['tax_no', 'Tax number', 'string'],
            ['sales_person_id', 'Sales person', 'integer', $this->lookup('erp_sales_persons')],
            ['credit_limit', 'Credit limit', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'How much the customer may owe, with the orders not invoiced yet. Empty: no limit.']],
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

    /** The chart of accounts, what sorts what is posted to it, and the general ledger, which only posting writes. */
    private function accounts(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $this->meta('erp_accounts', 'Chart of accounts', 'model');
        $this->model('erp_accounts', 'Chart of accounts', 'Every account, one inside another.', [
            ['number', 'Number', 'string', ['is_criteria' => true]], $name,
            ['parent_id', 'Under', 'integer', ['is_parent' => true] + $this->lookup('erp_accounts')],
            ['root_type', 'Kind', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Asset', 'Liability', 'Equity', 'Income', 'Expense'], 'Asset')],
            ['account_type', 'Used for', 'string', ['is_criteria' => true, 'render_type' => 'select', 'description' => 'Documents post to the first account used for each thing. Bank and Cash accounts are those payments can use.', 'json_config' => ['options' => self::ACCOUNT_TYPES]]],
            ['is_group', 'Group', 'boolean', ['default_value' => '0', 'description' => 'Holds other accounts; nothing is posted to it.']],
        ], ['json_config' => ['sort' => [['field' => 'number', 'dir' => 'asc']]]]);
        $this->meta('erp_cost_centers', 'Cost centers', 'model');
        $this->model('erp_cost_centers', 'Cost centers', 'Parts of the business whose income and costs are followed apart.', [$name, ['parent_id', 'Under', 'integer', ['is_parent' => true] + $this->lookup('erp_cost_centers')]]);
        $this->model('erp_taxes', 'Taxes', 'Tax rates a document can add to its total.', [
            $name, ['rate', 'Rate %', 'decimal', ['is_required' => true, 'min_value' => '0']],
            ['account_id', 'Account', 'integer', ['description' => 'Empty: the account used for Tax.'] + $this->account()],
        ]);
        $this->model('erp_payment_modes', 'Modes of payment', 'Cash, bank transfer, card…', [$name, ['account_id', 'Account', 'integer', ['is_required' => true] + $this->account()]]);
        $this->model('erp_fiscal_years', 'Fiscal years', 'Nothing can be posted or cancelled in a closed one.', [
            $name, ['from_date', 'From', 'date', ['is_required' => true]], ['to_date', 'To', 'date', ['is_required' => true]],
            ['is_closed', 'Closed', 'boolean', ['default_value' => '0']],
        ]);
    }

    private function projects(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $dates = [['start_date', 'Starts', 'date'], ['end_date', 'Ends', 'date']];
        $gantt = fn (string $group) => ['json_config' => ['views' => ['gantt', 'calendar'],
            'view_gantt' => ['start_field' => 'start_date', 'end_field' => 'end_date', 'title_field' => 'name', 'group_field' => $group],
            'view_calendar' => ['start_field' => 'start_date', 'end_field' => 'end_date', 'title_field' => 'name']]];

        $this->model('erp_project_types', 'Project types', null, [$name]);
        $this->model('erp_projects', 'Projects', 'Work with a start and an end, for a customer or for ourselves.', [
            $name,
            ['project_type_id', 'Type', 'integer', $this->lookup('erp_project_types', true)],
            ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Open', 'On hold', 'Completed', 'Cancelled'], 'Open')],
            ['priority', 'Priority', 'string', $this->choice(['Low', 'Medium', 'High'], 'Medium')],
            ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)],
            ['manager_id', 'Manager', 'integer', $this->lookup('erp_employees')],
            ...$dates,
            ['estimated_cost', 'Estimated cost', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['description', 'Description', 'text', ['render_type' => 'textarea']],
        ], $gantt('status'));
        $this->meta('erp_tasks', 'Tasks', 'model');
        $this->model('erp_tasks', 'Tasks', 'What a project is made of.', [
            ['name', 'Task', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['project_id', 'Project', 'integer', $this->lookup('erp_projects', true)],
            ['parent_id', 'Under', 'integer', ['is_parent' => true, 'json_config' => ['rules' => [['type' => 'filter', 'field' => 'project_id', 'value' => '{project_id}']]]] + $this->lookup('erp_tasks')],
            ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Open', 'Working', 'Pending review', 'Completed', 'Cancelled'], 'Open')],
            ['priority', 'Priority', 'string', ['is_criteria' => true] + $this->choice(['Low', 'Medium', 'High', 'Urgent'], 'Medium')],
            ['employee_id', 'Assigned to', 'integer', $this->lookup('erp_employees', true)],
            ...$dates,
            ['expected_hours', 'Expected hours', 'decimal', ['min_value' => '0']],
            ['progress', 'Progress %', 'decimal', ['min_value' => '0', 'max_value' => '100', 'description' => 'A completed task counts as 100.']],
            ['weight', 'Weight', 'decimal', ['default_value' => '1', 'min_value' => '0', 'description' => "How much the task counts in its project's progress."]],
            ['description', 'Description', 'text', ['render_type' => 'textarea']],
        ], $gantt('project_id'));
        $this->model('erp_activity_types', 'Activity types', 'What time is spent on, and what an hour costs and is sold for.', [
            $name,
            ['cost_rate', 'Cost per hour', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['bill_rate', 'Price per hour', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['item_id', 'Invoiced as', 'integer', ['description' => 'The item its hours are invoiced as. Make it one not kept in stock.'] + $this->lookup('erp_items')],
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
        $this->model('erp_gl_entries', 'Ledger entries', 'Every posting to an account, written when a document is submitted or cancelled.', [
            ['posting_date', 'Date', 'date', ['is_required' => true, 'is_criteria' => true]],
            ['account_id', 'Account', 'integer', $this->lookup('erp_accounts', true)],
            ['debit', 'Debit', 'decimal', ['render_type' => 'money']], ['credit', 'Credit', 'decimal', ['render_type' => 'money']],
            ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)], ['supplier_id', 'Supplier', 'integer', $this->lookup('erp_suppliers', true)],
            ['cost_center_id', 'Cost center', 'integer', $this->lookup('erp_cost_centers', true)], ['project_id', 'Project', 'integer', $this->lookup('erp_projects', true)],
            ['remarks', 'Remarks', 'string'],
            ['voucher_type', 'Document', 'string', ['is_criteria' => true]], ['voucher_no', 'Number', 'string', ['is_criteria' => true, 'is_label' => true]],
            ['voucher_id', 'Document ID', 'integer', ['is_show' => false]],
        ], buttons: false);
        $this->model('erp_bins', 'Stock balance', 'What each warehouse has of each item, and what is on its way in and out.', [
            $item, $warehouse,
            ['actual_qty', 'In stock', 'decimal'],
            ['reserved_qty', 'Reserved', 'decimal', ['description' => 'Ordered by customers and not delivered yet.']],
            ['ordered_qty', 'On order', 'decimal', ['description' => 'Ordered from suppliers and not received yet.']],
            ['requested_qty', 'Requested', 'decimal', ['description' => 'On material requests and not ordered yet.']],
            ['planned_qty', 'Being made', 'decimal', ['description' => 'On work orders and not made yet.']],
            ['reserved_production_qty', 'For production', 'decimal', ['description' => 'Materials that open work orders still need.']],
            ['projected_qty', 'Projected', 'decimal', ['description' => 'In stock + on order + requested + being made - reserved - for production.']],
            ['valuation_rate', 'Average cost', 'decimal', ['render_type' => 'money']], ['stock_value', 'Value', 'decimal', ['render_type' => 'money']],
        ], buttons: false);
    }

    /** Who may become a customer, and what they may buy. */
    private function crm(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $from = [['source_id', 'Source', 'integer', ['group_type' => 'first']], ['campaign_id', 'Campaign', 'integer', ['group_type' => 'first']]];
        $person = ['sales_person_id', 'Sales person', 'integer', ['group_type' => 'first'] + $this->lookup('erp_sales_persons', true)];
        $calendar = fn (string $start, string $title, ?string $end = null) => ['json_config' => ['views' => ['calendar'], 'view_calendar' => array_filter(['start_field' => $start, 'end_field' => $end, 'title_field' => $title])]];

        $this->model('erp_lead_sources', 'Lead sources', 'Where leads come from.', [$name]);
        $this->model('erp_campaigns', 'Campaigns', 'What we do to find customers.', [$name, ['start_date', 'Starts', 'date'], ['end_date', 'Ends', 'date'], ['cost', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0']], ['description', 'Description', 'text', ['render_type' => 'textarea']]]);
        $this->model('erp_sales_stages', 'Sales stages', 'How far a sale is, and how likely.', [$name, ['probability', 'Probability %', 'decimal', ['is_required' => true, 'min_value' => '0', 'max_value' => '100']]]);
        $this->model('erp_lost_reasons', 'Lost reasons', 'Why sales are lost.', [$name]);
        $from[0][3] += $this->lookup('erp_lead_sources', true);
        $from[1][3] += $this->lookup('erp_campaigns', true);

        $this->model('erp_crm_notes', 'Contact log', 'What was said to a lead, on an opportunity or an issue.', [
            ['noted_on', 'Date', 'date', ['is_required' => true, 'default_value' => '{today}']],
            ['kind', 'Kind', 'string', $this->choice(['Call', 'Meeting', 'Email', 'Note'], 'Call')],
            ['note', 'Note', 'string', ['is_required' => true, 'is_label' => true]],
        ]);
        $log = $this->contactLog();

        $this->model('erp_leads', 'Leads', 'People and companies who may buy.', [
            ['name', 'Name', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['company_name', 'Company', 'string', ['is_criteria' => true]], ['job_title', 'Job title', 'string'],
            ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['New', 'Contacted', 'Interested', 'Opportunity', 'Converted', 'Do not contact'], 'New')],
            ['email', 'Email', 'string', ['is_criteria' => true]], ['phone', 'Phone', 'string', ['is_criteria' => true]], ['address', 'Address', 'text', ['render_type' => 'textarea']],
            ['territory_id', 'Territory', 'integer', $this->lookup('erp_territories', true)],
            ...$from, $person,
            ['next_contact', 'Next contact', 'date'],
            ['customer_id', 'Customer', 'integer', ['json_config' => ['rules' => [['type' => 'disable']]], 'description' => 'Filled in when the lead is made a customer.'] + $this->lookup('erp_customers')],
            $log,
        ], $calendar('next_contact', 'name'));

        $this->model('erp_opportunity_lines', 'Opportunities: lines', 'The lines of Opportunities.', $this->priced('selling_price'));
        $lost = [['field' => 'status', 'op' => '=', 'value' => 'Lost']];
        $this->model('erp_opportunities', 'Opportunities', 'Sales that may happen.', [
            ['doc_no', 'Number', 'string', ['is_unique' => true, 'is_label' => true, 'is_criteria' => true, 'json_config' => ['autonumber' => ['format' => 'OPP-{yyyy}-{seq:5}']]]],
            ['posting_date', 'Date', 'date', ['is_required' => true, 'default_value' => '{today}']],
            ['title', 'About', 'string', ['is_required' => true, 'is_criteria' => true]],
            ['lead_id', 'Lead', 'integer', ['group_type' => 'first'] + $this->lookup('erp_leads', true)],
            ['customer_id', 'Customer', 'integer', ['group_type' => 'first', 'json_config' => ['rules' => [['type' => 'require', 'when' => [['field' => 'lead_id', 'op' => 'empty']]], ['type' => 'set', 'when' => [['field' => 'lead_id', 'op' => 'not_empty']], 'value' => '{lead_id.customer_id}']]]] + $this->lookup('erp_customers', true)],
            ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true, 'description' => 'Submitting a quotation or a sales order made from it moves this on.'] + $this->choice(['Open', 'Quotation', 'Converted', 'Lost', 'Closed'], 'Open')],
            ['lost_reason_id', 'Lost because', 'integer', ['json_config' => ['rules' => [['type' => 'show', 'when' => $lost], ['type' => 'require', 'when' => $lost]]]] + $this->lookup('erp_lost_reasons')],
            ['stage_id', 'Stage', 'integer', $this->lookup('erp_sales_stages', true)],
            ['probability', 'Probability %', 'decimal', ['min_value' => '0', 'max_value' => '100', 'json_config' => ['rules' => [['type' => 'set', 'value' => '{stage_id.probability}']]]]],
            ['closing_date', 'Expected on', 'date'],
            ...$from, $person,
            ['next_contact', 'Next contact', 'date'],
            ['estimate', 'Estimated amount', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'Fill this in, or leave it empty and add lines.']],
            ['total', 'Amount', 'decimal', ['render_type' => 'money', 'expression_string' => 'if(estimate > 0, estimate, round(sum(lines.amount), 2))']],
            ['weighted', 'Likely amount', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(total * probability / 100, 2)', 'description' => 'The amount times its probability.']],
            ['lines', 'Lines', 'detail', ['ref_meta_id' => $this->metas['erp_opportunity_lines']->id, 'json_config' => ['rules' => [['type' => 'hide', 'when' => [['field' => 'estimate', 'op' => 'not_empty']]]]]]],
            $log,
        ], $calendar('next_contact', 'title'));

        $this->model('erp_appointments', 'Appointments', 'Meetings with leads and customers.', [
            ['subject', 'Subject', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['starts_at', 'Starts', 'datetime', ['is_required' => true]], ['ends_at', 'Ends', 'datetime'],
            ['status', 'Status', 'string', ['is_criteria' => true] + $this->choice(['Open', 'Done', 'Cancelled'], 'Open')],
            ['lead_id', 'Lead', 'integer', ['group_type' => 'first'] + $this->lookup('erp_leads', true)], ['customer_id', 'Customer', 'integer', ['group_type' => 'first'] + $this->lookup('erp_customers', true)],
            $person, ['place', 'Place', 'string'], ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], $calendar('starts_at', 'subject', 'ends_at'));
        $this->model('erp_contract_lines', 'Contracts: conditions', 'What a contract asks for.', [['requirement', 'Condition', 'string', ['is_required' => true, 'is_label' => true]], ['due_date', 'Due', 'date'], ['is_done', 'Done', 'boolean', ['default_value' => '0']]]);
        $this->model('erp_contracts', 'Contracts', 'Agreements with customers and suppliers.', [
            ['doc_no', 'Number', 'string', ['is_unique' => true, 'is_label' => true, 'is_criteria' => true, 'json_config' => ['autonumber' => ['format' => 'CON-{yyyy}-{seq:5}']]]],
            ['title', 'About', 'string', ['is_required' => true, 'is_criteria' => true]],
            ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)], ['supplier_id', 'Supplier', 'integer', $this->lookup('erp_suppliers', true)],
            ['start_date', 'Starts', 'date', ['is_required' => true]], ['end_date', 'Ends', 'date'],
            ['amount', 'Amount', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['signed_on', 'Signed on', 'date', ['description' => 'Empty: not signed yet.']], ['signed_by', 'Signed by', 'string'],
            ...$this->terms(),
            ['lines', 'Conditions', 'detail', ['ref_meta_id' => $this->metas['erp_contract_lines']->id]],
        ], $calendar('end_date', 'title'));
    }

    private function contactLog(): array
    {
        return ['notes', 'Contact log', 'detail', ['ref_meta_id' => $this->metas['erp_crm_notes']->id] + $this->onceSaved()];
    }

    /** Lines nobody has to fill in: hidden on a new record, whose empty first line would have to be removed to save it. */
    private function onceSaved(): array
    {
        return ['json_config' => ['rules' => [['type' => 'show', 'when' => [['field' => 'id', 'op' => 'not_empty']]]]]];
    }

    /** An amount only posting works out; no formula, as a form works those out again when it opens. */
    private function posted(): array
    {
        return ['render_type' => 'money', 'expression_string' => null, 'json_config' => ['rules' => [['type' => 'disable']]]];
    }

    /** Things bought to be used: what they cost, what is left of it, where they are. */
    private function assets(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $lasting = fn () => [
            ['method', 'Depreciation', 'string', ['is_required' => true] + $this->choice(['Straight line', 'Declining balance'], 'Straight line')],
            ['months', 'Life in months', 'integer', ['min_value' => '0', 'description' => 'Empty or 0: it loses no value, like land.']],
        ];
        $asset = fn (array $more = []) => ['asset_id', 'Asset', 'integer', ['is_required' => true, 'is_label' => true, 'json_config' => ['rules' => [['type' => 'filter', 'field' => 'docstatus', 'value' => '1']]]] + $more + $this->lookup('erp_assets')];
        $moved = [['employee_id', 'Used by', 'integer', $this->lookup('erp_employees', true)]];

        // Its lines are made with it, after the assets.
        $this->meta('erp_purchase_invoice_lines', 'Purchase invoices: lines', 'model');
        $this->meta('erp_asset_locations', 'Asset locations', 'model');
        $this->model('erp_asset_locations', 'Asset locations', 'Where assets are, one place inside another.', [$name, ['parent_id', 'Under', 'integer', ['is_parent' => true] + $this->lookup('erp_asset_locations')]]);
        $this->model('erp_asset_categories', 'Asset categories', 'Kinds of assets, how fast they lose value and where that is posted.', [
            $name, ...$lasting(),
            ['asset_account_id', 'Asset account', 'integer', ['description' => 'Empty: the account used for Fixed asset.'] + $this->account()],
            ['depreciated_account_id', 'Accumulated depreciation account', 'integer', ['description' => 'Empty: the account used for Accumulated depreciation.'] + $this->account()],
            ['expense_account_id', 'Depreciation account', 'integer', ['description' => 'Empty: the account used for Depreciation.'] + $this->account()],
        ]);

        $lasts = $lasting();
        $lasts[0][3]['json_config']['rules'] = [['type' => 'set', 'value' => '{category_id.method}']];
        $lasts[1][3]['json_config'] = ['rules' => [['type' => 'set', 'value' => '{category_id.months}']]];
        $existing = ['json_config' => ['rules' => [['type' => 'show', 'when' => [['field' => 'is_existing', 'op' => '=', 'value' => 'true']]]]]];
        $this->document('erp_assets', 'Assets', 'AST', 'Things we use, their cost and what is left of it. Submitting one plans its depreciation.', [
            ['name', 'Name', 'string', ['is_required' => true, 'is_criteria' => true, 'group_type' => 'first']],
            ['category_id', 'Category', 'integer', ['is_required' => true] + $this->lookup('erp_asset_categories', true)],
            ['asset_item_id', 'Item', 'integer', ['group_type' => 'first', 'json_config' => ['rules' => [['type' => 'filter', 'field' => 'is_fixed_asset', 'value' => 'true']]]] + $this->lookup('erp_items')],
            ['serial_no', 'Serial number', 'string', ['is_criteria' => true]],
            ['supplier_id', 'Supplier', 'integer', ['group_type' => 'first'] + $this->lookup('erp_suppliers')],
            ['location_id', 'Location', 'integer', $this->lookup('erp_asset_locations', true)], ...$moved,
            ['cost_center_id', 'Cost center', 'integer', ['group_type' => 'first'] + $this->lookup('erp_cost_centers')],
            ['cost', 'Cost', 'decimal', ['is_required' => true, 'render_type' => 'money', 'min_value' => '0', 'group_type' => 'first']],
            ['available_from', 'In use from', 'date', ['is_required' => true, 'default_value' => '{today}', 'group_type' => 'first', 'description' => 'It loses value from the end of this month.']],
            ...$lasts,
            ['salvage', 'Value at the end', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'What it can still be sold for after its life.']],
            ['is_existing', 'Owned before', 'boolean', ['default_value' => '0', 'description' => 'On for assets from before these accounts: they are posted against the opening balances.']],
            ['opening_depreciation', 'Depreciated before', 'decimal', ['render_type' => 'money', 'min_value' => '0'] + $existing],
            ['opening_months', 'Months depreciated before', 'integer', ['min_value' => '0'] + $existing],
            ['depreciated', 'Depreciated', 'decimal', $this->posted()],
            ['book_value', 'Value now', 'decimal', $this->posted()],
            $this->state(['Draft', 'In use', 'Partly depreciated', 'Fully depreciated', 'Sold', 'Scrapped', 'Cancelled']),
            $this->link('purchase_line_id', 'Purchase invoice line', 'erp_purchase_invoice_lines'),
        ], [
            ['due_date', 'Date', 'date', ['is_required' => true]], ['amount', 'Amount', 'decimal', ['is_required' => true, 'render_type' => 'money', 'min_value' => '0']],
            ['is_booked', 'Posted', 'boolean', ['json_config' => ['rules' => [['type' => 'disable']]]]],
        ], line: ['label_name' => 'Depreciation plan', 'description' => 'Empty: worked out when submitted.'] + $this->onceSaved());

        $this->document('erp_depreciations', 'Depreciation', 'DEP', 'Posts what assets lost in value up to its date. Make one each month, dated its last day.', [
            ['total', 'Total', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.amount), 2)']],
        ], [$asset(), ['due_date', 'For', 'date'], ['amount', 'Amount', 'decimal', ['render_type' => 'money']], $this->link('plan_line_id', 'Plan line', 'erp_asset_lines')],
            line: ['label_name' => 'Assets', 'description' => 'Filled in when submitted.'] + $this->onceSaved());
        $this->document('erp_asset_movements', 'Asset movements', 'AMV', 'Moves assets to another place or person.', [
            ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], [$asset(), ['to_location_id', 'To location', 'integer', ['description' => 'Empty: it stays where it is.'] + $this->lookup('erp_asset_locations')], ['to_employee_id', 'To person', 'integer', ['description' => 'Empty: it stays with who has it.'] + $this->lookup('erp_employees')],
            $this->done('from_location_id', 'From location', 'erp_asset_locations'), $this->done('from_employee_id', 'From person', 'erp_employees'),
            ['moved_no', 'Move', 'integer', ['json_config' => ['rules' => [['type' => 'hide']]]]]], line: ['label_name' => 'Assets']);
        $this->document('erp_asset_disposals', 'Asset disposals', 'ADS', 'Takes assets sold or thrown away off the books. Invoice a sold one with its Sales invoice button.', [
            ['kind', 'Kind', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Sold', 'Scrapped'], 'Sold')],
            ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], [$asset(), ['value', 'Value then', 'decimal', ['render_type' => 'money', 'json_config' => ['rules' => [['type' => 'set', 'value' => '{asset_id.book_value}'], ['type' => 'disable']]]]]], line: ['label_name' => 'Assets']);

        $this->model('erp_asset_repairs', 'Asset repairs', 'What broke and what was done.', [
            ['doc_no', 'Number', 'string', ['is_unique' => true, 'is_label' => true, 'is_criteria' => true, 'json_config' => ['autonumber' => ['format' => 'REP-{yyyy}-{seq:5}']]]],
            $asset(['is_criteria' => true]), ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Pending', 'Completed', 'Cancelled'], 'Pending')],
            ['failed_on', 'Broke on', 'date', ['is_required' => true, 'default_value' => '{today}']], ['repaired_on', 'Repaired on', 'date'],
            ['supplier_id', 'Repaired by', 'integer', $this->lookup('erp_suppliers')], ['cost', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'To follow it only: the bill is entered as a purchase invoice.']],
            ['problem', 'Problem', 'text', ['is_required' => true, 'render_type' => 'textarea']], ['work_done', 'Work done', 'text', ['render_type' => 'textarea']],
        ]);
        $this->model('erp_asset_maintenance', 'Asset maintenance', 'Work an asset needs again and again.', [
            ['name', 'Task', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]], $asset(['is_criteria' => true, 'is_label' => false]),
            ['employee_id', 'Done by', 'integer', $this->lookup('erp_employees', true)],
            ['every_days', 'Every (days)', 'integer', ['is_required' => true, 'min_value' => '1', 'default_value' => '30']],
            ['last_done', 'Last done', 'date', ['is_required' => true, 'default_value' => '{today}', 'description' => 'Change it each time the work is done.']],
            ['next_due', 'Next due', 'date', ['expression_string' => 'adddays(last_done, every_days)']],
            ['description', 'Description', 'text', ['render_type' => 'textarea']],
        ], ['json_config' => ['views' => ['calendar'], 'view_calendar' => ['start_field' => 'next_due', 'title_field' => 'name']]]);
    }

    private function support(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $priority = ['priority', 'Priority', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Low', 'Medium', 'High', 'Urgent'], 'Medium')];
        $worked = ['json_config' => ['rules' => [['type' => 'disable']]]];

        $this->model('erp_issue_types', 'Issue types', null, [$name]);
        $this->model('erp_service_level_lines', 'Service levels: times', 'How fast each priority is answered.', [$priority,
            ['response_hours', 'Answer within (hours)', 'decimal', ['is_required' => true, 'min_value' => '0']], ['resolve_hours', 'Solve within (hours)', 'decimal', ['is_required' => true, 'min_value' => '0']]]);
        $this->model('erp_service_levels', 'Service levels', "How fast we promise to answer. An issue takes its customer's, then its customer group's, then the one for everyone.", [
            $name, ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)], ['customer_group_id', 'Customer group', 'integer', $this->lookup('erp_customer_groups', true)],
            ['is_active', 'In use', 'boolean', ['default_value' => '1']],
            ['lines', 'Times', 'detail', ['ref_meta_id' => $this->metas['erp_service_level_lines']->id]],
        ]);
        // Its moves note when it was answered and solved, so these can be made at any time; a closed one is locked.
        $workflow = $this->meta('erp_issues_flow', 'Issues: workflow', 'workflow', ['table_name' => 'erp_issues', 'description' => 'How far an issue is. Moving it notes when it was answered and solved.']);
        $statuses = [];
        foreach (['open' => ['Open', 'gray'], 'replied' => ['Replied', 'blue'], 'on_hold' => ['On hold', 'amber'], 'resolved' => ['Resolved', 'green'], 'closed' => ['Closed', 'gray']] as $code => [$label, $color]) {
            $statuses[$code] = WfmStatus::updateOrCreate(['workflow_meta_id' => $workflow->id, 'code' => $code], ['name' => $label, 'color' => $color, 'is_locked' => $code === 'closed'])->id;
        }
        foreach (['' => null] + $statuses as $from => $fromId) {
            foreach ($statuses as $to => $toId) {
                if ($to !== $from && ! ($from === '' && $to === 'open') && ! ($from === 'closed' && $to !== 'open')) {
                    WfmTransition::updateOrCreate(['workflow_meta_id' => $workflow->id, 'prev_status_id' => $fromId, 'next_status_id' => $toId], ['is_transition' => true]);
                }
            }
        }
        $this->model('erp_issues', 'Issues', 'What customers ask or complain about.', [
            ['doc_no', 'Number', 'string', ['is_unique' => true, 'is_criteria' => true, 'json_config' => ['autonumber' => ['format' => 'ISS-{yyyy}-{seq:5}']]]],
            ['subject', 'Subject', 'string', ['is_required' => true, 'is_label' => true, 'is_criteria' => true]],
            ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)], ['contact', 'Contact', 'string', ['description' => 'Who asked: a name, email or phone.']],
            ['issue_type_id', 'Type', 'integer', $this->lookup('erp_issue_types', true)], $priority,
            ['status', 'Status', 'string', ['is_criteria' => true, 'render_type' => 'status', 'default_value' => 'Open', 'json_config' => ['options' => ['Open', 'Replied', 'On hold', 'Resolved', 'Closed'], 'rules' => [['type' => 'hide']]]]],
            ['employee_id', 'Assigned to', 'integer', $this->lookup('erp_employees', true)], $this->project(),
            ['description', 'Description', 'text', ['render_type' => 'textarea']], ['resolution', 'Resolution', 'text', ['render_type' => 'textarea']],
            ['opened_at', 'Opened', 'datetime', $worked], ['answer_by', 'Answer by', 'datetime', $worked], ['answered_at', 'Answered', 'datetime', $worked],
            ['solve_by', 'Solve by', 'datetime', $worked], ['solved_at', 'Solved', 'datetime', $worked],
            $this->contactLog(),
        ], ['ref_meta_id' => $workflow->id]);
        $this->model('erp_warranty_claims', 'Warranty claims', 'Sold items that came back broken.', [
            ['doc_no', 'Number', 'string', ['is_unique' => true, 'is_label' => true, 'is_criteria' => true, 'json_config' => ['autonumber' => ['format' => 'WAR-{yyyy}-{seq:5}']]]],
            ['claimed_on', 'Date', 'date', ['is_required' => true, 'default_value' => '{today}']],
            ['customer_id', 'Customer', 'integer', ['is_required' => true] + $this->lookup('erp_customers', true)], ['item_id', 'Item', 'integer', ['is_required' => true] + $this->lookup('erp_items', true)],
            ['serial_no', 'Serial number', 'string', ['is_criteria' => true]],
            ['delivery_note_id', 'Delivery note', 'integer', ['json_config' => ['rules' => [['type' => 'filter', 'field' => 'customer_id', 'value' => '{customer_id}']]]] + $this->lookup('erp_delivery_notes')],
            ['warranty', 'Warranty', 'string', $this->choice(['Under warranty', 'Out of warranty'], 'Under warranty')],
            ['status', 'Status', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Open', 'In progress', 'Closed', 'Cancelled'], 'Open')],
            ['employee_id', 'Assigned to', 'integer', $this->lookup('erp_employees', true)],
            ['complaint', 'Complaint', 'text', ['is_required' => true, 'render_type' => 'textarea']], ['resolution', 'Resolution', 'text', ['render_type' => 'textarea']], ['closed_on', 'Closed on', 'date'],
        ]);
    }

    private function selling(): void
    {
        $customer = ['customer_id', 'Customer', 'integer', ['is_required' => true, 'group_type' => 'first'] + $this->lookup('erp_customers', true)];
        $sold = [['sales_person_id', 'Sales person', 'integer', ['group_type' => 'first', 'json_config' => ['rules' => [['type' => 'set', 'value' => '{customer_id.sales_person_id}']]]] + $this->lookup('erp_sales_persons', true)], $this->project()];

        $this->document('erp_quotations', 'Quotations', 'QTN', 'Prices offered to a customer.', [
            $customer, ['opportunity_id', 'Opportunity', 'integer', ['group_type' => 'first'] + $this->lookup('erp_opportunities')], ['valid_till', 'Valid till', 'date'], ...$this->totals(), ...$this->terms(), $this->state(['Draft', 'Open', 'Ordered', 'Lost', 'Cancelled']),
        ], $this->priced('selling_price'), ['lost' => 'Lost']);
        $this->document('erp_sales_orders', 'Sales orders', 'SO', 'What customers ordered. Submitting one reserves its items.', [
            $customer, ['delivery_date', 'Delivery date', 'date'], $this->warehouse(), ...$sold, ...$this->totals(), ...$this->terms(), $this->progress('Delivered %'), $this->progress('Billed %', 'billed'),
            $this->state(['Draft', 'To deliver and bill', 'To deliver', 'To bill', 'Completed', 'Closed', 'Cancelled']),
        ], [...$this->priced('selling_price'), $this->lineWarehouse(), $this->done('delivered_qty', 'Delivered'), $this->done('billed_qty', 'Billed'), $this->link('quotation_id', 'Quotation', 'erp_quotations')], ['closed' => 'Closed']);
        $this->document('erp_delivery_notes', 'Delivery notes', 'DN', 'Goods sent to a customer. Submitting one takes them out of stock.', [
            $customer, $this->warehouse(), ...$sold, ...$this->totals(), $this->progress('Billed %'), $this->state(['Draft', 'To bill', 'Partly billed', 'Completed', 'Cancelled']),
        ], [...$this->priced('selling_price'), $this->lineWarehouse(), $this->done('billed_qty', 'Billed'), $this->link('order_line_id', 'Sales order line', 'erp_sales_order_lines')]);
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
            $supplier, ['required_by', 'Required by', 'date'], $this->warehouse(), $this->project(), ...$this->totals(), ...$this->terms(), $this->progress('Received %'), $this->progress('Billed %', 'billed'),
            $this->state(['Draft', 'To receive and bill', 'To receive', 'To bill', 'Completed', 'Closed', 'Cancelled']),
        ], [...$this->priced('buying_price'), $this->lineWarehouse(), $this->done('received_qty', 'Received'), $this->done('billed_qty', 'Billed'), $request, $this->link('supplier_quotation_id', 'Supplier quotation', 'erp_supplier_quotations')], ['closed' => 'Closed']);
        $this->document('erp_purchase_receipts', 'Purchase receipts', 'PR', 'Goods that came in. Submitting one adds them to stock.', [
            $supplier, ['supplier_ref', "Supplier's delivery note", 'string'], $this->warehouse(), $this->project(), ...$this->totals(), $this->progress('Billed %'), $this->state(['Draft', 'To bill', 'Partly billed', 'Completed', 'Cancelled']),
        ], [...$this->priced('buying_price'), $this->lineWarehouse(), $this->done('billed_qty', 'Billed'), $this->link('order_line_id', 'Purchase order line', 'erp_purchase_order_lines')]);
    }

    private function manufacturing(): void
    {
        $name = ['name', 'Name', 'string', ['is_required' => true, 'is_unique' => true, 'is_label' => true, 'is_criteria' => true]];
        $made = ['item_id', 'Item', 'integer', ['is_required' => true, 'group_type' => 'first'] + $this->lookup('erp_items', true)];
        $set = fn (string $value) => ['json_config' => ['rules' => [['type' => 'set', 'value' => $value]]]];

        $this->model('erp_workstations', 'Workstations', 'Machines and places where items are made.', [$name, ['hour_rate', 'Cost per hour', 'decimal', ['render_type' => 'money', 'min_value' => '0']], ['description', 'Description', 'text', ['render_type' => 'textarea']]]);
        $this->model('erp_operations', 'Operations', 'Steps of making an item: cut, weld, paint…', [$name, ['workstation_id', 'Workstation', 'integer', $this->lookup('erp_workstations')], ['description', 'Description', 'text', ['render_type' => 'textarea']]]);

        $this->model('erp_bom_operations', 'Bills of materials: operations', 'The steps of a bill of materials.', [
            ['operation_id', 'Operation', 'integer', ['is_required' => true, 'is_label' => true] + $this->lookup('erp_operations')],
            ['workstation_id', 'Workstation', 'integer', $set('{operation_id.workstation_id}') + $this->lookup('erp_workstations')],
            ['minutes', 'Minutes', 'decimal', ['is_required' => true, 'min_value' => '0']],
            ['hour_rate', 'Cost per hour', 'decimal', ['render_type' => 'money', 'min_value' => '0'] + $set('{workstation_id.hour_rate}')],
            ['amount', 'Cost', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(minutes * hour_rate / 60, 2)']],
        ]);
        $this->document('erp_boms', 'Bills of materials', 'BOM', 'What an item is made of, how, and what it costs.', [
            $made,
            ['qty', 'Makes', 'decimal', ['is_required' => true, 'default_value' => '1', 'min_value' => '0', 'description' => 'How many the materials below make.']],
            ['is_default', 'Default', 'boolean', ['default_value' => '1', 'is_criteria' => true, 'description' => 'The one Items to make uses. Submitting another default takes its place.']],
            ['operations', 'Operations', 'detail', ['ref_meta_id' => $this->metas['erp_bom_operations']->id]],
            ['material_cost', 'Materials', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.amount), 2)']],
            ['operating_cost', 'Operations cost', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(operations.amount), 2)']],
            ['total', 'Total cost', 'decimal', ['render_type' => 'money', 'expression_string' => 'material_cost + operating_cost']],
            ['unit_cost', 'Cost of one', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(total / qty, 2)']],
        ], [...$this->item(), ['price', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0'] + $set('{item_id.buying_price}')], ['amount', 'Amount', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(qty * price, 2)']]], line: ['label_name' => 'Materials']);

        $this->document('erp_work_orders', 'Work orders', 'WO', 'Items to make. Submitting one plans them and reserves their materials.', [
            // Not item_id and qty: a button that fills a work order in would fill its materials with them too.
            ['make_item_id', ...array_slice($made, 1)],
            ['bom_id', 'Bill of materials', 'integer', ['is_required' => true, 'group_type' => 'first', 'json_config' => ['rules' => [['type' => 'filter', 'field' => 'item_id', 'value' => '{make_item_id}'], ['type' => 'filter', 'field' => 'docstatus', 'value' => '1']]]] + $this->lookup('erp_boms')],
            ['make_qty', 'Quantity', 'decimal', ['is_required' => true, 'min_value' => '0', 'group_type' => 'first']],
            ['source_warehouse_id', 'Materials from', 'integer', ['is_required' => true] + $this->lookup('erp_warehouses')],
            ['warehouse_id', 'Finished goods to', 'integer', ['is_required' => true, 'group_type' => 'first'] + $this->lookup('erp_warehouses')],
            ['planned_start', 'Planned start', 'date', ['default_value' => '{today}']], ['planned_end', 'Planned end', 'date'],
            ['sales_order_id', 'Sales order', 'integer', $this->lookup('erp_sales_orders')], $this->project(),
            $this->done('produced_qty', 'Made'), $this->progress('Made %'),
            $this->state(['Draft', 'Not started', 'In process', 'Completed', 'Closed', 'Cancelled']),
        ], [...$this->item(), $this->done('consumed_qty', 'Used')], ['closed' => 'Closed'], [
            'views' => ['gantt'], 'view_gantt' => ['start_field' => 'planned_start', 'end_field' => 'planned_end', 'title_field' => 'doc_no', 'group_field' => 'state', 'progress_field' => 'progress'],
        ], ['label_name' => 'Materials', 'description' => 'Leave it empty to take them from the bill of materials when submitted.']);
        $this->document('erp_job_cards', 'Job cards', 'JOB', 'Time spent on one operation of a work order.', [
            ['work_order_id', 'Work order', 'integer', ['is_required' => true, 'group_type' => 'first', 'json_config' => ['rules' => [['type' => 'filter', 'field' => 'docstatus', 'value' => '1']]]] + $this->lookup('erp_work_orders', true)],
            ['operation_id', 'Operation', 'integer', ['is_required' => true] + $this->lookup('erp_operations', true)],
            ['workstation_id', 'Workstation', 'integer', $set('{operation_id.workstation_id}') + $this->lookup('erp_workstations')],
            ['total_minutes', 'Minutes', 'decimal', ['expression_string' => 'sum(lines.minutes)']],
            ['made_qty', 'Done', 'decimal', ['expression_string' => 'sum(lines.done_qty)']],
        ], [
            ['work_date', 'Date', 'date', ['is_required' => true, 'default_value' => '{today}']],
            ['employee_id', 'Employee', 'integer', ['is_label' => true] + $this->lookup('erp_employees')],
            ['minutes', 'Minutes', 'decimal', ['is_required' => true, 'min_value' => '0']],
            ['done_qty', 'Done', 'decimal', ['is_required' => true, 'min_value' => '0', 'default_value' => '0']],
        ]);
    }

    private function timesheets(): void
    {
        $set = fn (string $value) => ['json_config' => ['rules' => [['type' => 'set', 'value' => $value]]]];
        $this->document('erp_timesheets', 'Timesheets', 'TS', 'Hours an employee worked, on a project or not.', [
            ['employee_id', 'Employee', 'integer', ['is_required' => true] + $this->lookup('erp_employees', true)],
            $this->project(),
            ['customer_id', 'Customer', 'integer', ['group_type' => 'first'] + $set('{project_id.customer_id}') + $this->lookup('erp_customers', true)],
            ['total_hours', 'Hours', 'decimal', ['expression_string' => 'sum(lines.qty)']],
            ['cost_total', 'Cost', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.cost_amount), 2)']],
            ['total', 'To invoice', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.amount), 2)']],
            $this->progress('Billed %'), $this->state(['Draft', 'To bill', 'Partly billed', 'Completed', 'Cancelled']),
        ], [
            ['work_date', 'Date', 'date', ['is_required' => true, 'default_value' => '{today}']],
            ['activity_type_id', 'Activity', 'integer', ['is_required' => true, 'is_label' => true] + $this->lookup('erp_activity_types')],
            ['task_id', 'Task', 'integer', ['json_config' => ['rules' => [['type' => 'filter', 'field' => 'project_id', 'value' => '{project_id}']]]] + $this->lookup('erp_tasks')],
            ['qty', 'Hours', 'decimal', ['is_required' => true, 'min_value' => '0']],
            ['is_billable', 'Billable', 'boolean', ['default_value' => '0']],
            ['cost_rate', 'Cost per hour', 'decimal', ['render_type' => 'money', 'min_value' => '0'] + $set('{activity_type_id.cost_rate}')],
            ['price', 'Price per hour', 'decimal', ['render_type' => 'money', 'min_value' => '0'] + $set('{activity_type_id.bill_rate}')],
            ['cost_amount', 'Cost', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(qty * cost_rate, 2)']],
            ['amount', 'To invoice', 'decimal', ['render_type' => 'money', 'expression_string' => 'if(is_billable, round(qty * price, 2), 0)']],
            $this->done('billed_qty', 'Billed'),
            ['description', 'Description', 'string'],
        ]);
    }

    /** What is posted to the accounts by itself: invoices, payments and journal entries. */
    private function invoices(): void
    {
        $center = ['cost_center_id', 'Cost center', 'integer', $this->lookup('erp_cost_centers')];
        $customer = ['customer_id', 'Customer', 'integer', ['group_type' => 'first'] + $this->lookup('erp_customers', true)];
        $supplier = ['supplier_id', 'Supplier', 'integer', ['group_type' => 'first'] + $this->lookup('erp_suppliers', true)];
        $needed = function (array $field, array $more = []): array {
            $field[3] = $more + ['is_required' => true] + $field[3];

            return $field;
        };
        $posted = $this->posted();
        $owed = [
            ['paid', 'Paid', 'decimal', $posted],
            ['outstanding', 'Outstanding', 'decimal', $posted],
            ...$this->terms(), $this->state(['Draft', 'Unpaid', 'Partly paid', 'Paid', 'Cancelled']),
        ];
        $due = ['due_date', 'Due date', 'date', ['description' => "Empty: the invoice's date."]];

        $this->document('erp_sales_invoices', 'Sales invoices', 'SINV', 'What customers have to pay.', [
            $needed($customer), $due,
            ['sales_person_id', 'Sales person', 'integer', ['group_type' => 'first', 'json_config' => ['rules' => [['type' => 'set', 'value' => '{customer_id.sales_person_id}']]]] + $this->lookup('erp_sales_persons', true)],
            $center, $this->project(), ...$this->totals(), ...$owed,
        ], [...$this->priced('selling_price'), ['account_id', 'Income account', 'integer', ['description' => 'Empty: the account used for Sales, for Asset disposal for fixed assets.'] + $this->account()],
            $this->link('order_line_id', 'Sales order line', 'erp_sales_order_lines'), $this->link('note_line_id', 'Delivery note line', 'erp_delivery_note_lines'), $this->link('timesheet_line_id', 'Timesheet line', 'erp_timesheet_lines'), $this->link('disposal_line_id', 'Asset disposal line', 'erp_asset_disposal_lines')]);
        $this->document('erp_purchase_invoices', 'Purchase invoices', 'PINV', 'What we have to pay to suppliers.', [
            $needed($supplier), ['bill_no', "Supplier's invoice number", 'string', ['is_criteria' => true]], $due, $center, $this->project(), ...$this->totals(), ...$owed,
        ], [...$this->priced('buying_price'), ['account_id', 'Expense account', 'integer', ['description' => 'Empty: Stock received but not billed for items kept in stock, the account used for Purchases for others, for Asset purchases for fixed assets.'] + $this->account()],
            $this->link('order_line_id', 'Purchase order line', 'erp_purchase_order_lines'), $this->link('receipt_line_id', 'Purchase receipt line', 'erp_purchase_receipt_lines')]);

        $is = fn (string $type) => [['field' => 'payment_type', 'op' => '=', 'value' => $type]];
        $only = fn (string $type) => ['json_config' => ['rules' => [['type' => 'show', 'when' => $is($type)], ['type' => 'require', 'when' => $is($type)]]]];
        $invoice = fn (string $type, string $party, string $code) => ['json_config' => ['rules' => [['type' => 'show', 'when' => $is($type)],
            ['type' => 'filter', 'field' => $party, 'value' => "{{$party}}"], ['type' => 'filter', 'field' => 'docstatus', 'value' => '1']]]] + $this->lookup($code);
        $this->document('erp_payments', 'Payments', 'PAY', 'Money received, paid, or moved between our accounts.', [
            ['payment_type', 'Type', 'string', ['is_required' => true, 'is_criteria' => true, 'group_type' => 'first'] + $this->choice(['Receive', 'Pay', 'Transfer'], 'Receive')],
            $needed($customer, ['is_required' => false] + $only('Receive')), $needed($supplier, ['is_required' => false] + $only('Pay')),
            ['mode_id', 'Mode of payment', 'integer', $this->lookup('erp_payment_modes', true)],
            ['account_id', 'Bank or cash account', 'integer', ['is_required' => true] + $this->account([['type' => 'set', 'value' => '{mode_id.account_id}']])],
            ['to_account_id', 'To account', 'integer', $this->account($only('Transfer')['json_config']['rules'])],
            ['amount', 'Amount', 'decimal', ['is_required' => true, 'render_type' => 'money', 'min_value' => '0', 'group_type' => 'sum']],
            ['reference', 'Reference', 'string', ['is_criteria' => true, 'description' => 'The number of the transfer or cheque.']],
            ['unallocated', 'Not allocated', 'decimal', ['render_type' => 'money', 'expression_string' => 'amount - round(sum(lines.amount), 2)', 'description' => 'What pays no invoice yet: an advance.']],
        ], [
            ['sales_invoice_id', 'Sales invoice', 'integer', $invoice('Receive', 'customer_id', 'erp_sales_invoices')],
            ['purchase_invoice_id', 'Purchase invoice', 'integer', $invoice('Pay', 'supplier_id', 'erp_purchase_invoices')],
            ['amount', 'Amount', 'decimal', ['is_required' => true, 'render_type' => 'money', 'min_value' => '0', 'json_config' => ['rules' => [
                ['type' => 'set', 'when' => $is('Receive'), 'value' => '{sales_invoice_id.outstanding}'], ['type' => 'set', 'when' => $is('Pay'), 'value' => '{purchase_invoice_id.outstanding}'],
            ]]]],
        ], line: ['label_name' => 'Invoices paid', 'json_config' => ['rules' => [['type' => 'hide', 'when' => $is('Transfer')]]]]);

        $this->document('erp_journals', 'Journal entries', 'JV', 'Postings no other document makes: opening balances, corrections, write-offs.', [
            ['kind', 'Kind', 'string', ['is_required' => true, 'is_criteria' => true] + $this->choice(['Journal', 'Opening', 'Bank', 'Cash', 'Credit note', 'Debit note', 'Depreciation', 'Write-off'], 'Journal')],
            ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
            ['total_debit', 'Debit', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.debit), 2)']],
            ['total_credit', 'Credit', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(sum(lines.credit), 2)']],
            ['difference', 'Difference', 'decimal', ['render_type' => 'money', 'expression_string' => 'round(total_debit - total_credit, 2)']],
        ], [
            ['account_id', 'Account', 'integer', ['is_required' => true, 'is_label' => true] + $this->account()],
            ['debit', 'Debit', 'decimal', ['render_type' => 'money', 'min_value' => '0']], ['credit', 'Credit', 'decimal', ['render_type' => 'money', 'min_value' => '0']],
            ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers')], ['supplier_id', 'Supplier', 'integer', $this->lookup('erp_suppliers')],
            $center, $this->project(), ['remarks', 'Remarks', 'string'],
        ]);
    }

    private function stockDocuments(): void
    {
        $making = fn (array $rules = []) => ['json_config' => ['rules' => [['type' => 'show', 'when' => $made = [['field' => 'purpose', 'op' => '=', 'value' => 'Manufacture']]], ['type' => 'require', 'when' => $made], ...$rules]]];
        $when = fn (string $not) => ['json_config' => ['rules' => [
            ['type' => 'hide', 'when' => [['field' => 'purpose', 'op' => '=', 'value' => $not]]],
            ['type' => 'require', 'when' => [['field' => 'purpose', 'op' => '!=', 'value' => $not]]],
        ]]];
        $this->document('erp_stock_entries', 'Stock entries', 'STE', 'Goods put in, taken out or moved between warehouses.', [
            ['purpose', 'Purpose', 'string', ['is_required' => true, 'is_criteria' => true] + ['group_type' => 'first'] + $this->choice(['Receipt', 'Issue', 'Transfer', 'Manufacture'], 'Transfer')],
            ['work_order_id', 'Work order', 'integer', ['group_type' => 'first'] + $making([['type' => 'filter', 'field' => 'docstatus', 'value' => '1']]) + $this->lookup('erp_work_orders', true)],
            ['finished_qty', 'Quantity made', 'decimal', ['min_value' => '0', 'group_type' => 'first', 'description' => 'The lines are the materials used for them: change them too when you make fewer.'] + $making()],
            ['from_warehouse_id', 'From', 'integer', $when('Receipt') + $this->lookup('erp_warehouses')],
            ['to_warehouse_id', 'To', 'integer', $when('Issue') + $this->lookup('erp_warehouses')],
            $this->project(),
            ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], [...$this->item(), ['price', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => "For a receipt: what one costs. Empty: the item's buying price."]]]);
        $this->document('erp_stock_counts', 'Stock counts', 'STC', 'Sets the balance to what was counted: opening stock, or a stocktake.', [
            ['purpose', 'Purpose', 'string', ['is_criteria' => true, 'description' => 'Opening stock is posted against the opening balances, so it is no profit.'] + $this->choice(['Stocktake', 'Opening stock'], 'Stocktake')],
            $this->warehouse(), ['remarks', 'Remarks', 'text', ['render_type' => 'textarea']],
        ], [...$this->item('Counted', '0'), ['price', 'Cost', 'decimal', ['render_type' => 'money', 'min_value' => '0', 'description' => 'What one is worth. Empty: as it is now.']], $this->lineWarehouse()]);
    }

    /**
     * A document: its lines' model, its workflow and itself. $fields and $lines come after its number,
     * date and docstatus. $more are the statuses it can also be put in once submitted; from Closed it can be opened again.
     * $config are more settings of the document, $line of its lines field.
     */
    private function document(string $code, string $name, string $prefix, string $description, array $fields, array $lines, array $more = [], array $config = [], array $line = []): void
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
            ['lines', 'Lines', 'detail', $line + ['ref_meta_id' => $this->metas[$lineCode]->id]],
        ], ['ref_meta_id' => $workflow->id, 'json_config' => ['prints' => true] + $config]);
        MetaAction::where('grid_meta_id', $this->metas[$code]->id)->where('action', 'delete')->get()
            ->each(fn (MetaAction $a) => $a->update(['json_config' => ['when' => 'docstatus == 0'] + ($a->json_config ?? [])]));
    }

    /** A document's lines: erp_sales_orders has erp_sales_order_lines. */
    private function lines(string $document): string
    {
        return $this->one($document).'_lines';
    }

    /** The code of one of these: erp_stock_entries is erp_stock_entry. */
    private function one(string $code): string
    {
        return str_ends_with($code, 'ies') ? substr($code, 0, -3).'y' : substr($code, 0, -1);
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

    /** Terms the document carries: picking one fills in its text, which can then be changed. */
    private function terms(): array
    {
        return [
            ['terms_id', 'Terms', 'integer', ['group_type' => 'first'] + $this->lookup('erp_terms')],
            ['terms', 'Terms text', 'text', ['render_type' => 'textarea', 'group_type' => 'first', 'json_config' => ['rules' => [['type' => 'set', 'value' => '{terms_id.terms}']]]]],
        ];
    }

    private function project(): array
    {
        return ['project_id', 'Project', 'integer', ['group_type' => 'first'] + $this->lookup('erp_projects', true)];
    }

    /** A lookup of an account that can be posted to. */
    private function account(array $rules = []): array
    {
        return ['json_config' => ['rules' => [['type' => 'filter', 'field' => 'is_group', 'value' => 'false'], ...$rules]]] + $this->lookup('erp_accounts');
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

    private function progress(string $label, string $field = 'progress'): array
    {
        return [$field, $label, 'decimal', ['expression_string' => '0', 'json_config' => ['rules' => [['type' => 'hide']]]]];
    }

    /** What later documents did of a line: worked out when they are posted. */
    private function done(string $field, string $label, ?string $lookup = null): array
    {
        return [$field, $label, $lookup ? 'integer' : 'decimal', ['json_config' => ['rules' => [['type' => 'disable']]]] + ($lookup ? $this->lookup($lookup) : [])];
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

        // What the customer owes by the ledger, and the submitted orders not invoiced yet.
        $this->check('erp_check_credit', 'Over the credit limit', <<<SQL
            SELECT x.customer, {$num('x.credit_limit')} AS credit_limit, {$num('ROUND(x.owed, 2)')} AS owed
            FROM (SELECT c.name AS customer, c.credit_limit,
                (SELECT COALESCE(SUM(e.debit - e.credit), 0) FROM erp_gl_entries e JOIN erp_accounts a ON a.id = e.account_id WHERE a.account_type = 'Receivable' AND e.customer_id = c.id)
                + (SELECT COALESCE(SUM(o.total * (1 - COALESCE(o.billed, 0) / 100)), 0) FROM erp_sales_orders o WHERE o.customer_id = c.id AND o.docstatus = 1) AS owed
                FROM erp_customers c WHERE c.credit_limit > 0 AND c.id = CASE CAST(:type AS text)
                    WHEN 'erp_sales_orders' THEN (SELECT customer_id FROM erp_sales_orders WHERE id = {$id})
                    ELSE (SELECT customer_id FROM erp_sales_invoices WHERE id = {$id}) END) x
            WHERE x.owed > x.credit_limit
            SQL, ['id', 'type']);

        // The lines of a document against those they were made from: check => document, made from, link, party, counted in, its party in words, itself in words.
        foreach ([
            'delivery' => ['erp_delivery_notes', 'erp_sales_orders', 'order_line_id', 'customer_id', 'delivered_qty', 'customer', 'Order'],
            'receipt' => ['erp_purchase_receipts', 'erp_purchase_orders', 'order_line_id', 'supplier_id', 'received_qty', 'supplier', 'Order'],
            'sales_billing' => ['erp_sales_invoices', 'erp_sales_orders', 'order_line_id', 'customer_id', 'billed_qty', 'customer', 'Order'],
            'note_billing' => ['erp_sales_invoices', 'erp_delivery_notes', 'note_line_id', 'customer_id', 'billed_qty', 'customer', 'Delivery note'],
            'time_billing' => ['erp_sales_invoices', 'erp_timesheets', 'timesheet_line_id', 'customer_id', 'billed_qty', 'customer', 'Timesheet'],
            'purchase_billing' => ['erp_purchase_invoices', 'erp_purchase_orders', 'order_line_id', 'supplier_id', 'billed_qty', 'supplier', 'Order'],
            'receipt_billing' => ['erp_purchase_invoices', 'erp_purchase_receipts', 'receipt_line_id', 'supplier_id', 'billed_qty', 'supplier', 'Receipt'],
        ] as $name => [$doc, $order, $link, $party, $done, $who, $what]) {
            // A timesheet's lines have no item: an invoice says what its hours are sold as.
            $other = $order === 'erp_timesheets' ? 'FALSE' : 's.item_id <> l.item_id';
            $lower = strtolower($what);
            $this->check("erp_check_{$name}", 'Fits its '.$lower.': '.str_replace('_', ' ', $name), <<<SQL
                SELECT CASE WHEN o.docstatus <> 1 THEN '{$what} ' || o.doc_no || ' is not open.'
                    WHEN o.{$party} <> d.{$party} THEN '{$what} ' || o.doc_no || ' is of another {$who}.'
                    WHEN {$other} THEN i.name || ' is not what {$lower} ' || o.doc_no || ' asks for.'
                    ELSE i.name || ': {$lower} ' || o.doc_no || ' has ' || {$num('s.qty')} || ', this would make it ' || {$num("s.{$done}")} || '.' END AS message
                FROM {$this->lines($doc)} l JOIN {$doc} d ON d.id = l.src_record_id JOIN {$this->lines($order)} s ON s.id = l.{$link}
                    JOIN {$order} o ON o.id = s.src_record_id JOIN erp_items i ON i.id = l.item_id
                WHERE d.id = {$id} AND (o.docstatus <> 1 OR o.{$party} <> d.{$party} OR {$other} OR s.{$done} > s.qty)
                LIMIT 1
                SQL);
        }

        // What a document posted to the accounts: each entry has an account that takes it, and both sides add up.
        $entries = "FROM erp_gl_entries e JOIN (SELECT CAST(:type AS text) AS type) t ON t.type = e.voucher_type LEFT JOIN erp_accounts a ON a.id = e.account_id WHERE e.voucher_id = {$id}";
        $this->check('erp_check_ledger', 'Fits the accounts', <<<SQL
            SELECT x.message FROM (
            SELECT CASE WHEN a.id IS NULL THEN 'No account is used for "' || e.remarks || '". Pick one in the Chart of accounts.'
                WHEN a.is_group THEN a.name || ' is a group: post to an account in it.'
                WHEN a.account_type = 'Receivable' AND e.customer_id IS NULL THEN a.name || ' needs a customer.'
                WHEN a.account_type = 'Payable' AND e.supplier_id IS NULL THEN a.name || ' needs a supplier.'
                ELSE (SELECT y.name || ' is closed: nothing can be posted in it.' FROM erp_fiscal_years y WHERE y.is_closed AND e.posting_date BETWEEN y.from_date AND y.to_date
                    AND (y.company_id IS NULL OR y.company_id = e.company_id) LIMIT 1) END AS message
            {$entries}
            UNION ALL
            SELECT 'Debit is ' || {$num('SUM(e.debit)')} || ' and credit is ' || {$num('SUM(e.credit)')} || ': they must be the same.' {$entries} HAVING SUM(e.debit) <> SUM(e.credit)
            ) x WHERE x.message IS NOT NULL LIMIT 1
            SQL, ['id', 'type']);

        $this->check('erp_check_payment', 'Payment fits its invoices', <<<SQL
            SELECT x.message FROM (
            SELECT CASE WHEN d.amount <= 0 THEN 'Fill in the amount.'
                WHEN a.account_type NOT IN ('Bank', 'Cash') OR a.account_type IS NULL THEN a.name || ' is not a bank or cash account.'
                WHEN d.payment_type = 'Transfer' AND (b.account_type NOT IN ('Bank', 'Cash') OR b.account_type IS NULL) THEN b.name || ' is not a bank or cash account.'
                WHEN d.payment_type = 'Transfer' AND d.to_account_id = d.account_id THEN 'Pick another account to move the money to.'
                WHEN d.payment_type <> 'Transfer' AND (SELECT SUM(l.amount) FROM erp_payment_lines l WHERE l.src_record_id = d.id) > d.amount THEN 'The invoices add up to more than the amount.' END AS message
            FROM erp_payments d LEFT JOIN erp_accounts a ON a.id = d.account_id LEFT JOIN erp_accounts b ON b.id = d.to_account_id WHERE d.id = {$id}
            UNION ALL
            SELECT CASE WHEN v.id IS NULL THEN 'Pick an invoice on each line.'
                WHEN v.docstatus <> 1 THEN 'Invoice ' || v.doc_no || ' is not submitted.'
                WHEN v.party <> COALESCE(d.customer_id, d.supplier_id) THEN 'Invoice ' || v.doc_no || ' is of someone else.'
                WHEN v.outstanding < 0 THEN 'Invoice ' || v.doc_no || ' would be paid ' || {$num('-v.outstanding')} || ' too much.' END
            FROM erp_payment_lines l JOIN erp_payments d ON d.id = l.src_record_id LEFT JOIN (
                SELECT 'Receive' AS type, id, doc_no, docstatus, customer_id AS party, outstanding FROM erp_sales_invoices
                UNION ALL SELECT 'Pay', id, doc_no, docstatus, supplier_id, outstanding FROM erp_purchase_invoices
            ) v ON v.type = d.payment_type AND v.id = CASE d.payment_type WHEN 'Receive' THEN l.sales_invoice_id ELSE l.purchase_invoice_id END
            WHERE d.id = {$id} AND d.payment_type <> 'Transfer'
            ) x WHERE x.message IS NOT NULL LIMIT 1
            SQL);

        $this->check('erp_check_bom', 'Made of itself', "SELECT i.name AS item FROM erp_boms d JOIN erp_bom_lines l ON l.src_record_id = d.id JOIN erp_items i ON i.id = d.item_id WHERE d.id = {$id} AND l.item_id = d.item_id LIMIT 1");
        $this->check('erp_check_bom_qty', 'Makes nothing', "SELECT doc_no FROM erp_boms WHERE id = {$id} AND qty <= 0");
        $this->check('erp_check_work_order', 'Fits its bill of materials', <<<SQL
            SELECT CASE WHEN d.make_qty <= 0 THEN 'Fill in the quantity.' WHEN m.docstatus <> 1 THEN 'Bill of materials ' || m.doc_no || ' is not submitted.' ELSE 'Bill of materials ' || m.doc_no || ' makes another item.' END AS message
            FROM erp_work_orders d JOIN erp_boms m ON m.id = d.bom_id WHERE d.id = {$id} AND (d.make_qty <= 0 OR m.docstatus <> 1 OR m.item_id <> d.make_item_id)
            SQL);
        $this->check('erp_check_production', 'Fits its work order', <<<SQL
            SELECT CASE WHEN COALESCE(d.finished_qty, 0) <= 0 THEN 'Fill in the quantity made.' WHEN w.docstatus <> 1 THEN 'Work order ' || w.doc_no || ' is not open.'
                ELSE 'Work order ' || w.doc_no || ' is for ' || {$num('w.make_qty')} || ', this would make it ' || {$num('w.produced_qty')} || '.' END AS message
            FROM erp_stock_entries d JOIN erp_work_orders w ON w.id = d.work_order_id
            WHERE d.id = {$id} AND d.purpose = 'Manufacture' AND (COALESCE(d.finished_qty, 0) <= 0 OR w.docstatus <> 1 OR w.produced_qty > w.make_qty)
            SQL);
        $this->check('erp_check_job_card', 'Fits its work order: job card', <<<SQL
            SELECT CASE WHEN w.docstatus <> 1 THEN 'Work order ' || w.doc_no || ' is not open.' ELSE 'Work order ' || w.doc_no || ' is for ' || {$num('w.make_qty')} || ', this would make it ' || {$num('t.done')} || '.' END AS message
            FROM erp_job_cards d JOIN erp_work_orders w ON w.id = d.work_order_id
                CROSS JOIN LATERAL (SELECT SUM(j.made_qty) AS done FROM erp_job_cards j WHERE j.work_order_id = d.work_order_id AND j.operation_id = d.operation_id AND j.docstatus = 1) t
            WHERE d.id = {$id} AND (w.docstatus <> 1 OR t.done > w.make_qty)
            SQL);

        $this->check('erp_check_asset', 'Asset can lose value', <<<SQL
            SELECT x.message FROM (SELECT CASE WHEN a.cost <= 0 THEN 'Fill in the cost.'
                WHEN a.is_existing AND COALESCE(a.opening_depreciation, 0) > a.cost THEN 'It cannot have lost more than its cost.'
                WHEN COALESCE(a.salvage, 0) > a.cost - CASE WHEN a.is_existing THEN COALESCE(a.opening_depreciation, 0) ELSE 0 END THEN 'The value at the end is more than its value now.'
                WHEN a.is_existing AND a.months > 0 AND COALESCE(a.opening_months, 0) >= a.months AND a.cost > COALESCE(a.opening_depreciation, 0) + COALESCE(a.salvage, 0) THEN 'Its life is over by the months depreciated before, but it still has value to lose.'
                WHEN (SELECT SUM(l.amount) FROM erp_asset_lines l WHERE l.src_record_id = a.id) > a.cost - CASE WHEN a.is_existing THEN COALESCE(a.opening_depreciation, 0) ELSE 0 END THEN 'The plan adds up to more than its value.'
                WHEN (SELECT COUNT(*) FROM erp_assets n WHERE n.docstatus = 1 AND n.purchase_line_id = a.purchase_line_id) > (SELECT l.qty FROM erp_purchase_invoice_lines l WHERE l.id = a.purchase_line_id) THEN 'All of that purchase is registered already.' END AS message
            FROM erp_assets a WHERE a.id = {$id}) x WHERE x.message IS NOT NULL
            SQL);
        $usable = "WHEN a.docstatus <> 1 THEN a.name || ' is not submitted.' WHEN (SELECT COUNT(*) FROM %s x WHERE x.src_record_id = l.src_record_id AND x.asset_id = l.asset_id) > 1 THEN a.name || ' is on it twice.'";
        $this->check('erp_check_movement', 'Assets can be moved', 'SELECT x.message FROM (SELECT CASE '.sprintf($usable, 'erp_asset_movement_lines')." WHEN a.state IN ('Sold', 'Scrapped') THEN a.name || ' is no longer ours.'
            WHEN l.to_location_id IS NULL AND l.to_employee_id IS NULL THEN 'Pick where ' || a.name || ' goes or who gets it.' END AS message
            FROM erp_asset_movement_lines l JOIN erp_assets a ON a.id = l.asset_id WHERE l.src_record_id = {$id}) x WHERE x.message IS NOT NULL LIMIT 1");
        // Cancelling puts an asset back where it was, so only its last move can be.
        $this->check('erp_check_moved_on', 'Asset not moved since', <<<SQL
            SELECT a.name AS asset FROM erp_asset_movement_lines l JOIN erp_assets a ON a.id = l.asset_id
            WHERE l.src_record_id = {$id} AND EXISTS (SELECT 1 FROM erp_asset_movement_lines n JOIN erp_asset_movements m ON m.id = n.src_record_id WHERE m.docstatus = 1 AND n.asset_id = l.asset_id AND n.moved_no > l.moved_no) LIMIT 1
            SQL);
        $this->check('erp_check_disposal', 'Assets can be disposed of', 'SELECT x.message FROM (SELECT CASE '.sprintf($usable, 'erp_asset_disposal_lines')."
            WHEN (SELECT COUNT(*) FROM erp_asset_disposal_lines n JOIN erp_asset_disposals m ON m.id = n.src_record_id WHERE m.docstatus = 1 AND n.asset_id = a.id) > 1 THEN a.name || ' is no longer ours.'
            WHEN EXISTS (SELECT 1 FROM erp_asset_lines s WHERE s.src_record_id = a.id AND s.is_booked IS NOT TRUE AND s.due_date <= d.posting_date) THEN a.name || ' has depreciation to post up to this date. Submit that first.' END AS message
            FROM erp_asset_disposal_lines l JOIN erp_asset_disposals d ON d.id = l.src_record_id JOIN erp_assets a ON a.id = l.asset_id WHERE d.id = {$id}) x WHERE x.message IS NOT NULL LIMIT 1");
        $this->check('erp_check_disposal_billing', 'Asset sold once', <<<SQL
            SELECT a.name AS asset FROM erp_sales_invoice_lines l JOIN erp_asset_disposal_lines s ON s.id = l.disposal_line_id JOIN erp_assets a ON a.id = s.asset_id
            WHERE l.src_record_id = {$id} AND (SELECT COUNT(*) FROM erp_sales_invoice_lines n JOIN erp_sales_invoices m ON m.id = n.src_record_id WHERE m.docstatus = 1 AND n.disposal_line_id = l.disposal_line_id) > 1 LIMIT 1
            SQL);

        // Each document that others are made from, with the submitted ones made from it.
        $used = collect([
            ['erp_quotations', 'erp_sales_orders', 'l.quotation_id = '.$id],
            ['erp_supplier_quotations', 'erp_purchase_orders', 'l.supplier_quotation_id = '.$id],
            ['erp_sales_orders', 'erp_delivery_notes', "l.order_line_id IN (SELECT id FROM erp_sales_order_lines WHERE src_record_id = {$id})"],
            ['erp_purchase_orders', 'erp_purchase_receipts', "l.order_line_id IN (SELECT id FROM erp_purchase_order_lines WHERE src_record_id = {$id})"],
            ['erp_sales_orders', 'erp_sales_invoices', "l.order_line_id IN (SELECT id FROM erp_sales_order_lines WHERE src_record_id = {$id})"],
            ['erp_sales_orders', 'erp_work_orders', 'd.sales_order_id = '.$id],
            ['erp_delivery_notes', 'erp_sales_invoices', "l.note_line_id IN (SELECT id FROM erp_delivery_note_lines WHERE src_record_id = {$id})"],
            ['erp_timesheets', 'erp_sales_invoices', "l.timesheet_line_id IN (SELECT id FROM erp_timesheet_lines WHERE src_record_id = {$id})"],
            ['erp_purchase_orders', 'erp_purchase_invoices', "l.order_line_id IN (SELECT id FROM erp_purchase_order_lines WHERE src_record_id = {$id})"],
            ['erp_purchase_receipts', 'erp_purchase_invoices', "l.receipt_line_id IN (SELECT id FROM erp_purchase_receipt_lines WHERE src_record_id = {$id})"],
            ['erp_sales_invoices', 'erp_payments', 'l.sales_invoice_id = '.$id],
            ['erp_purchase_invoices', 'erp_payments', 'l.purchase_invoice_id = '.$id],
            ['erp_assets', 'erp_depreciations', 'l.asset_id = '.$id],
            ['erp_assets', 'erp_asset_movements', 'l.asset_id = '.$id],
            ['erp_assets', 'erp_asset_disposals', 'l.asset_id = '.$id],
            ['erp_depreciations', 'erp_asset_disposals', "l.asset_id IN (SELECT asset_id FROM erp_depreciation_lines WHERE src_record_id = {$id})"],
            ['erp_asset_disposals', 'erp_sales_invoices', "l.disposal_line_id IN (SELECT id FROM erp_asset_disposal_lines WHERE src_record_id = {$id})"],
            ['erp_purchase_invoices', 'erp_assets', "d.purchase_line_id IN (SELECT id FROM erp_purchase_invoice_lines WHERE src_record_id = {$id})"],
            ['erp_boms', 'erp_work_orders', 'd.bom_id = '.$id],
            ['erp_work_orders', 'erp_stock_entries', 'd.work_order_id = '.$id],
            ['erp_work_orders', 'erp_job_cards', 'd.work_order_id = '.$id],
            ['erp_material_requests', 'erp_purchase_orders', "l.request_line_id IN (SELECT id FROM erp_material_request_lines WHERE src_record_id = {$id})"],
        ])->map(fn (array $u) => "SELECT d.doc_no FROM {$u[1]} d LEFT JOIN {$this->lines($u[1])} l ON l.src_record_id = d.id WHERE CAST(:type AS text) = '{$u[0]}' AND d.docstatus IN (1, 3) AND {$u[2]}");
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

        $this->post('erp_quotations', [$this->offerState('erp_quotations', 'erp_sales_orders', 'quotation_id', $self, 'Lost'), $this->opportunityState("WHERE id = (SELECT opportunity_id FROM erp_quotations {$self})")], ['cancelled' => [['erp_check_used', $used]]]);
        $this->post('erp_rfqs', []);
        $this->post('erp_supplier_quotations', [$this->offerState('erp_supplier_quotations', 'erp_purchase_orders', 'supplier_quotation_id', $self)], ['cancelled' => [['erp_check_used', $used]]]);

        $ordered = fn (string $ids) => [
            $this->countDone('erp_material_requests', 'ordered_qty', 'erp_purchase_orders', 'request_line_id', $ids),
        ];
        $this->post('erp_material_requests', [
            ...$ordered("SELECT id FROM erp_material_request_lines {$this->own()}"),
            $this->orderState('erp_material_requests', 'ordered_qty', ['To order', 'Partly ordered', 'Ordered'], $self),
        ], ['cancelled' => [['erp_check_used', $used]]], bins: true);

        $states = ['erp_sales_orders' => ['To deliver and bill', 'To deliver', 'To bill'], 'erp_purchase_orders' => ['To receive and bill', 'To receive', 'To bill']];
        $billed = ['To bill', 'Partly billed', 'Completed'];
        $credit = ['erp_check_credit', '{customer} would owe {owed}, with the orders not invoiced yet; the credit limit is {credit_limit}.'];
        $this->post('erp_sales_orders', [
            $this->countDone('erp_sales_orders', 'delivered_qty', 'erp_delivery_notes', 'order_line_id', "SELECT id FROM erp_sales_order_lines {$this->own()}"),
            $this->countDone('erp_sales_orders', 'billed_qty', 'erp_sales_invoices', 'order_line_id', "SELECT id FROM erp_sales_order_lines {$this->own()}"),
            $this->orderState('erp_sales_orders', 'delivered_qty', $states['erp_sales_orders'], $self, true),
            $this->offerState('erp_quotations', 'erp_sales_orders', 'quotation_id', "WHERE id IN ({$lineIds('erp_sales_orders', 'quotation_id')})", 'Lost'),
            $this->opportunityState("WHERE id IN (SELECT q.opportunity_id FROM erp_quotations q WHERE q.id IN ({$lineIds('erp_sales_orders', 'quotation_id')}))"),
        ], ['submitted' => [$credit], 'cancelled' => [['erp_check_used', $used]]], bins: true);
        $this->post('erp_purchase_orders', [
            $this->countDone('erp_purchase_orders', 'received_qty', 'erp_purchase_receipts', 'order_line_id', "SELECT id FROM erp_purchase_order_lines {$this->own()}"),
            $this->countDone('erp_purchase_orders', 'billed_qty', 'erp_purchase_invoices', 'order_line_id', "SELECT id FROM erp_purchase_order_lines {$this->own()}"),
            $this->orderState('erp_purchase_orders', 'received_qty', $states['erp_purchase_orders'], $self, true),
            ...$ordered($lineIds('erp_purchase_orders', 'request_line_id')),
            $this->orderState('erp_material_requests', 'ordered_qty', ['To order', 'Partly ordered', 'Ordered'], sprintf($where('erp_material_requests'), $lineIds('erp_purchase_orders', 'request_line_id'))),
            $this->offerState('erp_supplier_quotations', 'erp_purchase_orders', 'supplier_quotation_id', "WHERE id IN ({$lineIds('erp_purchase_orders', 'supplier_quotation_id')})"),
        ], ['cancelled' => [['erp_check_used', $used]]], bins: true);

        foreach ([
            'erp_delivery_notes' => ['erp_sales_orders', 'delivered_qty', 'erp_check_delivery', 'Cost of goods sold'],
            'erp_purchase_receipts' => ['erp_purchase_orders', 'received_qty', 'erp_check_receipt', 'Stock received but not billed'],
        ] as $doc => [$order, $done, $check, $against]) {
            $links = $lineIds($doc, 'order_line_id');
            $this->post($doc, [
                $this->countDone($order, $done, $doc, 'order_line_id', $links),
                $this->orderState($order, $done, $states[$order], sprintf($where($order), $links), true),
                $this->orderState($doc, 'billed_qty', $billed, $self),
            ], ['submitted' => [[$check, '{message}'], ['erp_check_stock', $stock]], 'cancelled' => [['erp_check_used', $used], ['erp_check_stock', $stock]]], moves: [
                $doc === 'erp_delivery_notes' ? $this->moves($doc, '-l.qty', $this->atAverage('l.qty')) : $this->moves($doc, 'l.qty', 'COALESCE(l.amount, 0)'),
            ], entries: $this->stockEntries($doc, "'{$against}'", 'd.project_id'));
        }

        $refuse = ['submitted' => [['erp_check_transfer', 'Pick another warehouse to move the goods to.'], ['erp_check_production', '{message}'], ['erp_check_stock', $stock]], 'cancelled' => [['erp_check_stock', $stock]]];
        // What a transfer puts in is worth what it takes out, and what is made is worth its materials and operations.
        $source = '(SELECT f.stock_value / NULLIF(f.actual_qty, 0) FROM erp_bins f WHERE f.item_id = l.item_id AND f.warehouse_id = d.from_warehouse_id ORDER BY f.id LIMIT 1)';
        $workOrder = 'WHERE id IN (SELECT work_order_id FROM erp_stock_entries WHERE id = CAST(:id AS bigint))';
        $this->post('erp_stock_entries', [$this->countMade($workOrder), $this->countUsed($workOrder)], $refuse, moves: [
            $this->moves('erp_stock_entries', '-l.qty', $this->atAverage('l.qty'), 'd.from_warehouse_id', "AND d.purpose <> 'Receipt'"),
            $this->moves('erp_stock_entries', 'l.qty', "l.qty * CASE WHEN d.purpose = 'Transfer' THEN COALESCE({$source}, i.buying_price, 0) ELSE COALESCE(l.price, i.buying_price, 0) END", 'd.to_warehouse_id', "AND d.purpose IN ('Receipt', 'Transfer')"),
            <<<SQL
            SELECT d.id, w.make_item_id, b.warehouse_id, d.finished_qty, ROUND(COALESCE(m.operating_cost / NULLIF(m.qty, 0), 0) * d.finished_qty + COALESCE((
                SELECT SUM(ROUND(l.qty * COALESCE({$source}, i.buying_price, 0), 6)) FROM erp_stock_entry_lines l JOIN erp_items i ON i.id = l.item_id AND i.is_stock_item IS NOT FALSE WHERE l.src_record_id = d.id), 0), 6)
            FROM erp_stock_entries d JOIN erp_work_orders w ON w.id = d.work_order_id JOIN erp_boms m ON m.id = w.bom_id JOIN erp_bins b ON b.item_id = w.make_item_id AND b.warehouse_id = d.to_warehouse_id
            WHERE CAST(:docstatus AS bigint) = 1 AND d.id = CAST(:id AS bigint) AND d.purpose = 'Manufacture'
            SQL,
        ], entries: $this->stockEntries('erp_stock_entries', "CASE d.purpose WHEN 'Manufacture' THEN 'Production cost' ELSE 'Stock adjustment' END", 'd.project_id'));
        $this->post('erp_stock_counts', [], ['submitted' => [['erp_check_count', '{item} is counted twice for the same warehouse.']], 'cancelled' => [['erp_check_stock', $stock]]], moves: [
            $this->moves('erp_stock_counts', 'l.qty - b.actual_qty', 'l.qty * COALESCE(l.price, b.stock_value / NULLIF(b.actual_qty, 0), i.buying_price, 0) - b.stock_value'),
        ], entries: $this->stockEntries('erp_stock_counts', "CASE d.purpose WHEN 'Opening stock' THEN 'Opening' ELSE 'Stock adjustment' END"));

        $this->manufacturingPosts($self, $used);
        $this->assetPosts($used);
        $this->savedPosts();
        $this->accountPosts($self, $used, $where, $lineIds, $states, $billed, $credit);
    }

    private function manufacturingPosts(string $self, string $used): void
    {
        $this->post('erp_boms', [
            'UPDATE erp_boms o SET is_default = FALSE FROM erp_boms d WHERE d.id = CAST(:id AS bigint) AND d.docstatus = 1 AND d.is_default AND o.item_id = d.item_id AND o.id <> d.id AND o.docstatus = 1 AND o.is_default AND o.company_id IS NOT DISTINCT FROM d.company_id',
        ], ['submitted' => [['erp_check_bom_qty', 'Fill in how many it makes.'], ['erp_check_bom', '{item} cannot be made of itself.']], 'cancelled' => [['erp_check_used', $used]]]);
        $meta = $this->metas['erp_work_orders']->id;
        $this->post('erp_work_orders', [$this->countMade($self), $this->countUsed($self)], ['submitted' => [['erp_check_work_order', '{message}']], 'cancelled' => [['erp_check_used', $used]]], bins: true, first: [<<<SQL
            INSERT INTO erp_work_order_lines (item_id, uom_id, qty, src_meta_id, src_record_id, company_id, created_at, updated_at)
            SELECT l.item_id, MIN(l.uom_id), SUM(l.qty) * d.make_qty / NULLIF(m.qty, 0), {$meta}, d.id, d.company_id, CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
            FROM erp_work_orders d JOIN erp_boms m ON m.id = d.bom_id JOIN erp_bom_lines l ON l.src_record_id = m.id
            WHERE d.id = CAST(:id AS bigint) AND CAST(:docstatus AS bigint) = 1 AND NOT EXISTS (SELECT 1 FROM erp_work_order_lines x WHERE x.src_record_id = d.id)
            GROUP BY l.item_id, d.make_qty, m.qty, d.id, d.company_id
            SQL]);
        $this->post('erp_job_cards', [], ['submitted' => [['erp_check_job_card', '{message}']]], lock: 'SELECT id FROM erp_work_orders WHERE id = (SELECT work_order_id FROM erp_job_cards WHERE id = CAST(:id AS bigint)) FOR UPDATE');
    }

    private function assetPosts(string $used): void
    {
        $id = 'CAST(:id AS bigint)';
        $on = fn (string $doc) => "WHERE id IN (SELECT x.asset_id FROM {$this->lines($doc)} x WHERE x.src_record_id = {$id})";
        $lock = fn (string $where) => "SELECT id FROM erp_assets {$where} ORDER BY id FOR UPDATE";
        $category = 'JOIN erp_asset_categories c ON c.id = a.category_id';
        $none = 'CAST(NULL AS bigint)';
        $submitted = "WHERE CAST(:docstatus AS bigint) = 1 AND d.id = {$id}";
        // The accounts of an asset a of category c.
        $assetAccount = $this->glAccount('Fixed asset', 'c.asset_account_id');
        $lostAccount = $this->glAccount('Accumulated depreciation', 'c.depreciated_account_id');

        $assets = "erp_assets a {$category} JOIN erp_assets d ON d.id = a.id {$submitted}";
        $meta = $this->metas['erp_assets']->id;
        // What is left after month k of n: the same every month, or twice an even share of what is left.
        $left = fn (string $k) => "CASE WHEN {$k} = 0 THEN x.value WHEN {$k} >= x.n THEN x.salvage WHEN x.method = 'Declining balance' THEN GREATEST(x.value * POWER(GREATEST(1 - 2.0 / x.months, 0), {$k}), x.salvage) ELSE x.value - (x.value - x.salvage) * {$k} / x.n END";
        $this->post('erp_assets', [$this->assetState("WHERE id = {$id}")], [
            'submitted' => [['erp_check_asset', '{message}']], 'cancelled' => [['erp_check_used', $used]],
        ], entries: [
            "SELECT {$assetAccount}, a.cost, {$none}, {$none}, a.cost_center_id, {$none}, 'Fixed asset' FROM {$assets}",
            "SELECT {$lostAccount}, -COALESCE(a.opening_depreciation, 0), {$none}, {$none}, a.cost_center_id, {$none}, 'Accumulated depreciation' FROM {$assets} AND a.is_existing",
            "SELECT {$this->glAccount("CASE WHEN d.is_existing THEN 'Opening' ELSE 'Asset purchases' END", sql: true)}, CASE WHEN a.is_existing THEN COALESCE(a.opening_depreciation, 0) ELSE 0 END - a.cost, {$none}, {$none}, a.cost_center_id, {$none}, CASE WHEN a.is_existing THEN 'Opening' ELSE 'Asset purchases' END FROM {$assets}",
        ], first: [<<<SQL
            INSERT INTO erp_asset_lines (due_date, amount, is_booked, src_meta_id, src_record_id, company_id, created_at, updated_at)
            SELECT CAST(DATE_TRUNC('month', x.start) + (k + 1) * INTERVAL '1 month' - INTERVAL '1 day' AS date), ROUND({$left('(k - x.done)')}, 2) - ROUND({$left('(k - x.done + 1)')}, 2),
                FALSE, {$meta}, x.id, x.company_id, CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
            FROM (SELECT a.id, a.company_id, a.method, a.available_from AS start, CAST(a.months AS numeric) AS months, COALESCE(a.salvage, 0) AS salvage, t.done, a.months - t.done AS n,
                    a.cost - CASE WHEN a.is_existing THEN COALESCE(a.opening_depreciation, 0) ELSE 0 END AS value
                FROM erp_assets a CROSS JOIN LATERAL (SELECT CAST(CASE WHEN a.is_existing THEN COALESCE(a.opening_months, 0) ELSE 0 END AS integer) AS done) t
                WHERE a.id = {$id} AND CAST(:docstatus AS bigint) = 1 AND a.months > 0 AND NOT EXISTS (SELECT 1 FROM erp_asset_lines l WHERE l.src_record_id = a.id)) x
                CROSS JOIN LATERAL generate_series(x.done, CAST(x.months AS integer) - 1) k
            SQL], lock: "SELECT id FROM erp_purchase_invoice_lines WHERE id = (SELECT purchase_line_id FROM erp_assets WHERE id = {$id}) FOR UPDATE), held_assets AS (SELECT id FROM erp_assets WHERE id = {$id} FOR UPDATE");

        $due = 'a.docstatus = 1 AND a.book_value > 0 AND s.src_record_id = a.id AND s.is_booked IS NOT TRUE AND s.due_date <= d.posting_date AND a.company_id IS NOT DISTINCT FROM d.company_id';
        $lineMeta = $this->metas['erp_depreciations']->id;
        $lost = "FROM erp_depreciation_lines l JOIN erp_depreciations d ON d.id = l.src_record_id JOIN erp_assets a ON a.id = l.asset_id {$category} {$submitted} GROUP BY a.cost_center_id, d.company_id";
        $this->post('erp_depreciations', [
            "UPDATE erp_depreciations SET total = (SELECT COALESCE(SUM(l.amount), 0) FROM erp_depreciation_lines l WHERE l.src_record_id = {$id}) WHERE id = {$id}",
            $this->bookPlan($on('erp_depreciations')), $this->assetState($on('erp_depreciations')),
        ], ['cancelled' => [['erp_check_used', $used]]], entries: [
            "SELECT {$this->glAccount('Depreciation', 'c.expense_account_id')}, SUM(l.amount), {$none}, {$none}, a.cost_center_id, {$none}, 'Depreciation' {$lost}, c.expense_account_id",
            "SELECT {$lostAccount}, -SUM(l.amount), {$none}, {$none}, a.cost_center_id, {$none}, 'Accumulated depreciation' {$lost}, c.depreciated_account_id",
        ], first: [
            // Locks the assets it is about to read, so two of these never take the same month.
            "UPDATE erp_assets a SET updated_at = a.updated_at FROM erp_asset_lines s, erp_depreciations d WHERE {$due} AND d.id = {$id} AND CAST(:docstatus AS bigint) = 1",
            "DELETE FROM erp_depreciation_lines WHERE src_record_id = {$id} AND CAST(:docstatus AS bigint) = 1",
            <<<SQL
            INSERT INTO erp_depreciation_lines (asset_id, due_date, amount, plan_line_id, src_meta_id, src_record_id, company_id, created_at, updated_at)
            SELECT a.id, s.due_date, s.amount, s.id, {$lineMeta}, d.id, d.company_id, CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
            FROM erp_assets a, erp_asset_lines s, erp_depreciations d WHERE {$due} AND d.id = {$id} AND CAST(:docstatus AS bigint) = 1 ORDER BY a.id, s.due_date
            SQL,
        ], lock: $lock($on('erp_depreciations')));

        $move = fn (int $status, string $location, string $employee) => <<<SQL
            UPDATE erp_assets a SET location_id = {$location}, employee_id = {$employee} FROM erp_asset_movement_lines l
            WHERE l.asset_id = a.id AND l.src_record_id = {$id} AND CAST(:docstatus AS bigint) = {$status}
            SQL;
        $this->post('erp_asset_movements', [
            "UPDATE erp_asset_movement_lines l SET from_location_id = a.location_id, from_employee_id = a.employee_id, moved_no = (SELECT COALESCE(MAX(n.moved_no), 0) + 1 FROM erp_asset_movement_lines n WHERE n.asset_id = a.id) FROM erp_assets a WHERE a.id = l.asset_id AND l.src_record_id = {$id} AND CAST(:docstatus AS bigint) = 1",
            $move(1, 'COALESCE(l.to_location_id, a.location_id)', 'COALESCE(l.to_employee_id, a.employee_id)'),
            $move(2, 'l.from_location_id', 'l.from_employee_id'),
        ], ['submitted' => [['erp_check_movement', '{message}']], 'cancelled' => [['erp_check_moved_on', '{asset} was moved again since. Cancel that first.']]], lock: $lock($on('erp_asset_movements')));

        $gone = "FROM erp_asset_disposal_lines l JOIN erp_asset_disposals d ON d.id = l.src_record_id JOIN erp_assets a ON a.id = l.asset_id {$category} {$submitted}";
        $this->post('erp_asset_disposals', [
            "UPDATE erp_asset_disposal_lines l SET value = a.book_value FROM erp_assets a WHERE a.id = l.asset_id AND l.src_record_id = {$id} AND CAST(:docstatus AS bigint) = 1",
            $this->assetState($on('erp_asset_disposals')),
        ], ['submitted' => [['erp_check_disposal', '{message}']], 'cancelled' => [['erp_check_used', $used]]], entries: [
            "SELECT {$assetAccount}, -a.cost, {$none}, {$none}, a.cost_center_id, {$none}, 'Fixed asset' {$gone}",
            "SELECT {$lostAccount}, a.depreciated, {$none}, {$none}, a.cost_center_id, {$none}, 'Accumulated depreciation' {$gone}",
            "SELECT {$this->glAccount('Asset disposal')}, a.cost - a.depreciated, {$none}, {$none}, a.cost_center_id, {$none}, 'Asset disposal' {$gone}",
        ], lock: $lock($on('erp_asset_disposals')));
    }

    /** What making a record does to others, or to itself: those that aren't submitted. */
    private function savedPosts(): void
    {
        $id = 'CAST(:id AS bigint)';
        $now = 'CAST(CURRENT_TIMESTAMP AS timestamp)';
        $this->onSave('erp_customers', 'Customer made from a lead', "UPDATE erp_leads l SET customer_id = c.id, status = 'Converted' FROM erp_customers c WHERE c.id = {$id} AND l.id = c.lead_id AND l.customer_id IS NULL;\n\n"
            ."UPDATE erp_opportunities o SET customer_id = c.id FROM erp_customers c WHERE c.id = {$id} AND o.lead_id = c.lead_id AND o.customer_id IS NULL");
        $this->onSave('erp_opportunities', 'Opportunity of a lead', "UPDATE erp_leads l SET status = 'Opportunity' FROM erp_opportunities o WHERE o.id = {$id} AND l.id = o.lead_id AND l.status IN ('New', 'Contacted', 'Interested')");
        $issue = <<<SQL
            UPDATE erp_issues o SET status = CAST(:type AS text), opened_at = t.opened, answer_by = t.opened + t.response_hours * INTERVAL '1 hour', solve_by = t.opened + t.resolve_hours * INTERVAL '1 hour',
                answered_at = CASE WHEN CAST(:type AS text) IN ('Open', 'On hold') THEN o.answered_at ELSE COALESCE(o.answered_at, {$now}) END,
                solved_at = CASE WHEN CAST(:type AS text) IN ('Resolved', 'Closed') THEN COALESCE(o.solved_at, {$now}) END
            FROM (SELECT i.id, COALESCE(i.opened_at, {$now}) AS opened, v.response_hours, v.resolve_hours
                FROM erp_issues i LEFT JOIN erp_customers c ON c.id = i.customer_id LEFT JOIN LATERAL (
                    SELECT l.response_hours, l.resolve_hours FROM erp_service_levels s JOIN erp_service_level_lines l ON l.src_record_id = s.id AND l.priority = i.priority
                    WHERE s.is_active IS NOT FALSE AND (s.customer_id IS NULL OR s.customer_id = i.customer_id) AND (s.customer_group_id IS NULL OR s.customer_group_id = c.customer_group_id)
                        AND (s.company_id IS NULL OR s.company_id = i.company_id)
                    ORDER BY s.customer_id NULLS LAST, s.customer_group_id NULLS LAST, s.id LIMIT 1) v ON TRUE
                WHERE i.id = {$id}) t
            WHERE t.id = o.id
            SQL;
        $this->onSave('erp_issues', 'Times of an issue', $issue, 'Open');
        foreach (WfmStatus::where('workflow_meta_id', $this->metas['erp_issues_flow']->id)->pluck('name', 'id') as $statusId => $status) {
            $this->onSave('erp_issues', 'Times of an issue', $issue, $status, $statusId);
        }
    }

    /** Runs a stage query with the record's id when a record of this model is made, or is moved into a status; $type is its :type. */
    private function onSave(string $code, string $name, string $sql, ?string $type = null, ?int $statusId = null): void
    {
        $query = $this->query("{$code}_saved", "Saved: {$name}", 'stage_query', $sql, ['id', ...($type ? ['type'] : [])]);
        $row = MetaProcessWorkflow::where('main_process_id', $this->metas[$code]->id)->where('process_id', $query->id)->count();
        $step = MetaProcessWorkflow::firstOrCreate(['main_process_id' => $this->metas[$code]->id, 'process_id' => $query->id, 'on_status_id' => $statusId], ['order_number' => $row + 1, 'pos_x' => 420, 'pos_y' => 40 + 160 * $row]);
        foreach (['id' => 'main.id'] + ($type ? ['type' => "={$type}"] : []) as $target => $source) {
            MetaProcessBehaviour::updateOrCreate(['workflow_id' => $step->id, 'target_path' => $target], ['source_path' => $source]);
        }
    }

    /** The posts of what only the accounts know: timesheets, invoices, payments and journal entries. */
    private function accountPosts(string $self, string $used, callable $where, callable $lineIds, array $states, array $billed, array $credit): void
    {
        $timesheets = fn (string $where) => <<<SQL
            UPDATE erp_timesheets o SET progress = t.pct, state = CASE WHEN o.docstatus = 2 THEN 'Cancelled' WHEN t.pct >= 100 THEN '{$billed[2]}' WHEN t.pct > 0 THEN '{$billed[1]}' ELSE '{$billed[0]}' END
            FROM (SELECT src_record_id, COALESCE(ROUND(100 * SUM(LEAST(COALESCE(billed_qty, 0), qty)) FILTER (WHERE is_billable) / NULLIF(SUM(qty) FILTER (WHERE is_billable), 0), 2), 100) AS pct FROM erp_timesheet_lines GROUP BY src_record_id) t
            WHERE t.src_record_id = o.id AND o.id IN (SELECT id FROM erp_timesheets {$where}) AND o.docstatus > 0
            SQL;
        $this->post('erp_timesheets', [$timesheets($self)], ['cancelled' => [['erp_check_used', $used]]], lock: 'SELECT id FROM erp_timesheets WHERE id = CAST(:id AS bigint) FOR UPDATE');

        $line = fn (string $default) => "COALESCE(l.account_id, {$default})";
        $tax = fn (string $sign) => [$this->glAccount('Tax', '(SELECT x.account_id FROM erp_taxes x WHERE x.id = d.tax_id)'), "{$sign}(COALESCE(d.total, 0) - COALESCE(d.net_total, 0))", 'Tax', []];
        $orders = fn (string $doc, string $order, string $done) => [
            $this->countDone($order, 'billed_qty', $doc, 'order_line_id', $lineIds($doc, 'order_line_id')),
            $this->orderState($order, $done, $states[$order], sprintf($where($order), $lineIds($doc, 'order_line_id')), true),
        ];
        $goods = fn (string $doc, string $from, string $link) => [
            $this->countDone($from, 'billed_qty', $doc, $link, $lineIds($doc, $link)),
            $this->orderState($from, 'billed_qty', $billed, sprintf($where($from), $lineIds($doc, $link))),
        ];

        $this->post('erp_sales_invoices', [
            ...$orders('erp_sales_invoices', 'erp_sales_orders', 'delivered_qty'), ...$goods('erp_sales_invoices', 'erp_delivery_notes', 'note_line_id'),
            $this->countDone('erp_timesheets', 'billed_qty', 'erp_sales_invoices', 'timesheet_line_id', $lineIds('erp_sales_invoices', 'timesheet_line_id')),
            $timesheets(sprintf($where('erp_timesheets'), $lineIds('erp_sales_invoices', 'timesheet_line_id'))),
            $this->invoiceState('erp_sales_invoices', 'sales_invoice_id', $self),
        ], ['submitted' => [['erp_check_disposal_billing', '{asset} is already invoiced.'], ['erp_check_sales_billing', '{message}'], ['erp_check_note_billing', '{message}'], ['erp_check_time_billing', '{message}'], $credit], 'cancelled' => [['erp_check_used', $used]]], entries: [
            $this->entry('erp_sales_invoices', $this->glAccount('Receivable'), 'd.total', 'Receivable', ['customer' => 'd.customer_id']),
            $this->entry('erp_sales_invoices', $line($this->glAccount('Sales')), '-SUM(l.amount)', 'Sales', [], true, 'AND i.is_fixed_asset IS NOT TRUE'),
            $this->entry('erp_sales_invoices', $line($this->glAccount('Asset disposal')), '-SUM(l.amount)', 'Asset disposal', [], true, 'AND i.is_fixed_asset'),
            $this->entry('erp_sales_invoices', ...$tax('-')),
        ]);
        $this->post('erp_purchase_invoices', [
            ...$orders('erp_purchase_invoices', 'erp_purchase_orders', 'received_qty'), ...$goods('erp_purchase_invoices', 'erp_purchase_receipts', 'receipt_line_id'),
            $this->invoiceState('erp_purchase_invoices', 'purchase_invoice_id', $self),
        ], ['submitted' => [['erp_check_purchase_billing', '{message}'], ['erp_check_receipt_billing', '{message}']], 'cancelled' => [['erp_check_used', $used]]], entries: [
            $this->entry('erp_purchase_invoices', $this->glAccount('Payable'), '-d.total', 'Payable', ['supplier' => 'd.supplier_id']),
            $this->entry('erp_purchase_invoices', $line($this->glAccount('Stock received but not billed')), 'SUM(l.amount)', 'Stock received but not billed', [], true, 'AND i.is_fixed_asset IS NOT TRUE AND i.is_stock_item IS NOT FALSE'),
            $this->entry('erp_purchase_invoices', $line($this->glAccount('Purchases')), 'SUM(l.amount)', 'Purchases', [], true, 'AND i.is_fixed_asset IS NOT TRUE AND i.is_stock_item IS FALSE'),
            $this->entry('erp_purchase_invoices', $line($this->glAccount('Asset purchases')), 'SUM(l.amount)', 'Asset purchases', [], true, 'AND i.is_fixed_asset'),
            $this->entry('erp_purchase_invoices', ...$tax('')),
        ]);

        // The invoices a payment pays are locked first, so two payments never pay the same rest.
        $paid = fn (string $field) => "SELECT l.{$field} FROM erp_payment_lines l {$this->own()}";
        $this->post('erp_payments', [
            $this->invoiceState('erp_sales_invoices', 'sales_invoice_id', "WHERE id IN ({$paid('sales_invoice_id')})"),
            $this->invoiceState('erp_purchase_invoices', 'purchase_invoice_id', "WHERE id IN ({$paid('purchase_invoice_id')})"),
        ], ['submitted' => [['erp_check_payment', '{message}']]], entries: [
            $this->entry('erp_payments', 'd.account_id', "CASE d.payment_type WHEN 'Receive' THEN d.amount ELSE -d.amount END", 'Payment'),
            $this->entry('erp_payments', "CASE d.payment_type WHEN 'Receive' THEN {$this->glAccount('Receivable')} WHEN 'Pay' THEN {$this->glAccount('Payable')} ELSE d.to_account_id END",
                "CASE d.payment_type WHEN 'Receive' THEN -d.amount ELSE d.amount END", "CASE d.payment_type WHEN 'Receive' THEN 'Receivable' WHEN 'Pay' THEN 'Payable' ELSE 'Payment' END",
                ['customer' => "CASE d.payment_type WHEN 'Receive' THEN d.customer_id END", 'supplier' => "CASE d.payment_type WHEN 'Pay' THEN d.supplier_id END"]),
        ], lock: <<<SQL
            SELECT v.id FROM erp_sales_invoices v WHERE v.id IN ({$paid('sales_invoice_id')}) ORDER BY v.id FOR UPDATE), held_bills AS (
            SELECT v.id FROM erp_purchase_invoices v WHERE v.id IN ({$paid('purchase_invoice_id')}) ORDER BY v.id FOR UPDATE
            SQL, and: 'AND (SELECT COUNT(*) FROM held_bills) >= 0');
        $this->post('erp_journals', [], entries: [<<<'SQL'
            SELECT l.account_id, COALESCE(l.debit, 0) - COALESCE(l.credit, 0), l.customer_id, l.supplier_id, l.cost_center_id, l.project_id, l.remarks
            FROM erp_journal_lines l JOIN erp_journals d ON d.id = l.src_record_id WHERE CAST(:docstatus AS bigint) = 1 AND d.id = CAST(:id AS bigint)
            SQL], lock: 'SELECT id FROM erp_journals WHERE id = CAST(:id AS bigint) FOR UPDATE');
    }

    /**
     * A document's post (run with its id and new docstatus) and the steps of its moves.
     *
     * @param  list<string>  $links  what it changes in earlier documents and itself
     * @param  array<string, list<array{0: string, 1: string}>>  $checks  by status: a check and its message
     * @param  list<string>  $moves  selects of what it puts in and takes out (moves())
     * @param  list<string>  $entries  selects of what it posts to the accounts (entry())
     * @param  list<string>  $first  statements before all others
     * @param  string|null  $lock  the rows to lock first, when they are not the items of its lines; $and reads what else that locks
     */
    private function post(string $doc, array $links, array $checks = [], bool $bins = false, array $moves = [], array $entries = [], array $first = [], ?string $lock = null, string $and = ''): void
    {
        $lines = $this->lines($doc);
        $items = "SELECT item_id FROM {$lines} WHERE src_record_id = CAST(:id AS bigint)";
        if ($doc === 'erp_work_orders') {
            $items .= ' UNION SELECT make_item_id FROM erp_work_orders WHERE id = CAST(:id AS bigint)';
        } elseif ($doc === 'erp_stock_entries') {
            $made = '(SELECT work_order_id FROM erp_stock_entries WHERE id = CAST(:id AS bigint))';
            $items .= " UNION SELECT make_item_id FROM erp_work_orders WHERE id = {$made} UNION SELECT item_id FROM erp_work_order_lines WHERE src_record_id = {$made}";
        }
        $lock ??= "SELECT id FROM erp_items WHERE id IN ({$items}) ORDER BY id FOR UPDATE";
        $sql = [...$first, "WITH held AS ({$lock})\nUPDATE {$doc} SET docstatus = CAST(:docstatus AS bigint) WHERE id = CAST(:id AS bigint) AND (SELECT COUNT(*) FROM held) >= 0 {$and}"];

        if ($bins || $moves) {
            $all = "{$lines} l JOIN {$doc} d ON d.id = l.src_record_id";
            $own = '(SELECT id, make_item_id AS item_id FROM erp_work_orders) l ON l.id =';
            $places = match ($doc) {
                'erp_stock_entries' => [[$all, "d.from_warehouse_id AND d.purpose <> 'Receipt'"], [$all, "d.to_warehouse_id AND d.purpose IN ('Receipt', 'Transfer')"], ["{$doc} d JOIN {$own} d.work_order_id", "d.to_warehouse_id AND d.purpose = 'Manufacture'"]],
                'erp_work_orders' => [[$all, 'd.source_warehouse_id'], ["{$doc} d JOIN {$own} d.id", 'd.warehouse_id']],
                default => [[$all, 'COALESCE(l.warehouse_id, d.warehouse_id)']],
            };
            foreach ($places as [$from, $place]) {
                $sql[] = <<<SQL
                    INSERT INTO erp_bins (item_id, warehouse_id, actual_qty, stock_value, company_id, created_at, updated_at)
                    SELECT DISTINCT l.item_id, w.id, 0, 0, d.company_id, CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
                    FROM {$from} JOIN erp_items i ON i.id = l.item_id JOIN erp_warehouses w ON w.id = {$place}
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
        if ($entries) {
            $all = implode("\nUNION ALL\n", $entries);
            $sql[] = <<<SQL
                INSERT INTO erp_gl_entries (posting_date, account_id, debit, credit, customer_id, supplier_id, cost_center_id, project_id, remarks, voucher_type, voucher_id, voucher_no, company_id, created_by, created_at, updated_at)
                SELECT d.posting_date, x.account_id, GREATEST(ROUND(x.amount, 2), 0), GREATEST(ROUND(-x.amount, 2), 0), x.customer_id, x.supplier_id, x.cost_center_id, x.project_id, x.remarks,
                    '{$this->metas[$doc]->name}', d.id, d.doc_no, d.company_id, CAST(:user_id AS bigint), CAST(CURRENT_TIMESTAMP AS timestamp), CAST(CURRENT_TIMESTAMP AS timestamp)
                FROM (
                {$all}
                UNION ALL
                SELECT e.account_id, e.credit - e.debit, e.customer_id, e.supplier_id, e.cost_center_id, e.project_id, e.remarks FROM erp_gl_entries e
                WHERE CAST(:docstatus AS bigint) = 2 AND e.voucher_type = '{$this->metas[$doc]->name}' AND e.voucher_id = CAST(:id AS bigint)
                ) x (account_id, amount, customer_id, supplier_id, cost_center_id, project_id, remarks)
                JOIN {$doc} d ON d.id = CAST(:id AS bigint)
                WHERE ROUND(x.amount, 2) <> 0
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
            // A payment without lines is an advance, an asset without them loses no value.
            foreach ([...($status === 'submitted' && ! in_array($doc, ['erp_payments', 'erp_assets'], true) ? [['erp_check_lines', $doc === 'erp_depreciations' ? 'No asset has depreciation to post up to this date.' : 'Add at least one line.']] : []), ...($checks[$status] ?? []), ...($entries ? [['erp_check_ledger', '{message}']] : [])] as [$check, $message]) {
                $steps[] = [$statusId, $this->metas[$check], match ($check) {
                    'erp_check_stock', 'erp_check_ledger' => ['type' => '='.$this->metas[$doc]->name],
                    'erp_check_used', 'erp_check_lines', 'erp_check_credit' => ['type' => "={$doc}"],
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

    /**
     * One posting of a document d when it is submitted: more than 0 is debit, less is credit.
     *
     * @param  string  $use  what the account is used for, or SQL that says so; the check names it when there is no account
     * @param  array{customer?: string, supplier?: string}  $party
     * @param  bool  $perLine  adds up the lines l (items i) by account, instead of the document once
     */
    private function entry(string $doc, string $account, string $amount, string $use, array $party = [], bool $perLine = false, string $and = ''): string
    {
        $none = 'CAST(NULL AS bigint)';
        $use = str_starts_with($use, 'CASE') ? $use : "'{$use}'";
        $header = match ($doc) {
            'erp_sales_invoices', 'erp_purchase_invoices' => ['d.cost_center_id', 'd.project_id'],
            default => [$none, $none],
        };
        $from = $perLine ? "{$doc} d JOIN {$this->lines($doc)} l ON l.src_record_id = d.id JOIN erp_items i ON i.id = l.item_id" : "{$doc} d";

        return 'SELECT '.implode(', ', [$account, $amount, $party['customer'] ?? $none, $party['supplier'] ?? $none, ...$header, $use])
            ."\nFROM {$from} WHERE CAST(:docstatus AS bigint) = 1 AND d.id = CAST(:id AS bigint) {$and}"
            .($perLine ? "\nGROUP BY l.account_id, d.company_id, d.cost_center_id, d.project_id" : '');
    }

    /** What a document's stock moves (already in the stock ledger) post: the stock's value, against the account used for $against. */
    private function stockEntries(string $doc, string $against, string $project = 'CAST(NULL AS bigint)'): array
    {
        $entry = fn (string $use, string $sign, string $project) => <<<SQL
            SELECT {$this->glAccount($use, sql: true)}, {$sign}(SELECT SUM(s.value) FROM erp_stock_ledger s WHERE s.voucher_type = '{$this->metas[$doc]->name}' AND s.voucher_id = d.id),
                CAST(NULL AS bigint), CAST(NULL AS bigint), CAST(NULL AS bigint), {$project}, {$use}
            FROM {$doc} d WHERE CAST(:docstatus AS bigint) = 1 AND d.id = CAST(:id AS bigint)
            SQL;

        return [$entry("'Stock'", '', $project), $entry($against, '-', $project)];
    }

    /** The account document d posts to: $own, or the first one used for this, the company's own before a shared one. */
    private function glAccount(string $use, ?string $own = null, bool $sql = false): string
    {
        $use = $sql ? $use : "'{$use}'";
        $first = "(SELECT a.id FROM erp_accounts a WHERE a.account_type = {$use} AND a.is_group IS NOT TRUE AND (a.company_id IS NULL OR a.company_id = d.company_id) ORDER BY a.company_id NULLS LAST, a.id LIMIT 1)";

        return $own ? "COALESCE({$own}, {$first})" : $first;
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
    private function orderState(string $doc, string $done, array $states, string $where, bool $billed = false): string
    {
        $percent = fn (string $column) => "COALESCE(ROUND(100 * SUM(LEAST(COALESCE({$column}, 0), qty)) / NULLIF(SUM(qty), 0), 2), 0)";
        // An order is also invoiced: $states are then nothing done, only invoiced, only delivered.
        [$set, $more, $state] = $billed
            ? ['billed = t.billed, ', $percent('billed_qty').' AS billed, ', "WHEN t.pct >= 100 AND t.billed >= 100 THEN 'Completed' WHEN t.billed >= 100 THEN '{$states[1]}' WHEN t.pct >= 100 THEN '{$states[2]}' ELSE '{$states[0]}'"]
            : ['', '', "WHEN t.pct >= 100 THEN '{$states[2]}' WHEN t.pct > 0 THEN '{$states[1]}' ELSE '{$states[0]}'"];

        return <<<SQL
            UPDATE {$doc} o SET progress = t.pct, {$set}state = CASE o.docstatus WHEN 2 THEN 'Cancelled' WHEN 3 THEN 'Closed' ELSE CASE {$state} END END
            FROM (SELECT src_record_id, {$more}{$percent($done)} AS pct FROM {$this->lines($doc)} GROUP BY src_record_id) t
            WHERE t.src_record_id = o.id AND o.id IN (SELECT id FROM {$doc} {$where}) AND o.docstatus > 0
            SQL;
    }

    /** An opportunity follows its quotations and what was ordered from them. */
    private function opportunityState(string $where): string
    {
        return <<<SQL
            UPDATE erp_opportunities o SET status = CASE
                WHEN EXISTS (SELECT 1 FROM erp_sales_order_lines n JOIN erp_sales_orders m ON m.id = n.src_record_id JOIN erp_quotations q ON q.id = n.quotation_id WHERE m.docstatus IN (1, 3) AND q.opportunity_id = o.id) THEN 'Converted'
                WHEN EXISTS (SELECT 1 FROM erp_quotations q WHERE q.docstatus = 1 AND q.opportunity_id = o.id) THEN 'Quotation'
                WHEN EXISTS (SELECT 1 FROM erp_quotations q WHERE q.docstatus = 3 AND q.opportunity_id = o.id) THEN 'Lost' ELSE 'Open' END
            WHERE o.id IN (SELECT id FROM erp_opportunities {$where})
            SQL;
    }

    /** Which lines of these assets' plans are posted. */
    private function bookPlan(string $where): string
    {
        return <<<SQL
            UPDATE erp_asset_lines s SET is_booked = EXISTS (SELECT 1 FROM erp_depreciation_lines n JOIN erp_depreciations m ON m.id = n.src_record_id WHERE m.docstatus = 1 AND n.plan_line_id = s.id)
            WHERE s.src_record_id IN (SELECT id FROM erp_assets {$where})
            SQL;
    }

    /** What these assets lost, what is left, and their state. */
    private function assetState(string $where): string
    {
        return <<<SQL
            UPDATE erp_assets o SET depreciated = t.lost, book_value = CASE WHEN o.docstatus = 1 AND t.gone IS NULL THEN o.cost - t.lost ELSE 0 END,
                state = CASE WHEN o.docstatus = 2 THEN 'Cancelled' WHEN t.gone IS NOT NULL THEN t.gone WHEN o.cost - t.lost <= COALESCE(o.salvage, 0) AND t.lost > 0 THEN 'Fully depreciated' WHEN t.lost > 0 THEN 'Partly depreciated' ELSE 'In use' END
            FROM (SELECT a.id, CASE WHEN a.is_existing THEN COALESCE(a.opening_depreciation, 0) ELSE 0 END + COALESCE((SELECT SUM(s.amount) FROM erp_asset_lines s WHERE s.src_record_id = a.id AND s.is_booked), 0) AS lost,
                (SELECT m.kind FROM erp_asset_disposal_lines n JOIN erp_asset_disposals m ON m.id = n.src_record_id WHERE m.docstatus = 1 AND n.asset_id = a.id LIMIT 1) AS gone FROM erp_assets a) t
            WHERE t.id = o.id AND o.id IN (SELECT id FROM erp_assets {$where}) AND o.docstatus > 0
            SQL;
    }

    /** What submitted payments paid of these invoices, and what is left. */
    private function invoiceState(string $doc, string $link, string $where): string
    {
        return <<<SQL
            UPDATE {$doc} o SET paid = t.paid, outstanding = CASE o.docstatus WHEN 1 THEN COALESCE(o.total, 0) - t.paid ELSE 0 END,
                state = CASE WHEN o.docstatus = 2 THEN 'Cancelled' WHEN COALESCE(o.total, 0) <= t.paid THEN 'Paid' WHEN t.paid > 0 THEN 'Partly paid' ELSE 'Unpaid' END
            FROM (SELECT v.id, COALESCE((SELECT SUM(l.amount) FROM erp_payment_lines l JOIN erp_payments m ON m.id = l.src_record_id WHERE m.docstatus = 1 AND l.{$link} = v.id), 0) AS paid FROM {$doc} v) t
            WHERE t.id = o.id AND o.id IN (SELECT id FROM {$doc} {$where}) AND o.docstatus > 0
            SQL;
    }

    /** How many of these work orders are made, and their state. */
    private function countMade(string $where): string
    {
        return <<<SQL
            UPDATE erp_work_orders o SET produced_qty = t.made, progress = COALESCE(ROUND(100 * t.made / NULLIF(o.make_qty, 0), 2), 0),
                state = CASE o.docstatus WHEN 2 THEN 'Cancelled' WHEN 3 THEN 'Closed' ELSE CASE WHEN t.made >= o.make_qty THEN 'Completed' WHEN t.made > 0 THEN 'In process' ELSE 'Not started' END END
            FROM (SELECT w.id, COALESCE((SELECT SUM(m.finished_qty) FROM erp_stock_entries m WHERE m.docstatus = 1 AND m.purpose = 'Manufacture' AND m.work_order_id = w.id), 0) AS made FROM erp_work_orders w) t
            WHERE t.id = o.id AND o.id IN (SELECT id FROM erp_work_orders {$where}) AND o.docstatus > 0
            SQL;
    }

    /** How much of their materials these work orders have used, by item. */
    private function countUsed(string $where): string
    {
        return <<<SQL
            UPDATE erp_work_order_lines s SET consumed_qty = COALESCE((SELECT SUM(n.qty) FROM erp_stock_entry_lines n JOIN erp_stock_entries m ON m.id = n.src_record_id
                WHERE m.docstatus = 1 AND m.purpose = 'Manufacture' AND m.work_order_id = s.src_record_id AND n.item_id = s.item_id), 0)
            WHERE s.src_record_id IN (SELECT id FROM erp_work_orders {$where})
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
                reserved_qty = v.reserved, ordered_qty = v.ordered, requested_qty = v.requested, planned_qty = v.planned, reserved_production_qty = v.production,
                projected_qty = v.qty + v.ordered + v.requested + v.planned - v.reserved - v.production, updated_at = CAST(CURRENT_TIMESTAMP AS timestamp)
            FROM (SELECT b.id,
                (SELECT COALESCE(SUM(s.qty), 0) FROM erp_stock_ledger s WHERE s.item_id = b.item_id AND s.warehouse_id = b.warehouse_id) AS qty,
                (SELECT COALESCE(SUM(s.value), 0) FROM erp_stock_ledger s WHERE s.item_id = b.item_id AND s.warehouse_id = b.warehouse_id) AS value,
                {$open('erp_sales_orders', 'delivered_qty')} AS reserved,
                {$open('erp_purchase_orders', 'received_qty')} AS ordered,
                {$open('erp_material_requests', 'ordered_qty')} AS requested,
                (SELECT COALESCE(SUM(GREATEST(d.make_qty - COALESCE(d.produced_qty, 0), 0)), 0) FROM erp_work_orders d WHERE d.docstatus = 1 AND d.make_item_id = b.item_id AND d.warehouse_id = b.warehouse_id) AS planned,
                (SELECT COALESCE(SUM(GREATEST(l.qty - COALESCE(l.consumed_qty, 0), 0)), 0) FROM erp_work_order_lines l JOIN erp_work_orders d ON d.id = l.src_record_id
                    WHERE d.docstatus = 1 AND COALESCE(d.produced_qty, 0) < d.make_qty AND l.item_id = b.item_id AND d.source_warehouse_id = b.warehouse_id) AS production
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

        $terms = 'd.terms_id, d.terms';
        $sold = 'd.customer_id, d.sales_person_id, d.project_id';
        $this->next('erp_quotations', 'erp_sales_orders', 'Sales order', "d.customer_id, {$line}, l.qty, {$price}, {$terms}, d.id AS quotation_id");
        $this->next('erp_sales_orders', 'erp_delivery_notes', 'Delivery note', "{$sold}, {$at}, {$line}, {$left('delivered_qty')}, {$price}, l.id AS order_line_id", $still('delivered_qty'));
        $this->next('erp_material_requests', 'erp_rfqs', 'Request for quotation', "d.required_by, {$line}, {$left('ordered_qty')}, l.id AS request_line_id", $still('ordered_qty'));
        $this->next('erp_material_requests', 'erp_purchase_orders', 'Purchase order', "d.required_by, {$at}, {$line}, {$left('ordered_qty')}, (SELECT buying_price FROM erp_items WHERE id = l.item_id) AS price, l.id AS request_line_id", $still('ordered_qty'));
        $this->next('erp_rfqs', 'erp_supplier_quotations', 'Supplier quotation', "{$line}, l.qty, l.request_line_id");
        $this->next('erp_supplier_quotations', 'erp_purchase_orders', 'Purchase order', "d.supplier_id, {$line}, l.qty, {$price}, l.request_line_id, d.id AS supplier_quotation_id");
        $this->next('erp_purchase_orders', 'erp_purchase_receipts', 'Purchase receipt', "d.supplier_id, d.project_id, {$at}, {$line}, {$left('received_qty')}, {$price}, l.id AS order_line_id", $still('received_qty'));

        $this->next('erp_sales_orders', 'erp_sales_invoices', 'Sales invoice', "{$sold}, {$line}, {$left('billed_qty')}, {$price}, {$terms}, l.id AS order_line_id", $still('billed_qty'));
        $this->next('erp_delivery_notes', 'erp_sales_invoices', 'Sales invoice', "{$sold}, {$line}, {$left('billed_qty')}, {$price}, l.order_line_id, l.id AS note_line_id", $still('billed_qty'));
        $this->next('erp_purchase_orders', 'erp_purchase_invoices', 'Purchase invoice', "d.supplier_id, d.project_id, {$line}, {$left('billed_qty')}, {$price}, {$terms}, l.id AS order_line_id", $still('billed_qty'));
        $this->next('erp_purchase_receipts', 'erp_purchase_invoices', 'Purchase invoice', "d.supplier_id, d.project_id, {$line}, {$left('billed_qty')}, {$price}, l.order_line_id, l.id AS receipt_line_id", $still('billed_qty'));
        $this->next('erp_timesheets', 'erp_sales_invoices', 'Sales invoice', "d.customer_id, d.project_id, t.item_id, i.uom_id, {$left('billed_qty')}, l.price, l.id AS timesheet_line_id", 'AND l.is_billable '.$still('billed_qty'),
            join: 'LEFT JOIN erp_activity_types t ON t.id = l.activity_type_id LEFT JOIN erp_items i ON i.id = t.item_id');
        $this->next('erp_sales_invoices', 'erp_payments', 'Payment', "d.customer_id, 'Receive' AS payment_type, d.id AS sales_invoice_id, d.outstanding AS amount", 'AND d.outstanding > 0', lines: false);
        $this->next('erp_purchase_invoices', 'erp_payments', 'Payment', "d.supplier_id, 'Pay' AS payment_type, d.id AS purchase_invoice_id, d.outstanding AS amount", 'AND d.outstanding > 0', lines: false);

        $this->next('erp_boms', 'erp_work_orders', 'Work order', 'd.item_id AS make_item_id, d.id AS bom_id, d.qty AS make_qty', lines: false);
        $this->next('erp_work_orders', 'erp_stock_entries', 'Manufacture', "'Manufacture' AS purpose, d.id AS work_order_id, GREATEST(d.make_qty - COALESCE(d.produced_qty, 0), 0) AS finished_qty, d.source_warehouse_id AS from_warehouse_id, d.warehouse_id AS to_warehouse_id, d.project_id, {$line}, {$left('consumed_qty')}", 'AND COALESCE(d.produced_qty, 0) < d.make_qty');
        $this->next('erp_work_orders', 'erp_material_requests', 'Material request', "d.source_warehouse_id AS warehouse_id, d.planned_start AS required_by, {$line}, {$left('consumed_qty')}", $still('consumed_qty'));
        $this->next('erp_work_orders', 'erp_job_cards', 'Job card', 'd.id AS work_order_id', lines: false);

        $from = 'd.territory_id, d.sales_person_id';
        $this->next('erp_leads', 'erp_customers', 'Customer', "COALESCE(d.company_name, d.name) AS name, CASE WHEN d.company_name IS NULL THEN 'Individual' ELSE 'Company' END AS customer_type, d.email, d.phone, d.address, {$from}, d.id AS lead_id", lines: false, open: 'd.customer_id IS NULL', when: 'customer_id == null');
        $this->next('erp_leads', 'erp_opportunities', 'Opportunity', 'COALESCE(d.company_name, d.name) AS title, d.id AS lead_id, d.customer_id, d.source_id, d.campaign_id, d.sales_person_id', lines: false, open: "d.status <> 'Do not contact'", when: 'status != "Do not contact"');
        $this->next('erp_opportunities', 'erp_quotations', 'Quotation', "COALESCE(d.customer_id, x.customer_id) AS customer_id, {$line}, l.qty, l.price, l.discount, d.id AS opportunity_id",
            join: 'LEFT JOIN erp_opportunity_lines l ON l.src_record_id = d.id LEFT JOIN erp_leads x ON x.id = d.lead_id', lines: false, open: "d.status IN ('Open', 'Quotation')", when: 'status == "Open" || status == "Quotation"');

        // One asset at a time, of the first line that has some left to register.
        $rest = 'i.is_fixed_asset AND l.qty > (SELECT COUNT(*) FROM erp_assets n WHERE n.purchase_line_id = l.id AND n.docstatus < 2)';
        $this->next('erp_purchase_invoices', 'erp_assets', 'Asset', 'd.supplier_id, d.cost_center_id, d.posting_date AS available_from, i.name, i.id AS asset_item_id, ROUND(l.amount / l.qty, 2) AS cost, l.id AS purchase_line_id',
            "AND l.id = (SELECT MIN(l.id) FROM erp_purchase_invoice_lines l JOIN erp_items i ON i.id = l.item_id WHERE l.src_record_id = d.id AND {$rest})", 'JOIN erp_items i ON i.id = l.item_id');
        $this->next('erp_asset_disposals', 'erp_sales_invoices', 'Sales invoice', 'i.id AS item_id, i.uom_id, 1 AS qty, l.value AS price, l.id AS disposal_line_id', "AND d.kind = 'Sold'", 'JOIN erp_assets a ON a.id = l.asset_id LEFT JOIN erp_items i ON i.id = a.asset_item_id');

        // Items with a default bill of materials are made, the others are bought.
        $bom = 'SELECT m.id FROM erp_boms m WHERE m.item_id = i.id AND m.docstatus = 1 AND m.is_default ORDER BY m.id DESC LIMIT 1';
        $this->runningLow('erp_reorder', 'Items to reorder', 'Items to buy that a warehouse is expected to run low on. Tick some and press Material request.', 'CAST(NULL AS bigint)', "NOT EXISTS ({$bom})");
        $this->button($this->metas['erp_reorder'], 'erp_material_requests', 'Material request');
        $this->runningLow('erp_to_make', 'Items to make', 'Items with a bill of materials that a warehouse is expected to run low on. Tick one and press Work order.', "({$bom})", "EXISTS ({$bom})", 'make_item_id', 'make_qty', 'u.name AS unit');
        $this->button($this->metas['erp_to_make'], 'erp_work_orders', 'Work order');
    }

    private function runningLow(string $code, string $name, string $description, string $bom, string $which, string $item = 'item_id', string $qty = 'qty', string $unit = 'i.uom_id'): void
    {
        $this->params($this->meta($code, $name, 'datagrid', ['description' => $description, 'query_string' => <<<SQL
            SELECT b.id, b.item_id AS {$item}, i.name AS item, {$unit}, b.warehouse_id, w.name AS warehouse, b.actual_qty, b.projected_qty, COALESCE(i.reorder_level, 0) AS reorder_level,
                GREATEST(COALESCE(i.reorder_qty, 0), COALESCE(i.reorder_level, 0) - b.projected_qty) AS {$qty}, {$bom} AS bom_id
            FROM erp_bins b JOIN erp_items i ON i.id = b.item_id JOIN erp_warehouses w ON w.id = b.warehouse_id LEFT JOIN erp_uoms u ON u.id = i.uom_id
            WHERE b.projected_qty < COALESCE(i.reorder_level, 0) AND {$which} AND {$this->company('b')}
            SQL]), [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['item', 'Item', 'string', ['is_label' => true, 'is_criteria' => true]], ['warehouse', 'Warehouse', 'string', ['is_criteria' => true]],
            ['actual_qty', 'In stock', 'decimal'], ['projected_qty', 'Projected', 'decimal'], ['reorder_level', 'Reorder level', 'decimal'], [$qty, 'Needed', 'decimal'],
            [$item, 'Item ID', 'integer', ['is_show' => false]], ['warehouse_id', 'Warehouse ID', 'integer', ['is_show' => false]], ...($unit === 'i.uom_id' ? [['uom_id', 'Unit ID', 'integer', ['is_show' => false]]] : [['unit', 'Unit', 'string']]), ['bom_id', 'Bill of materials ID', 'integer', ['is_show' => false]],
        ]);
    }

    /** Keeps a query's table to the records of the company it is run in, and to those of none. */
    private function company(string $alias): string
    {
        return "({$alias}.company_id IS NULL OR {$alias}.company_id = CAST(:current_company_id AS bigint))";
    }

    /** $lines false: a row per document instead of per line. $open and $when: which records have the button, for those that aren't submitted. */
    private function next(string $from, string $to, string $label, string $columns, string $and = '', string $join = '', bool $lines = true, string $open = 'd.docstatus = 1', string $when = 'docstatus == 1'): void
    {
        [$join, $order] = $lines ? ["JOIN {$this->lines($from)} l ON l.src_record_id = d.id {$join}", 'l.id'] : [$join, 'd.id'];
        $get = $this->query($this->one($from).'_to_'.substr($to, 4), "{$this->metas[$from]->name} to {$this->metas[$to]->name}", 'get',
            "SELECT {$columns}\nFROM {$from} d {$join}\nWHERE d.id = CAST(:id AS bigint) AND {$open} {$and}\nORDER BY {$order}", ['id']);
        $this->button($this->metas[$from], $to, $label, $get, $when);
    }

    private function button(Meta $grid, string $to, string $label, ?Meta $get = null, ?string $when = null): void
    {
        MetaAction::updateOrCreate(['grid_meta_id' => $grid->id, 'action' => 'consolidate', 'form_meta_id' => $this->metas[$to]->id], [
            'label' => $label, 'icon_cls' => 'file', 'get_meta_id' => $get?->id, 'needs_row' => true, 'show_in_toolbar' => true, 'show_in_row' => false, 'order_number' => 10,
            'json_config' => array_filter(['params' => ['id' => 'id'], 'when' => $when]),
        ]);
    }

    // ---- Reports --------------------------------------------------------------------------------

    private function reports(): void
    {
        $money = fn (string $field, string $label, bool $sum = true) => [$field, $label, 'decimal', ['render_type' => 'money', 'json_config' => $sum ? ['aggregate' => 'sum'] : []]];
        $period = [['from_date', 'From', 'date', ['is_show' => false, 'is_criteria' => true]], ['to_date', 'To', 'date', ['is_show' => false, 'is_criteria' => true]]];
        $filter = fn (string $field, string $label, string $code) => [$field, $label, 'integer', ['is_show' => false] + $this->lookup($code, true)];
        $is = fn (string ...$fields) => implode('', array_map(fn (string $f) => " AND (:{$f} IS NULL OR e.{$f} = CAST(:{$f} AS bigint))", $fields));
        $until = '(:to_date IS NULL OR e.posting_date <= CAST(:to_date AS date))';
        $since = '(:from_date IS NULL OR e.posting_date >= CAST(:from_date AS date))';
        $entries = "erp_gl_entries e JOIN erp_accounts a ON a.id = e.account_id WHERE {$this->company('e')}";

        $this->statement('erp_general_ledger', 'General ledger', 'Every posting by account. The balance counts what was posted before the period too.', <<<SQL
            SELECT x.* FROM (SELECT e.id, concat_ws(' ', a.number, a.name) AS account, e.posting_date, e.voucher_type, e.voucher_no, COALESCE(c.name, s.name) AS party, e.remarks, e.debit, e.credit,
                SUM(e.debit - e.credit) OVER (PARTITION BY e.account_id ORDER BY e.posting_date, e.id) AS balance
                FROM erp_gl_entries e JOIN erp_accounts a ON a.id = e.account_id LEFT JOIN erp_customers c ON c.id = e.customer_id LEFT JOIN erp_suppliers s ON s.id = e.supplier_id
                WHERE {$this->company('e')} AND {$until}{$is('account_id', 'customer_id', 'supplier_id', 'cost_center_id', 'project_id')}) x
            WHERE (:from_date IS NULL OR x.posting_date >= CAST(:from_date AS date))
            SQL, ['account'], [['field' => 'posting_date', 'dir' => 'asc'], ['field' => 'id', 'dir' => 'asc']], [
            ['account', 'Account', 'string'], ['posting_date', 'Date', 'date'], ['voucher_type', 'Document', 'string'], ['voucher_no', 'Number', 'string'], ['party', 'Party', 'string'], ['remarks', 'Remarks', 'string'],
            $money('debit', 'Debit'), $money('credit', 'Credit'), $money('balance', 'Balance', false), ...$period,
            $filter('account_id', 'Account', 'erp_accounts'), $filter('customer_id', 'Customer', 'erp_customers'), $filter('supplier_id', 'Supplier', 'erp_suppliers'), $filter('cost_center_id', 'Cost center', 'erp_cost_centers'), $filter('project_id', 'Project', 'erp_projects'),
        ]);

        $this->statement('erp_trial_balance', 'Trial balance', 'What each account had, what was posted to it in the period, and what it has. Debit and credit add up to the same.', <<<SQL
            SELECT a.id, a.root_type, concat_ws(' ', a.number, a.name) AS account,
                COALESCE(SUM(e.debit - e.credit) FILTER (WHERE NOT {$since}), 0) AS opening, COALESCE(SUM(e.debit) FILTER (WHERE {$since}), 0) AS debit,
                COALESCE(SUM(e.credit) FILTER (WHERE {$since}), 0) AS credit, SUM(e.debit - e.credit) AS closing
            FROM {$entries} AND {$until} GROUP BY a.id, a.root_type, a.number, a.name
            SQL, ['root_type'], [['field' => 'account', 'dir' => 'asc']], [
            ['root_type', 'Kind', 'string'], ['account', 'Account', 'string'], $money('opening', 'Opening'), $money('debit', 'Debit'), $money('credit', 'Credit'), $money('closing', 'Closing'), ...$period,
        ]);

        $this->statement('erp_profit_loss', 'Profit and loss', 'Income less expenses in the period. The grand total is the profit.', <<<SQL
            SELECT a.id, CASE a.root_type WHEN 'Income' THEN '1. Income' ELSE '2. Expenses' END AS kind, concat_ws(' ', a.number, a.name) AS account, SUM(e.credit - e.debit) AS amount
            FROM {$entries} AND a.root_type IN ('Income', 'Expense') AND {$since} AND {$until}{$is('cost_center_id', 'project_id')} GROUP BY a.id, a.root_type, a.number, a.name
            SQL, ['kind'], [['field' => 'account', 'dir' => 'asc']], [
            ['kind', 'Kind', 'string'], ['account', 'Account', 'string'], $money('amount', 'Amount'), ...$period, $filter('cost_center_id', 'Cost center', 'erp_cost_centers'), $filter('project_id', 'Project', 'erp_projects'),
        ]);

        $this->statement('erp_balance_sheet', 'Balance sheet', 'What we have and whose it is, on a day. Both columns add up to the same.', <<<SQL
            SELECT x.id, x.kind, x.account, CASE WHEN x.kind = '1. Assets' THEN x.balance END AS assets, CASE WHEN x.kind <> '1. Assets' THEN -x.balance END AS liabilities FROM (
            SELECT a.id, CASE a.root_type WHEN 'Asset' THEN '1. Assets' WHEN 'Liability' THEN '2. Liabilities' ELSE '3. Equity' END AS kind, concat_ws(' ', a.number, a.name) AS account, SUM(e.debit - e.credit) AS balance
            FROM {$entries} AND a.root_type IN ('Asset', 'Liability', 'Equity') AND {$until} GROUP BY a.id, a.root_type, a.number, a.name
            UNION ALL
            SELECT 0, '3. Equity', 'Profit so far', SUM(e.debit - e.credit) FROM {$entries} AND a.root_type IN ('Income', 'Expense') AND {$until} HAVING COUNT(*) > 0
            ) x
            SQL, ['kind'], [['field' => 'account', 'dir' => 'asc']], [
            ['kind', 'Kind', 'string'], ['account', 'Account', 'string'], $money('assets', 'Assets'), $money('liabilities', 'Liabilities and equity'), ['to_date', 'On', 'date', ['is_show' => false, 'is_criteria' => true]],
        ]);

        foreach ([
            'receivable' => ['Accounts receivable', 'What customers owe us, by how late it is.', 'erp_sales_invoices', 'customer_id', 'erp_customers', 'Customer', 'Receive', 'Receivable', 'e.debit - e.credit'],
            'payable' => ['Accounts payable', 'What we owe suppliers, by how late it is.', 'erp_purchase_invoices', 'supplier_id', 'erp_suppliers', 'Supplier', 'Pay', 'Payable', 'e.credit - e.debit'],
        ] as $key => [$name, $description, $invoices, $party, $parties, $label, $type, $use, $amount]) {
            $age = fn (string $test, string $as) => "CASE WHEN x.late {$test} THEN x.amount END AS {$as}";
            $this->statement("erp_{$key}", $name, "{$description} Advances and journal entries count as not due.", <<<SQL
                SELECT p.name AS party, x.doc_no, x.posting_date, x.due_date, GREATEST(x.late, 0) AS late, x.amount, {$age('<= 0', 'not_due')}, {$age('BETWEEN 1 AND 30', 'd30')}, {$age('BETWEEN 31 AND 60', 'd60')}, {$age('BETWEEN 61 AND 90', 'd90')}, {$age('> 90', 'older')}
                FROM (
                SELECT e.{$party} AS party_id, e.doc_no, e.posting_date, COALESCE(e.due_date, e.posting_date) AS due_date, CAST(:today AS date) - COALESCE(e.due_date, e.posting_date) AS late, e.outstanding AS amount
                FROM {$invoices} e WHERE e.docstatus = 1 AND e.outstanding <> 0 AND {$this->company('e')}
                UNION ALL
                SELECT e.{$party}, e.doc_no, e.posting_date, CAST(NULL AS date), 0, -e.unallocated FROM erp_payments e WHERE e.docstatus = 1 AND e.payment_type = '{$type}' AND e.unallocated <> 0 AND {$this->company('e')}
                UNION ALL
                SELECT e.{$party}, e.voucher_no, e.posting_date, CAST(NULL AS date), 0, SUM({$amount}) FROM {$entries} AND a.account_type = '{$use}' AND e.voucher_type = '{$this->metas['erp_journals']->name}'
                GROUP BY e.{$party}, e.voucher_no, e.posting_date HAVING SUM({$amount}) <> 0
                ) x JOIN {$parties} p ON p.id = x.party_id WHERE (:{$party} IS NULL OR x.party_id = CAST(:{$party} AS bigint))
                SQL, ['party'], [['field' => 'posting_date', 'dir' => 'asc']], [
                ['party', $label, 'string'], ['doc_no', 'Number', 'string'], ['posting_date', 'Date', 'date'], ['due_date', 'Due', 'date'], ['late', 'Days late', 'integer'],
                $money('amount', 'Outstanding'), $money('not_due', 'Not due'), $money('d30', '1-30 days'), $money('d60', '31-60 days'), $money('d90', '61-90 days'), $money('older', 'Over 90 days'), $filter($party, $label, $parties),
            ], id: false);
        }

        $task = 'FROM erp_tasks t WHERE t.project_id = p.id';
        $posted = fn (string $root, string $amount) => "COALESCE((SELECT SUM({$amount}) FROM erp_gl_entries e JOIN erp_accounts a ON a.id = e.account_id WHERE e.project_id = p.id AND a.root_type = '{$root}'), 0)";
        $this->params($this->meta('erp_project_summary', 'Project summary', 'datagrid', [
            'description' => 'How far each project is and what it brings in: what is posted to its accounts, less the cost of the hours on it.',
            'query_string' => <<<SQL
                SELECT x.*, x.income - x.costs - x.time_cost AS margin FROM (
                SELECT p.id, p.name, p.status, p.customer_id, p.end_date, p.estimated_cost, (SELECT COUNT(*) {$task} AND t.status NOT IN ('Completed', 'Cancelled')) AS open_tasks,
                    COALESCE((SELECT ROUND(SUM(COALESCE(t.weight, 1) * CASE t.status WHEN 'Completed' THEN 100 ELSE COALESCE(t.progress, 0) END) / NULLIF(SUM(COALESCE(t.weight, 1)), 0), 1) {$task} AND t.status <> 'Cancelled'), 0) AS progress,
                    COALESCE((SELECT SUM(t.total_hours) FROM erp_timesheets t WHERE t.project_id = p.id AND t.docstatus = 1), 0) AS hours,
                    {$posted('Income', 'e.credit - e.debit')} AS income, {$posted('Expense', 'e.debit - e.credit')} AS costs,
                    COALESCE((SELECT SUM(t.cost_total) FROM erp_timesheets t WHERE t.project_id = p.id AND t.docstatus = 1), 0) AS time_cost
                FROM erp_projects p WHERE {$this->company('p')}) x
                SQL,
        ]), [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]], ['name', 'Project', 'string', ['is_label' => true, 'is_criteria' => true]],
            ['status', 'Status', 'string', ['is_criteria' => true, 'render_type' => 'status']], ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)], ['end_date', 'Ends', 'date'],
            ['progress', 'Progress %', 'decimal'], ['open_tasks', 'Open tasks', 'integer'], ['hours', 'Hours', 'decimal'], $money('estimated_cost', 'Estimated cost'),
            $money('income', 'Income'), $money('costs', 'Costs'), $money('time_cost', 'Cost of hours'), $money('margin', 'Margin'),
        ]);
        $this->moreReports($money);
    }

    private function moreReports(callable $money): void
    {
        $this->statement('erp_asset_register', 'Asset register', 'What we have, what it cost and what is left of it now.', <<<SQL
            SELECT e.id, c.name AS category, e.doc_no, e.name, l.name AS location, p.name AS employee, e.available_from, e.state, e.cost, e.depreciated, e.book_value
            FROM erp_assets e JOIN erp_asset_categories c ON c.id = e.category_id LEFT JOIN erp_asset_locations l ON l.id = e.location_id LEFT JOIN erp_employees p ON p.id = e.employee_id
            WHERE e.docstatus = 1 AND e.state NOT IN ('Sold', 'Scrapped') AND {$this->company('e')}
            SQL, ['category'], [['field' => 'doc_no', 'dir' => 'asc']], [
            ['category', 'Category', 'string'], ['doc_no', 'Number', 'string'], ['name', 'Name', 'string'], ['location', 'Location', 'string'], ['employee', 'Used by', 'string'], ['available_from', 'In use from', 'date'], ['state', 'Progress', 'string'],
            $money('cost', 'Cost'), $money('depreciated', 'Depreciated'), $money('book_value', 'Value now'),
        ]);

        $id = ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]];
        $this->params($this->meta('erp_campaign_results', 'Campaign results', 'datagrid', [
            'description' => 'What each campaign brought in: its leads, their opportunities, and what was ordered from them.',
            'query_string' => <<<SQL
                SELECT e.id, e.name, e.cost, (SELECT COUNT(*) FROM erp_leads l WHERE l.campaign_id = e.id) AS leads, (SELECT COUNT(*) FROM erp_leads l WHERE l.campaign_id = e.id AND l.status = 'Converted') AS converted,
                    (SELECT COUNT(*) FROM erp_opportunities o WHERE o.campaign_id = e.id) AS opportunities, (SELECT COUNT(*) FROM erp_opportunities o WHERE o.campaign_id = e.id AND o.status = 'Converted') AS won,
                    COALESCE((SELECT SUM(l.amount) FROM erp_sales_order_lines l JOIN erp_sales_orders s ON s.id = l.src_record_id JOIN erp_quotations q ON q.id = l.quotation_id JOIN erp_opportunities o ON o.id = q.opportunity_id
                        WHERE o.campaign_id = e.id AND s.docstatus IN (1, 3)), 0) AS ordered
                FROM erp_campaigns e WHERE {$this->company('e')}
                SQL,
        ]), [$id, ['name', 'Campaign', 'string', ['is_label' => true, 'is_criteria' => true]], $money('cost', 'Cost'), ['leads', 'Leads', 'integer'], ['converted', 'Became customers', 'integer'],
            ['opportunities', 'Opportunities', 'integer'], ['won', 'Won', 'integer'], $money('ordered', 'Ordered')]);

        $now = 'CAST(CURRENT_TIMESTAMP AS timestamp)';
        $this->params($this->meta('erp_late_issues', 'Late issues', 'datagrid', [
            'description' => 'Open issues not answered or solved in the time promised.',
            'query_string' => <<<SQL
                SELECT e.id, e.doc_no, e.subject, e.customer_id, e.priority, e.status, e.employee_id, e.answer_by, e.solve_by,
                    CASE WHEN e.solve_by < {$now} THEN 'Solving' ELSE 'Answering' END AS late
                FROM erp_issues e WHERE e.status NOT IN ('Resolved', 'Closed') AND (e.solve_by < {$now} OR (e.answered_at IS NULL AND e.answer_by < {$now})) AND {$this->company('e')}
                SQL,
        ]), [$id, ['doc_no', 'Number', 'string', ['is_criteria' => true]], ['subject', 'Subject', 'string', ['is_label' => true, 'is_criteria' => true]], ['customer_id', 'Customer', 'integer', $this->lookup('erp_customers', true)],
            ['priority', 'Priority', 'string', ['is_criteria' => true]], ['status', 'Status', 'string', ['render_type' => 'status']], ['employee_id', 'Assigned to', 'integer', $this->lookup('erp_employees', true)],
            ['late', 'Late in', 'string'], ['answer_by', 'Answer by', 'datetime'], ['solve_by', 'Solve by', 'datetime']]);
    }

    private function statement(string $code, string $name, string $description, string $sql, array $groups, array $sort, array $params, bool $id = true): void
    {
        $statement = $this->meta($code, $name, 'statement', ['description' => $description, 'query_string' => $sql, 'json_config' => ['group_by' => $groups, 'sort' => $sort]]);
        $this->params($statement, [...($id ? [['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]]] : []), ...$params]);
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
        $owed = $kpi + $sum('outstanding', 'Outstanding') + ['filters' => [$submitted]] + $money;
        $monthly = fn (string $label) => ['type' => 'column', 'x' => 'posting_date', 'bucket' => 'month'] + $sum('net_total', $label) + ['filters' => [$submitted]] + $dated + $money;
        $this->dashboard('erp_accounts_overview', 'Accounts overview', [
            ['receivable', 'Customers owe', 'erp_sales_invoices', $owed, 4, 1],
            ['payable', 'We owe', 'erp_purchase_invoices', $owed, 4, 1],
            ['received', 'Received', 'erp_payments', $kpi + $sum('amount', 'Received') + ['filters' => [$submitted, ['column' => 'payment_type', 'op' => '=', 'value' => 'Receive']]] + $dated + $money, 4, 1],
            ['sales', 'Invoiced by month', 'erp_sales_invoices', $monthly('Invoiced'), 6, 2],
            ['purchases', 'Bills by month', 'erp_purchase_invoices', $monthly('Bills'), 6, 2],
            ['sales_state', 'Sales invoices by progress', 'erp_sales_invoices', ['type' => 'donut', 'x' => 'state'] + $count('Invoices'), 6, 2],
            ['purchase_state', 'Purchase invoices by progress', 'erp_purchase_invoices', ['type' => 'donut', 'x' => 'state'] + $count('Invoices'), 6, 2],
        ]);
        $this->dashboard('erp_manufacturing_overview', 'Manufacturing overview', [
            ['open', 'Open work orders', 'erp_work_orders', $kpi + $count('Open work orders') + ['filters' => [$submitted, ['column' => 'progress', 'op' => '<', 'value' => '100']]], 6, 1],
            ['made', 'Made', 'erp_work_orders', $kpi + $sum('produced_qty', 'Made'), 6, 1],
            ['by_state', 'Work orders by progress', 'erp_work_orders', ['type' => 'donut', 'x' => 'state'] + $count('Work orders'), 6, 2],
            ['by_item', 'Made by item', 'erp_work_orders', ['type' => 'bar'] + $by('make_item_id', 'erp_items') + $sum('produced_qty', 'Made') + ['limit' => 10], 6, 2],
        ]);
        $open = ['filters' => [['column' => 'status', 'op' => '=', 'value' => 'Open']]];
        $this->dashboard('erp_projects_overview', 'Projects overview', [
            ['open', 'Open projects', 'erp_projects', $kpi + $count('Open projects') + $open, 4, 1],
            ['hours', 'Hours', 'erp_timesheets', $kpi + $sum('total_hours', 'Hours') + ['filters' => [$submitted]] + $dated, 4, 1],
            ['to_bill', 'Hours sold', 'erp_timesheets', $kpi + $sum('total', 'Hours sold') + ['filters' => [$submitted]] + $dated + $money, 4, 1],
            ['tasks', 'Tasks by status', 'erp_tasks', ['type' => 'donut', 'x' => 'status'] + $count('Tasks'), 6, 2],
            ['by_employee', 'Hours by employee', 'erp_timesheets', ['type' => 'bar'] + $by('employee_id', 'erp_employees') + $sum('total_hours', 'Hours') + ['filters' => [$submitted], 'limit' => 10] + $dated, 6, 2],
        ]);
        $not = fn (string $column, string ...$values) => array_map(fn (string $v) => ['column' => $column, 'op' => '!=', 'value' => $v], $values);
        $pipeline = ['filters' => $not('status', 'Converted', 'Lost', 'Closed')];
        $this->dashboard('erp_crm_overview', 'CRM overview', [
            ['leads', 'New leads', 'erp_leads', $kpi + $count('New leads') + ['filters' => [['column' => 'status', 'op' => '=', 'value' => 'New']]], 4, 1],
            ['pipeline', 'Open opportunities', 'erp_opportunities', $kpi + $sum('total', 'Open opportunities') + $pipeline + $money, 4, 1],
            ['likely', 'Likely to come', 'erp_opportunities', $kpi + $sum('weighted', 'Likely to come') + $pipeline + $money, 4, 1],
            ['by_stage', 'Open opportunities by stage', 'erp_opportunities', ['type' => 'bar'] + $by('stage_id', 'erp_sales_stages') + $sum('total', 'Amount') + $pipeline + $money, 6, 2],
            ['by_source', 'Leads by source', 'erp_leads', ['type' => 'donut'] + $by('source_id', 'erp_lead_sources') + $count('Leads'), 6, 2],
            ['by_status', 'Opportunities by status', 'erp_opportunities', ['type' => 'donut', 'x' => 'status'] + $count('Opportunities'), 6, 2],
            ['lost', 'Lost because', 'erp_opportunities', ['type' => 'bar'] + $by('lost_reason_id', 'erp_lost_reasons') + $count('Lost') + ['filters' => [['column' => 'status', 'op' => '=', 'value' => 'Lost']]], 6, 2],
        ]);
        $this->dashboard('erp_assets_overview', 'Assets overview', [
            ['value', 'Value now', 'erp_assets', $kpi + $sum('book_value', 'Value now') + ['filters' => [$submitted]] + $money, 4, 1],
            ['count', 'Assets', 'erp_assets', $kpi + $count('Assets') + ['filters' => [$submitted, ...$not('state', 'Sold', 'Scrapped')]], 4, 1],
            ['repairs', 'Being repaired', 'erp_asset_repairs', $kpi + $count('Being repaired') + ['filters' => [['column' => 'status', 'op' => '=', 'value' => 'Pending']]], 4, 1],
            ['by_category', 'Value by category', 'erp_assets', ['type' => 'donut'] + $by('category_id', 'erp_asset_categories') + $sum('book_value', 'Value') + ['filters' => [$submitted]] + $money, 6, 2],
            ['by_month', 'Depreciation by month', 'erp_depreciations', ['type' => 'column', 'x' => 'posting_date', 'bucket' => 'month'] + $sum('total', 'Depreciation') + ['filters' => [$submitted]] + $dated + $money, 6, 2],
        ]);
        $this->dashboard('erp_support_overview', 'Support overview', [
            ['open', 'Open issues', 'erp_issues', $kpi + $count('Open issues') + $open, 6, 1],
            ['claims', 'Open warranty claims', 'erp_warranty_claims', $kpi + $count('Open warranty claims') + $open, 6, 1],
            ['by_month', 'Issues by month', 'erp_issues', ['type' => 'column', 'x' => 'opened_at', 'bucket' => 'month'] + $count('Issues'), 8, 2],
            ['by_priority', 'Issues by priority', 'erp_issues', ['type' => 'donut', 'x' => 'priority'] + $count('Issues'), 4, 2],
            ['by_type', 'Issues by type', 'erp_issues', ['type' => 'bar'] + $by('issue_type_id', 'erp_issue_types') + $count('Issues'), 12, 2],
        ]);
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
            'erp_selling_overview' => 'chart', 'erp_quotations' => 'file', 'erp_sales_orders' => 'cart', 'erp_delivery_notes' => 'package', 'erp_sales_invoices' => 'receipt', 'erp_customers' => 'users',
        ], ['erp_items', 'erp_customer_groups', 'erp_territories', 'erp_sales_persons', 'erp_taxes', 'erp_terms']);
        $this->app('erp_buying', 'Buying', 'Requests, purchase orders and receipts.', [
            'erp_buying_overview' => 'chart', 'erp_material_requests' => 'clipboard', 'erp_rfqs' => 'mail', 'erp_supplier_quotations' => 'file', 'erp_purchase_orders' => 'cart', 'erp_purchase_receipts' => 'package', 'erp_purchase_invoices' => 'receipt', 'erp_reorder' => 'bell', 'erp_suppliers' => 'users',
        ], ['erp_items', 'erp_supplier_groups', 'erp_taxes', 'erp_terms']);
        $this->app('erp_stock', 'Stock', 'What is in each warehouse, and every movement.', [
            'erp_stock_overview' => 'chart', 'erp_bins' => 'boxes', 'erp_stock_ledger' => 'book', 'erp_stock_entries' => 'truck', 'erp_stock_counts' => 'clipboard', 'erp_delivery_notes' => 'package', 'erp_purchase_receipts' => 'package', 'erp_reorder' => 'bell',
        ], ['erp_items', 'erp_item_groups', 'erp_brands', 'erp_uoms', 'erp_warehouses']);
        $this->app('erp_accounting', 'Accounts', 'Invoices, payments, the ledger and what it adds up to.', [
            'erp_accounts_overview' => 'chart', 'erp_sales_invoices' => 'receipt', 'erp_purchase_invoices' => 'file', 'erp_payments' => 'money', 'erp_journals' => 'archive',
            'erp_general_ledger' => 'book', 'erp_trial_balance' => 'layers', 'erp_profit_loss' => 'chart', 'erp_balance_sheet' => 'database', 'erp_receivable' => 'coins', 'erp_payable' => 'coins',
        ], ['erp_accounts', 'erp_gl_entries', 'erp_cost_centers', 'erp_payment_modes', 'erp_taxes', 'erp_fiscal_years', 'erp_customers', 'erp_suppliers']);
        $this->app('erp_manufacturing', 'Manufacturing', 'What items are made of, and making them.', [
            'erp_manufacturing_overview' => 'chart', 'erp_to_make' => 'bell', 'erp_work_orders' => 'tool', 'erp_job_cards' => 'clock', 'erp_stock_entries' => 'truck', 'erp_boms' => 'layers',
        ], ['erp_items', 'erp_operations', 'erp_workstations']);
        $this->app('erp_project_app', 'Projects', 'Projects, their tasks, and the hours spent on them.', [
            'erp_projects_overview' => 'chart', 'erp_projects' => 'briefcase', 'erp_tasks' => 'clipboard', 'erp_timesheets' => 'clock', 'erp_project_summary' => 'chart',
        ], ['erp_project_types', 'erp_activity_types', 'erp_employees']);
        $this->app('erp_crm', 'CRM', 'Leads and opportunities, up to the quotation.', [
            'erp_crm_overview' => 'chart', 'erp_leads' => 'users', 'erp_opportunities' => 'coins', 'erp_quotations' => 'file', 'erp_appointments' => 'calendar', 'erp_contracts' => 'clipboard', 'erp_campaigns' => 'bell', 'erp_campaign_results' => 'chart', 'erp_customers' => 'users',
        ], ['erp_lead_sources', 'erp_sales_stages', 'erp_lost_reasons', 'erp_sales_persons']);
        $this->app('erp_asset_app', 'Assets', 'Equipment we own, what it loses in value, and who has it.', [
            'erp_assets_overview' => 'chart', 'erp_assets' => 'briefcase', 'erp_depreciations' => 'coins', 'erp_asset_movements' => 'truck', 'erp_asset_disposals' => 'archive', 'erp_asset_repairs' => 'tool', 'erp_asset_maintenance' => 'calendar', 'erp_asset_register' => 'book',
        ], ['erp_asset_categories', 'erp_asset_locations', 'erp_items']);
        $this->app('erp_support', 'Support', 'What customers ask, and how fast we answer.', [
            'erp_support_overview' => 'chart', 'erp_issues' => 'mail', 'erp_late_issues' => 'bell', 'erp_warranty_claims' => 'package', 'erp_customers' => 'users',
        ], ['erp_issue_types', 'erp_service_levels']);
        $this->app('erp_setup', 'Setup', 'People, and the lists the other apps share.', [
            'erp_employees' => 'users', 'erp_departments' => 'folder', 'erp_designations' => 'star', 'erp_branches' => 'home', 'erp_items' => 'boxes', 'erp_warehouses' => 'package', 'erp_customers' => 'users', 'erp_suppliers' => 'truck',
            'erp_sales_persons' => 'users', 'erp_taxes' => 'receipt', 'erp_terms' => 'file',
        ], ['erp_item_groups', 'erp_brands', 'erp_uoms', 'erp_customer_groups', 'erp_supplier_groups', 'erp_territories'], 'Lists');
    }

    private function app(string $code, string $name, string $description, array $menu, array $setup, string $group = 'Setup'): void
    {
        $app = $this->meta($code, $name, 'app', ['description' => $description]);
        $entry = fn (string $target, string $icon) => [$target, str_ends_with($target, '_overview') ? 'Overview' : $this->metas[$target]->name, 'string', ['icon_cls' => $icon, 'ref_meta_id' => $this->metas[$target]->id]];
        $this->params($app, [...array_map($entry, array_keys($menu), $menu), ['setup', $group, 'string', ['icon_cls' => 'settings']]]);
        $parent = MetaParam::where('main_meta_id', $app->id)->where('field_path', 'setup')->value('id');
        $this->params($app, array_map(fn (string $target) => $entry($target, 'folder'), $setup), $parent);
    }

    private function startingRecords(): void
    {
        $tree = ['erp_item_groups' => ['All item groups', 'Products', 'Raw material', 'Services', 'Consumable'], 'erp_customer_groups' => ['All customer groups', 'Commercial', 'Individual', 'Government'], 'erp_territories' => ['All territories', 'Mongolia', 'Rest of the world'], 'erp_supplier_groups' => ['All supplier groups', 'Local', 'Services', 'Raw material'], 'erp_warehouses' => ['All warehouses', 'Stores', 'Finished goods', 'Goods in transit'],
            'erp_departments' => ['All departments', 'Management', 'Sales', 'Purchasing', 'Production', 'Accounts'], 'erp_cost_centers' => ['All cost centers', 'Main'], 'erp_asset_locations' => ['All locations', 'Office', 'Warehouse']];
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ($tree as $table => $names) {
            if (DB::table($table)->doesntExist()) {
                $root = DB::table($table)->insertGetId(['name' => array_shift($names)] + $now);
                DB::table($table)->insert(array_map(fn (string $name) => ['name' => $name, 'parent_id' => $root] + $now, $names));
            }
        }
        foreach (['erp_uoms' => ['Pcs', 'Box', 'Kg', 'Litre', 'Metre', 'Hour'], 'erp_project_types' => ['For a customer', 'Internal'], 'erp_designations' => ['Manager', 'Accountant', 'Sales representative', 'Engineer', 'Worker'],
            'erp_lead_sources' => ['Website', 'Referral', 'Phone call', 'Exhibition', 'Advertisement'], 'erp_lost_reasons' => ['Price too high', 'Chose a competitor', 'No budget', 'No answer'], 'erp_issue_types' => ['Question', 'Problem', 'Request']] as $table => $names) {
            if (DB::table($table)->doesntExist()) {
                DB::table($table)->insert(array_map(fn (string $name) => ['name' => $name] + $now, $names));
            }
        }
        if (DB::table('erp_sales_stages')->doesntExist()) {
            foreach (['First contact' => 10, 'Needs known' => 30, 'Offer made' => 60, 'Negotiating' => 80] as $stage => $probability) {
                DB::table('erp_sales_stages')->insert(['name' => $stage, 'probability' => $probability] + $now);
            }
        }
        if (DB::table('erp_asset_categories')->doesntExist()) {
            foreach (['Computers' => 36, 'Vehicles' => 60, 'Furniture' => 60, 'Machinery' => 120, 'Land' => 0] as $category => $months) {
                DB::table('erp_asset_categories')->insert(['name' => $category, 'method' => 'Straight line', 'months' => $months] + $now);
            }
        }
        if (DB::table('erp_fiscal_years')->doesntExist()) {
            DB::table('erp_fiscal_years')->insert(['name' => now()->year, 'from_date' => now()->startOfYear(), 'to_date' => now()->endOfYear(), 'is_closed' => false] + $now);
        }
        // An older chart gets an account for each use it has none for, as nothing can be posted without.
        $newChart = DB::table('erp_accounts')->doesntExist();
        foreach (self::CHART as [$number, $label, $root, $use]) {
            if (! $newChart && (! $use || DB::table('erp_accounts')->where('account_type', $use)->exists())) {
                continue;
            }
            if (DB::table('erp_accounts')->where(['number' => $number, 'name' => $label])->update(['account_type' => $use])) {
                continue;
            }
            // It goes under the group its number starts with.
            $parent = DB::table('erp_accounts')->where('is_group', true)->whereIn('number', [$number[0].'000', substr($number, 0, 2).'00'])->where('number', '<>', $number)->orderByDesc('number')->value('id');
            if ($newChart || DB::table('erp_accounts')->where('name', $label)->doesntExist()) {
                DB::table('erp_accounts')->insert(['number' => $number, 'name' => $label, 'parent_id' => $parent, 'root_type' => $root, 'account_type' => $use ?: null, 'is_group' => $use === false] + $now);
            }
        }
        if (DB::table('erp_payment_modes')->doesntExist()) {
            foreach (['Cash' => 'Cash', 'Bank transfer' => 'Bank', 'Card' => 'Bank'] as $mode => $use) {
                if ($account = DB::table('erp_accounts')->where('account_type', $use)->where('is_group', false)->orderBy('id')->value('id')) {
                    DB::table('erp_payment_modes')->insert(['name' => $mode, 'account_id' => $account] + $now);
                }
            }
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
