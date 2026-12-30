<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationEmail;
use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\MetaPermission;
use App\Models\MetaType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppTesterTest extends TestCase
{
    use RefreshDatabase;

    private Meta $testedApp;

    private Meta $orders;

    private Meta $lines;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $goods = $this->meta('at_goods', 'model', [['name', 'string', ['is_label' => true, 'is_required' => true, 'is_unique' => true]]]);
        $this->lines = $this->meta('at_lines', 'model', [
            ['goods_id', 'integer', ['is_select' => true, 'is_required' => true, 'ref_meta_id' => $goods->id]], ['qty', 'decimal', ['is_required' => true, 'min_value' => '2']],
        ]);
        $this->orders = $this->meta('at_orders', 'model', [
            ['title', 'string', ['is_required' => true, 'is_unique' => true]], ['ordered_at', 'date', ['is_required' => true]],
            ['kind', 'string', ['is_required' => true, 'json_config' => ['options' => ['in', 'out']]]],
            ['lines', 'detail', ['ref_meta_id' => $this->lines->id]],
        ]);
        foreach ([$goods, $this->lines, $this->orders] as $model) {
            $this->postJson("/api/metas/{$model->id}/structure/apply")->assertOk();
        }
        $this->postJson("/api/metas/{$goods->id}/data", ['name' => 'Pen'])->assertCreated();
        $this->makeApp('at_app', $this->orders);
    }

    public function test_a_working_app_has_no_issues_and_nothing_stays(): void
    {
        Queue::fake();
        $this->assertSame(['at_app', 'at_orders', 'at_lines', 'at_goods'], array_column($this->getJson("/api/metas/{$this->testedApp->id}/test")->assertOk()->json(), 'name'));
        $this->assertSame([], $this->issues());
        $this->assertSame([0, 0, 1], [DB::table('at_orders')->count(), DB::table('at_lines')->count(), DB::table('at_goods')->count()]);
        Queue::assertNotPushed(SendNotificationEmail::class);
        // With a record to go by, too: its unique title is not used again.
        $this->postJson("/api/metas/{$this->orders->id}/data", ['title' => 'One', 'ordered_at' => '2026-01-01', 'kind' => 'out', 'lines' => []])->assertCreated();
        $this->assertSame([], $this->issues());
        $this->assertSame(1, DB::table('at_orders')->count());
    }

    public function test_it_finds_what_is_broken(): void
    {
        $grid = $this->meta('at_bad', 'datagrid', [['name', 'string', []], ['who', 'integer', ['is_select' => true]]], ['query_string' => 'SELECT nope FROM at_goods']);
        MetaAction::create(['grid_meta_id' => $grid->id, 'action' => 'add', 'label' => 'New']);
        $this->param($this->testedApp, 'bad', 'string', 2, ['ref_meta_id' => $grid->id]);
        $this->param($this->orders, 'extra', 'string', 9, []);
        $issues = $this->issues();
        $this->assertCount(3, $issues['at_bad']);
        $this->assertStringContainsString('"who" refers to nothing', $issues['at_bad'][0]);
        $this->assertStringContainsString('"New" opens nothing', $issues['at_bad'][1]);
        $this->assertStringContainsString('nope', $issues['at_bad'][2]);
        $this->assertStringContainsString('press Apply (extra)', $issues['at_orders'][0]);

        // A form only a line's record has: not saved on its own. A column its form lacks: the database's own words.
        $form = $this->meta('at_form', 'form', [['title', 'string', []]], ['table_name' => 'at_orders']);
        $this->param($this->testedApp, 'form', 'string', 3, ['ref_meta_id' => $form->id]);
        $this->assertStringContainsString('null value in column "ordered_at"', $this->issues()['at_form'][0]);
        $this->param($this->orders, 'more', 'detail', 10, ['ref_meta_id' => $form->id, 'json_config' => ['view_only' => true]]);
        $this->assertArrayNotHasKey('at_form', $this->issues());

        Schema::drop('at_lines');
        $this->assertStringContainsString('at_lines', implode(' ', $this->issues()['at_orders']));
    }

    public function test_as_a_role_it_says_what_they_may_not_do(): void
    {
        $role = Role::create(['code' => 'at_seller', 'name' => 'Seller']);
        MetaPermission::create(['meta_id' => $this->orders->id, 'role_id' => $role->id, 'can_view' => true]);
        $issues = $this->issues($role->id);
        $this->assertSame(['access: Loading the choices of "goods_id" is not allowed.', 'access: Saving a new record is not allowed.'], $issues['at_orders']);
        $this->assertSame(['access: Opening it is not allowed.'], $issues['at_lines']);
        // The tester is themselves again.
        $this->postJson("/api/metas/{$this->orders->id}/data", ['title' => 'Mine', 'ordered_at' => '2026-01-01', 'kind' => 'in'])->assertCreated();
    }

    public function test_only_who_designs_the_app_tests_it_and_only_its_metas(): void
    {
        $other = $this->meta('at_other', 'model', [['name', 'string', []]]);
        $this->postJson("/api/metas/{$this->testedApp->id}/test", ['meta_id' => $other->id])->assertNotFound();
        $this->getJson("/api/metas/{$this->orders->id}/test")->assertUnprocessable();
        Sanctum::actingAs($this->allow(User::factory()->create(), [$this->testedApp->id, $this->orders->id], ['view', 'create', 'edit', 'delete']));
        $this->getJson("/api/metas/{$this->testedApp->id}/test")->assertForbidden();
        $this->postJson("/api/metas/{$this->testedApp->id}/test", ['meta_id' => $this->orders->id])->assertForbidden();
    }

    /** @return array<string, list<string>> the issues of each meta that has some, as "level: message" */
    private function issues(?int $role = null): array
    {
        $found = [];
        foreach ($this->getJson("/api/metas/{$this->testedApp->id}/test")->assertOk()->json() as $meta) {
            $issues = $this->postJson("/api/metas/{$this->testedApp->id}/test", ['meta_id' => $meta['id'], 'role_id' => $role])->assertOk()->json('issues');
            if ($issues) {
                $found[$meta['name']] = array_map(fn (array $issue) => $issue['level'].': '.$issue['message'], $issues);
            }
        }

        return $found;
    }

    private function makeApp(string $code, Meta $opens): void
    {
        $this->testedApp = $this->meta($code, 'app', [['menu', 'string', ['ref_meta_id' => $opens->id]]]);
    }

    /** @param  list<array{0: string, 1: string, 2: array<string, mixed>}>  $fields */
    private function meta(string $code, string $type, array $fields, array $more = []): Meta
    {
        $meta = Meta::create($more + ['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', $type)->value('id'), 'is_active' => true]);
        foreach ($fields as $i => [$field, $dataType, $settings]) {
            $this->param($meta, $field, $dataType, $i + 1, $settings);
        }

        return $meta;
    }

    private function param(Meta $meta, string $field, string $type, int $order, array $more): MetaParam
    {
        return MetaParam::create($more + ['main_meta_id' => $meta->id, 'order_number' => $order, 'field_path' => $field, 'param_name' => $field, 'label_name' => $field, 'data_type' => $type, 'is_show' => true]);
    }
}
