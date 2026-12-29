<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A grid's or model's records grouped down the rows and across the columns the user picked. */
class GridPivotTest extends TestCase
{
    use RefreshDatabase;

    private int $sales;

    private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $shops = $this->model('pv_shops', [['name', 'string', ['is_label' => true]]]);
        $this->sales = $this->model('pv_sales', [
            ['shop_id', 'integer', ['is_select' => true, 'ref_meta_id' => $shops]],
            ['kind', 'string', ['is_criteria' => true]],
            ['sold_on', 'date', []],
            ['paid', 'boolean', []],
            ['amount', 'decimal', []],
            ['pin', 'string', ['render_type' => 'secret']],
        ]);
        $this->shop = DB::table('pv_shops')->insertGetId(['name' => 'North']);
        foreach ([[$this->shop, 'tea', '2026-01-05', true, 10], [$this->shop, 'tea', '2026-01-20', false, 20], [$this->shop, 'nut', '2026-02-01', true, 5], [null, 'tea', '2026-02-02', true, 60]] as [$shop, $kind, $on, $paid, $amount]) {
            DB::table('pv_sales')->insert(['shop_id' => $shop, 'kind' => $kind, 'sold_on' => $on, 'paid' => $paid, 'amount' => $amount]);
        }
    }

    /** @param list<array{0: string, 1: string, 2: array<string, mixed>}> $fields */
    private function model(string $code, array $fields): int
    {
        $model = Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', 'model')->value('id'), 'is_active' => true]);
        foreach ($fields as $i => [$field, $type, $extra]) {
            MetaParam::create($extra + ['main_meta_id' => $model->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field, 'data_type' => $type, 'is_show' => true]);
        }
        $this->postJson("/api/metas/{$model->id}/structure/apply")->assertOk();

        return $model->id;
    }

    public function test_records_are_grouped_and_added_up_with_true_totals(): void
    {
        $pivot = $this->getJson("/api/metas/{$this->sales}/pivot?rows[]=shop_id&cols[]=sold_on:month&agg=avg&value=amount")->assertOk()->json();

        $this->assertSame([[$this->shop], [null]], array_column($pivot['rows'], 'key'));
        $this->assertSame([['2026-01'], ['2026-02']], array_column($pivot['cols'], 'key'));
        $this->assertEquals([[0, 0, 15, 1], [0, 1, 5, 1], [1, 1, 60, 1]], $pivot['cells']);
        // From the records, not an average of averages.
        $this->assertEquals([11.6667, 60], array_column($pivot['rows'], 'value'));
        $this->assertEquals(23.75, $pivot['total']);
        $this->assertSame(['shop_id' => [$this->shop => 'North']], $pivot['labels']);
    }

    public function test_it_shows_a_value_as_it_is_and_says_how_many_differ(): void
    {
        $pivot = $this->getJson("/api/metas/{$this->sales}/pivot?rows[]=kind&agg=show&value=shop_id")->assertOk()->json();
        $this->assertSame([['nut'], ['tea']], array_column($pivot['rows'], 'key'));
        $this->assertSame([$this->shop, $this->shop], array_column($pivot['rows'], 'value'));
        $this->assertSame('North', $pivot['labels']['shop_id'][$this->shop]);

        $this->getJson("/api/metas/{$this->sales}/pivot?rows[]=kind&agg=show&value=paid")->assertOk()
            ->assertJsonPath('rows.0.different', 1)->assertJsonPath('rows.1.different', 2);
    }

    public function test_the_grids_filters_and_scope_hold(): void
    {
        $this->getJson("/api/metas/{$this->sales}/pivot?rows[]=paid&agg=count&filter[kind]=tea&scope[shop_id]={$this->shop}")->assertOk()
            ->assertJsonPath('total', 2)->assertJsonCount(2, 'rows');
    }

    public function test_it_refuses_what_cannot_be_grouped_or_added_up(): void
    {
        foreach ([
            'rows[]=nope&agg=count', 'rows[]=pin&agg=count', 'rows[]=kind&agg=show&value=pin', 'rows[]=kind:month&agg=count', 'rows[]=sold_on:x&agg=count',
            'rows[]=kind&agg=sum&value=kind', 'rows[]=kind&agg=sum', 'rows[]=kind&agg=drop&value=amount', 'rows=kind&agg=count',
        ] as $query) {
            $this->getJson("/api/metas/{$this->sales}/pivot?{$query}")->assertUnprocessable();
        }
        DB::table('pv_sales')->insert(array_map(fn (int $i) => ['kind' => "k{$i}"], range(1, 101)));
        $this->getJson("/api/metas/{$this->sales}/pivot?cols[]=kind&agg=count")->assertUnprocessable();
        $this->getJson("/api/metas/{$this->sales}/pivot?rows[]=kind&agg=count")->assertOk()->assertJsonPath('total', 105);
    }

    public function test_people_keep_and_share_versions(): void
    {
        $admin = auth()->user();
        $url = "/api/metas/{$this->sales}/pivots";
        $layout = ['rows' => ['kind'], 'cols' => ['sold_on:month'], 'agg' => 'sum', 'value' => 'amount'];
        $role = Role::create(['name' => 'Seller', 'code' => 'seller']);
        $this->putJson("/api/metas/{$this->sales}/permissions", ['rows' => [['role_id' => $role->id, 'can_view' => true]]])->assertOk();
        [$bat, $saraa, $stranger] = User::factory()->count(3)->create()->all();
        $bat->roles()->attach($role);
        $saraa->roles()->attach($role);

        // Private until shared; a person who doesn't design the grid can't choose what it opens with.
        Sanctum::actingAs($bat);
        $id = $this->postJson($url, ['name' => 'By month', 'layout' => $layout])->assertCreated()->assertJsonPath('is_shared', false)->json('id');
        $this->postJson($url, ['name' => 'x', 'layout' => ['agg' => 'drop'] + $layout])->assertUnprocessable();
        $this->putJson("{$url}/{$id}", ['is_shared' => true, 'is_default' => true])->assertForbidden();
        Sanctum::actingAs($saraa);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'versions')->assertJsonPath('can_default', false);
        $this->putJson("{$url}/{$id}", ['name' => 'Mine'])->assertNotFound();

        Sanctum::actingAs($bat);
        $this->putJson("{$url}/{$id}", ['is_shared' => true])->assertOk()->assertJsonPath('name', 'By month');
        Sanctum::actingAs($saraa);
        $this->getJson($url)->assertJsonPath('versions.0.layout', $layout)->assertJsonPath('versions.0.by', $bat->name)->assertJsonPath('versions.0.can_edit', false);
        $this->deleteJson("{$url}/{$id}")->assertForbidden();
        Sanctum::actingAs($stranger);
        $this->getJson($url)->assertForbidden();

        // A designer picks one default; it stops being one when no longer shared.
        Sanctum::actingAs($admin);
        $this->putJson("{$url}/{$id}", ['is_default' => true])->assertOk()->assertJsonPath('is_default', true);
        $other = $this->postJson($url, ['name' => 'All', 'layout' => $layout, 'is_shared' => true, 'is_default' => true])->assertCreated()->json('id');
        $this->assertDatabaseHas('meta_pivots', ['id' => $id, 'is_default' => false]);
        $this->putJson("{$url}/{$other}", ['is_shared' => false])->assertOk()->assertJsonPath('is_default', false);
        $this->deleteJson("{$url}/{$id}")->assertNoContent();
    }

    public function test_a_model_has_a_chart_and_a_chart_meta_reads_one(): void
    {
        $url = "/api/metas/{$this->sales}";
        // Nothing set yet: how many records each shop has, by its name.
        $this->getJson("{$url}/chart")->assertOk()->assertJsonPath('group_by', 'shop_id')
            ->assertJsonPath('rows.0.label', 'North')->assertJsonPath('rows.0.values.m0', 3);

        $config = ['type' => 'column', 'x' => 'kind', 'split' => 'shop_id', 'measures' => [['agg' => 'sum', 'column' => 'amount']], 'filters' => [['column' => 'paid', 'op' => '=', 'value' => '1']]];
        $this->putJson($url, ['json_config_patch' => ['view_chart' => $config]])->assertOk();
        // The grid's filters and scope hold, and the chart's own can be changed.
        $this->getJson("{$url}/chart?filter[kind]=tea&scope[shop_id]={$this->shop}")->assertOk()
            ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.values.s0', 10)->assertJsonPath('series.0.label', 'North');
        $this->getJson("{$url}/chart?filter[kind]=tea&scope[shop_id]={$this->shop}&chart[paid]=")->assertJsonPath('rows.0.values.s0', 30);

        $columns = collect($this->getJson("{$url}/columns")->assertOk()->json())->keyBy('name');
        $this->assertSame('text', $columns['shop_id']['kind']);
        $this->assertFalse($columns->has('pin'));
        $this->postJson("{$url}/chart/preview", ['config' => ['x' => 'pin']])->assertUnprocessable();

        $chart = $this->postJson("{$url}/derive", ['type' => 'chart', 'name' => 'Sales', 'code' => 'pv_chart'])->assertCreated()->json('id');
        $this->assertSame($this->sales, Meta::find($chart)->ref_meta_id);
        $this->getJson("/api/metas/{$chart}/chart")->assertOk()->assertJsonPath('rows.0.label', 'North');

        // Seeing the model is what its chart takes.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("{$url}/chart")->assertForbidden();
    }

    public function test_a_datagrid_has_a_chart_too(): void
    {
        $grid = Meta::create(['code' => 'pv_grid', 'name' => 'Grid', 'type_id' => MetaType::where('code', 'datagrid')->value('id'), 'is_active' => true,
            'query_string' => 'SELECT id, kind, amount, shop_id FROM pv_sales WHERE amount > 5']);
        foreach ([['kind', 'string', ['is_criteria' => true]], ['amount', 'decimal', []], ['shop_id', 'integer', ['is_select' => true, 'ref_meta_id' => Meta::where('code', 'pv_shops')->value('id')]]] as $i => [$field, $type, $extra]) {
            MetaParam::create($extra + ['main_meta_id' => $grid->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field, 'data_type' => $type, 'is_show' => true]);
        }
        $url = "/api/metas/{$grid->id}";
        // Its query's records, by the shop's name.
        $this->getJson("{$url}/chart")->assertOk()->assertJsonPath('group_by', 'shop_id')->assertJsonPath('rows.0.label', 'North')->assertJsonPath('rows.0.values.m0', 2);
        $config = ['type' => 'kpi', 'measures' => [['agg' => 'sum', 'column' => 'amount']]];
        $this->postJson("{$url}/chart/preview", ['config' => $config])->assertOk()->assertJsonPath('kpi.value', 90);

        // A grid reusing it has the same fields and a chart of its own.
        $again = Meta::create(['code' => 'pv_again', 'name' => 'Again', 'type_id' => $grid->type_id, 'is_active' => true, 'ref_meta_id' => $grid->id, 'json_config' => ['view_chart' => $config]]);
        $this->getJson("/api/metas/{$again->id}/chart?filter[kind]=nut")->assertOk()->assertJsonPath('kpi.value', null);
        $this->getJson("/api/metas/{$again->id}/chart?filter[kind]=tea")->assertOk()->assertJsonPath('kpi.value', 90);
    }
}
