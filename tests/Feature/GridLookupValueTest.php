<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\User;
use App\Support\MetaDerive;
use App\Support\Xlsx;
use Database\Seeders\ProcurementDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A grid column that shows a value of another column's looked-up record (column_path "supplier_id.country"). */
class GridLookupValueTest extends TestCase
{
    use RefreshDatabase;

    private Meta $grid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementDemoSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->grid = Meta::create(['name' => 'Orders', 'code' => 'lookup_value_grid', 'table_name' => 'proc_purchase_orders', 'type_id' => MetaType::where('code', 'datagrid')->value('id')]);
        $suppliers = Meta::where('code', 'proc_suppliers_grid')->value('id');
        foreach ([
            ['po_number', 'string', []],
            ['supplier_country', 'string', ['column_path' => 'supplier_id.country', 'is_criteria' => true]],
            ['supplier_id', 'integer', ['is_select' => true, 'ref_meta_id' => $suppliers, 'display_field' => 'name']],
        ] as $i => [$field, $type, $more]) {
            MetaParam::create($more + ['main_meta_id' => $this->grid->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field, 'label_name' => $field, 'data_type' => $type, 'is_show' => true]);
        }
    }

    /** @return array<string, ?string> each order's supplier's country, by PO number */
    private function countries(): array
    {
        return DB::table('proc_purchase_orders as o')->leftJoin('proc_suppliers as s', 's.id', '=', 'o.supplier_id')->pluck('s.country', 'o.po_number')->all();
    }

    public function test_the_column_shows_the_looked_up_records_value(): void
    {
        $rows = $this->getJson("/api/metas/{$this->grid->id}/data?per_page=100")->assertOk()->json('data');

        $this->assertNotEmpty(array_filter($this->countries()));
        $this->assertEquals($this->countries(), array_column($rows, 'supplier_country', 'po_number'));
    }

    public function test_a_query_grid_shows_it_too(): void
    {
        $this->grid->update(['query_string' => 'SELECT id, po_number, supplier_id FROM proc_purchase_orders']);

        $rows = $this->getJson("/api/metas/{$this->grid->id}/data?per_page=100")->assertOk()->json('data');
        $this->assertEquals($this->countries(), array_column($rows, 'supplier_country', 'po_number'));
    }

    public function test_more_rows_or_columns_of_one_lookup_take_no_more_queries(): void
    {
        $queries = function (int $perPage): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/metas/{$this->grid->id}/data?per_page={$perPage}")->assertOk();

            return count(DB::getQueryLog());
        };
        $queries(1);
        $one = $queries(1);
        $this->assertSame($one, $queries(100));

        MetaParam::create(['main_meta_id' => $this->grid->id, 'order_number' => 4, 'field_path' => 'supplier_email', 'param_name' => 'supplier_email', 'data_type' => 'string', 'is_show' => true, 'column_path' => 'supplier_id.email']);
        $this->assertSame($one, $queries(100));
        $this->getJson("/api/metas/{$this->grid->id}/data")->assertOk()->assertJsonPath('data.0.supplier_email', fn ($v) => str_contains((string) $v, '@'));
    }

    public function test_rows_carry_their_lookups_names(): void
    {
        $names = DB::table('proc_purchase_orders as o')->join('proc_suppliers as s', 's.id', '=', 'o.supplier_id')->pluck('s.name', 'o.po_number')->all();
        $rows = $this->getJson("/api/metas/{$this->grid->id}/data?per_page=100")->assertOk()->json('data');
        $this->assertEquals($names, collect($rows)->pluck('_labels.supplier_id', 'po_number')->all());

        // The supplier's type, a lookup itself, has its name too.
        $types = Meta::where('code', 'proc_supplier_types_grid')->value('id');
        MetaParam::where('main_meta_id', $this->grid->id)->where('field_path', 'supplier_country')->firstOrFail()
            ->update(['column_path' => 'supplier_id.supplier_type_id', 'is_select' => true, 'ref_meta_id' => $types, 'display_field' => 'name']);
        $row = $this->getJson("/api/metas/{$this->grid->id}/data")->assertOk()->json('data.0');
        $this->assertSame(DB::table('proc_supplier_types')->where('id', $row['supplier_country'])->value('name'), $row['_labels']['supplier_country']);
    }

    public function test_sorting_and_filtering_by_it_are_ignored(): void
    {
        $this->getJson("/api/metas/{$this->grid->id}/data?sort=supplier_country&filter[supplier_country]=nowhere")->assertOk()
            ->assertJsonPath('total', count($this->countries()));
    }

    public function test_a_blocked_table_or_unknown_column_shows_nothing(): void
    {
        $column = MetaParam::where('main_meta_id', $this->grid->id)->where('field_path', 'supplier_country')->firstOrFail();
        $column->update(['column_path' => 'supplier_id.no_such_column']);
        $this->getJson("/api/metas/{$this->grid->id}/data")->assertOk()->assertJsonPath('data.0.supplier_country', null);

        $column->update(['column_path' => 'supplier_id.password']);
        $users = Meta::create(['name' => 'Users', 'code' => 'blocked_users', 'table_name' => 'users', 'type_id' => $this->grid->type_id]);
        MetaParam::where('main_meta_id', $this->grid->id)->where('field_path', 'supplier_id')->update(['ref_meta_id' => $users->id]);
        DB::table('proc_purchase_orders')->update(['supplier_id' => DB::table('proc_suppliers')->value('id')]);
        $this->getJson("/api/metas/{$this->grid->id}/data")->assertOk()->assertJsonPath('data.0.supplier_country', null);
    }

    public function test_the_excel_export_has_it_in_its_place(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $this->get("/api/metas/{$this->grid->id}/export")->assertOk()->getContent());
        $rows = Xlsx::read($path);
        unlink($path);

        $this->assertSame(['po_number', 'supplier_country', 'supplier_id'], $rows[0]);
        $this->assertEquals($this->countries(), array_column(array_slice($rows, 1), 1, 0));
    }

    public function test_a_form_made_from_the_grid_leaves_the_column_out(): void
    {
        // Nor does a filter's starting value become what new records get.
        MetaParam::where('main_meta_id', $this->grid->id)->where('field_path', 'po_number')->update(['default_value' => 'PO-1']);
        $form = MetaDerive::make($this->grid, 'form', 'Order', 'derived_form', null);

        $this->assertSame(['po_number', 'supplier_id'], $form->params()->orderBy('order_number')->pluck('field_path')->all());
        $this->assertNull($form->params()->where('field_path', 'po_number')->value('default_value'));
    }
}
