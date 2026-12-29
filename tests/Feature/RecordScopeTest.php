<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\MetaPermission;
use App\Models\MetaProcessWorkflow;
use App\Models\MetaType;
use App\Models\Role;
use App\Models\SessionValue;
use App\Models\User;
use App\Models\WfmStatus;
use App\Models\WfmTransition;
use App\Support\Contents;
use Database\Seeders\ProcurementDemoSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A query kept to the signed-in user (:user_id) can't be stepped around from the browser. */
class RecordScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $other;

    private Meta $grid;

    private int $mine;

    private int $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementDemoSeeder::class);
        Schema::create('test_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('title');
            $table->unsignedBigInteger('status_id')->nullable();
        });

        $this->me = User::factory()->create();
        $this->other = User::factory()->create();
        $this->mine = DB::table('test_orders')->insertGetId(['owner_id' => $this->me->id, 'title' => 'Mine']);
        $this->theirs = DB::table('test_orders')->insertGetId(['owner_id' => $this->other->id, 'title' => 'Theirs']);

        $this->grid = Meta::create([
            'code' => 'my_orders', 'name' => 'My orders', 'type_id' => MetaType::where('code', 'datagrid')->value('id'),
            'table_name' => 'test_orders', 'query_string' => 'SELECT id, owner_id, title FROM test_orders WHERE owner_id = :user_id', 'is_active' => true,
        ]);
        foreach (['id', 'owner_id', 'title'] as $i => $field) {
            MetaParam::create([
                'main_meta_id' => $this->grid->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field,
                'data_type' => $field === 'title' ? 'string' : 'integer', 'is_primary' => $field === 'id',
            ]);
        }

        $role = Role::create(['code' => 'staff', 'name' => 'Staff']);
        $this->me->roles()->attach($role);
        MetaPermission::create(['meta_id' => $this->grid->id, 'role_id' => $role->id, 'can_view' => true, 'can_edit' => true, 'can_delete' => true]);
        Sanctum::actingAs($this->me);
    }

    private function logged(int $id): void
    {
        DB::table('record_log')->insert(['table_name' => 'test_orders', 'record_id' => $id, 'action' => 'update', 'snapshot' => '{"title":"Secret"}', 'created_at' => now()]);
    }

    private function titles(string $query = ''): array
    {
        return array_column($this->getJson("/api/metas/{$this->grid->id}/data{$query}")->assertOk()->json('data'), 'title');
    }

    public function test_a_grid_shows_only_the_users_own_rows(): void
    {
        $this->assertSame(['Mine'], $this->titles());
    }

    public function test_scope_cannot_change_who_the_user_is(): void
    {
        $this->assertSame(['Mine'], $this->titles("?scope[user_id]={$this->other->id}"));
    }

    public function test_a_filter_cannot_change_who_the_user_is(): void
    {
        $this->assertSame(['Mine'], $this->titles("?filter[user_id]={$this->other->id}"));
    }

    public function test_a_get_meta_cannot_be_told_who_the_user_is(): void
    {
        $get = Meta::create(['code' => 'my_get', 'name' => 'My get', 'type_id' => MetaType::where('code', 'get')->value('id'), 'query_string' => 'SELECT :user_id AS who', 'is_active' => true, 'is_open' => true]);

        $this->getJson("/api/metas/{$get->id}/fill?params[user_id]={$this->other->id}")->assertOk()->assertJsonPath('who', $this->me->id);
    }

    public function test_one_record_of_another_user_cannot_be_read_by_its_id(): void
    {
        $this->getJson("/api/metas/{$this->grid->id}/data/{$this->mine}")->assertOk()->assertJsonPath('title', 'Mine');
        $this->getJson("/api/metas/{$this->grid->id}/data/{$this->theirs}")->assertNotFound();
    }

    public function test_one_record_of_another_user_cannot_be_changed_or_deleted(): void
    {
        $this->putJson("/api/metas/{$this->grid->id}/data/{$this->theirs}", ['title' => 'Taken'])->assertNotFound();
        $this->deleteJson("/api/metas/{$this->grid->id}/data/{$this->theirs}")->assertNotFound();

        $this->assertSame('Theirs', DB::table('test_orders')->where('id', $this->theirs)->value('title'));
    }

    public function test_the_log_of_another_users_record_cannot_be_read(): void
    {
        $this->logged($this->theirs);
        $this->logged($this->mine);

        $this->getJson("/api/metas/{$this->grid->id}/data/{$this->mine}/log")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/metas/{$this->grid->id}/data/{$this->theirs}/log")->assertNotFound();
    }

    public function test_a_public_form_does_not_show_its_records_log_to_every_user(): void
    {
        $form = Meta::create(['code' => 'contact', 'name' => 'Contact', 'type_id' => MetaType::where('code', 'form')->value('id'), 'table_name' => 'test_orders', 'is_active' => true, 'is_public' => true]);
        $this->logged($this->theirs);

        $this->getJson("/api/metas/{$form->id}/data/{$this->theirs}/log")->assertForbidden();
    }

    public function test_a_session_value_the_user_has_none_of_cannot_be_supplied(): void
    {
        SessionValue::create(['path' => 'sessionowner', 'query' => 'SELECT owner_id FROM test_orders WHERE owner_id = 0', 'param' => 'userid']);
        $this->grid->update(['query_string' => 'SELECT id, owner_id, title FROM test_orders WHERE owner_id = :sessionowner']);

        $this->assertSame([], $this->titles("?scope[sessionowner]={$this->other->id}"));
    }

    public function test_a_guest_cannot_supply_a_session_value(): void
    {
        SessionValue::create(['path' => 'sessionowner', 'query' => 'SELECT :userid', 'param' => 'userid']);
        $this->grid->update(['is_public' => true, 'query_string' => 'SELECT id, owner_id, title FROM test_orders WHERE owner_id = :sessionowner']);
        $this->app['auth']->forgetGuards();

        $this->assertSame([], $this->titles("?scope[sessionowner]={$this->other->id}"));
    }

    /** A form on the orders this user may open, with a file on each order. @return array{0: Meta, 1: int, 2: int} the form, my file, theirs */
    private function formWithFiles(): array
    {
        Storage::fake('local');
        $form = Meta::create(['code' => 'order_form', 'name' => 'Order', 'type_id' => MetaType::where('code', 'form')->value('id'), 'table_name' => 'test_orders', 'is_active' => true]);
        $param = MetaParam::create(['main_meta_id' => $form->id, 'order_number' => 1, 'field_path' => 'scan', 'param_name' => 'scan', 'data_type' => 'singlefile']);
        $this->allow($this->me, [$form->id]);
        $file = fn (int $id) => Contents::put($form, $param, 'test_orders', $id, 'secret', 'scan.pdf', 'pdf', $this->other)->id;

        return [$form, $file($this->mine), $file($this->theirs)];
    }

    /** @return array{0: Meta, 1: int} a workflow on the orders this user may use, and its first move */
    private function workflow(): array
    {
        $workflow = Meta::create(['code' => 'order_flow', 'name' => 'Order flow', 'type_id' => MetaType::where('code', 'workflow')->value('id'), 'table_name' => 'test_orders', 'is_active' => true]);
        $this->allow($this->me, [$workflow->id]);
        $status = WfmStatus::create(['workflow_meta_id' => $workflow->id, 'code' => 'approved', 'name' => 'Approved']);
        $move = WfmTransition::create(['workflow_meta_id' => $workflow->id, 'next_status_id' => $status->id, 'is_transition' => true]);

        return [$workflow, $move->id];
    }

    public function test_the_files_of_another_users_record_cannot_be_opened(): void
    {
        [, $mine, $theirs] = $this->formWithFiles();

        $this->get("/api/contents/{$mine}")->assertOk();
        $this->getJson("/api/contents/{$theirs}")->assertNotFound();
    }

    /** A form on the orders whose id can be typed, that this user may do everything with. */
    private function orderForm(string $code): Meta
    {
        $form = Meta::create(['code' => $code, 'name' => 'Order', 'type_id' => MetaType::where('code', 'form')->value('id'), 'table_name' => 'test_orders', 'is_active' => true]);
        MetaParam::create(['main_meta_id' => $form->id, 'order_number' => 1, 'field_path' => 'id', 'param_name' => 'id', 'data_type' => 'integer', 'is_primary' => true, 'is_show' => true]);
        MetaParam::create(['main_meta_id' => $form->id, 'order_number' => 2, 'field_path' => 'title', 'param_name' => 'title', 'data_type' => 'string', 'is_show' => true]);
        $this->allow($this->me, [$form->id], ['view', 'create', 'edit', 'delete']);

        return $form;
    }

    private function title(int $id): ?string
    {
        return DB::table('test_orders')->where('id', $id)->value('title');
    }

    public function test_a_form_opens_changes_and_deletes_only_the_users_own_records(): void
    {
        $url = "/api/metas/{$this->orderForm('order_form')->id}/data";

        $this->getJson("{$url}/{$this->theirs}")->assertNotFound();
        $this->getJson("{$url}/{$this->theirs}/log")->assertNotFound();
        $this->putJson("{$url}/{$this->theirs}", ['title' => 'Taken'])->assertNotFound();
        $this->postJson($url, ['id' => $this->theirs, 'title' => 'Taken'])->assertNotFound(); // Typing its id saves over it.
        $this->deleteJson("{$url}/{$this->theirs}")->assertNotFound();
        $this->assertSame('Theirs', $this->title($this->theirs));

        $this->getJson("{$url}/{$this->mine}")->assertOk()->assertJsonPath('title', 'Mine');
        $this->putJson("{$url}/{$this->mine}", ['title' => 'Changed'])->assertOk();
        $this->deleteJson("{$url}/{$this->mine}")->assertNoContent();
        $this->postJson($url, ['title' => 'New'])->assertCreated();
    }

    public function test_a_form_opens_every_record_for_who_has_a_list_of_them_all(): void
    {
        $form = $this->orderForm('order_form');
        $all = Meta::create(['code' => 'all_orders', 'name' => 'All orders', 'type_id' => $this->grid->type_id, 'table_name' => 'test_orders', 'is_active' => true]);
        $this->allow($this->me, [$all->id]);

        $this->getJson("/api/metas/{$form->id}/data/{$this->theirs}")->assertOk()->assertJsonPath('title', 'Theirs');
    }

    /** A report that prints an order, which this user may open. */
    private function orderReport(): Meta
    {
        $report = Meta::create(['code' => 'order_report', 'name' => 'Order', 'type_id' => MetaType::where('code', 'report')->value('id'), 'table_name' => 'test_orders', 'is_active' => true]);
        foreach (['id', 'title'] as $i => $field) {
            MetaParam::create(['main_meta_id' => $report->id, 'order_number' => $i, 'field_path' => $field, 'param_name' => $field, 'data_type' => 'string', 'is_primary' => $field === 'id', 'is_show' => true]);
        }
        $this->allow($this->me, [$report->id]);

        return $report;
    }

    public function test_a_report_prints_only_the_users_own_records(): void
    {
        $report = "/api/metas/{$this->orderReport()->id}";

        $this->get("{$report}/data/{$this->mine}/pdf")->assertOk();
        $this->getJson("{$report}/data/{$this->theirs}/pdf")->assertNotFound();
        $this->getJson("{$report}/data/{$this->theirs}")->assertNotFound();
        $this->getJson("{$report}/pdf?ids={$this->mine},{$this->theirs}")->assertNotFound();
    }

    public function test_a_report_prints_what_a_list_that_opens_it_shows(): void
    {
        $report = $this->orderReport();
        $statement = Meta::create(['code' => 'by_title', 'name' => 'By title', 'type_id' => MetaType::where('code', 'statement')->value('id'), 'query_string' => 'SELECT id, title FROM test_orders', 'is_active' => true]);
        $statement->update(['json_config' => ['drilldown' => ['meta_id' => $report->id, 'params' => ['id' => 'id']]]]);
        $this->allow($this->me, [$statement->id]);

        $this->get("/api/metas/{$report->id}/data/{$this->theirs}/pdf")->assertOk();
    }

    public function test_a_save_keeps_its_document_when_the_record_is_not_in_the_users_lists(): void
    {
        Storage::fake('local');
        $form = $this->orderForm('order_form');
        MetaParam::create(['main_meta_id' => $form->id, 'order_number' => 3, 'field_path' => 'document', 'param_name' => 'document', 'data_type' => 'document', 'ref_meta_id' => $this->orderReport()->id, 'is_show' => true]);

        $this->postJson("/api/metas/{$form->id}/data", ['title' => 'Nobody owns it'])->assertCreated()->assertJsonPath('document.file_extension', 'pdf');
    }

    public function test_a_grid_built_on_a_query_alone_counts_for_every_form_of_its_records(): void
    {
        $this->grid->update(['table_name' => null]);
        MetaAction::create(['grid_meta_id' => $this->grid->id, 'action' => 'edit', 'label' => 'Edit', 'form_meta_id' => $this->orderForm('order_form')->id]);

        $this->getJson("/api/metas/{$this->orderForm('second_form')->id}/data/{$this->theirs}")->assertNotFound();
        $this->getJson("/api/metas/{$this->orderReport()->id}/data/{$this->theirs}/pdf")->assertNotFound();
    }

    public function test_a_process_flow_still_saves_over_a_record_out_of_the_users_lists(): void
    {
        $main = $this->orderForm('main_form');
        $step = MetaProcessWorkflow::create(['main_process_id' => $main->id, 'process_id' => $this->orderForm('step_form')->id, 'order_number' => 1]);
        foreach (['id' => "={$this->theirs}", 'title' => '=By the flow'] as $target => $source) {
            $step->behaviours()->create(['source_path' => $source, 'target_path' => $target]);
        }

        $this->postJson("/api/metas/{$main->id}/data", ['title' => 'New'])->assertCreated();
        $this->assertSame('By the flow', $this->title($this->theirs));
    }

    public function test_another_users_record_cannot_be_seen_or_moved_in_its_workflow(): void
    {
        [$workflow, $move] = $this->workflow();

        $this->getJson("/api/workflows/{$workflow->id}/records/{$this->theirs}")->assertNotFound();
        $this->postJson("/api/workflows/{$workflow->id}/records/{$this->theirs}/move", ['transition_id' => $move])->assertNotFound();
        $this->assertNull(DB::table('test_orders')->where('id', $this->theirs)->value('status_id'));

        $this->postJson("/api/workflows/{$workflow->id}/records/{$this->mine}/move", ['transition_id' => $move])->assertOk()->assertJsonPath('status.code', 'approved');
    }

    public function test_a_grid_with_no_table_that_opens_the_form_or_is_run_by_the_workflow_counts_too(): void
    {
        [$form, , $theirs] = $this->formWithFiles();
        [$workflow] = $this->workflow();
        $this->grid->update(['table_name' => null, 'ref_meta_id' => $workflow->id]);
        MetaAction::create(['grid_meta_id' => $this->grid->id, 'action' => 'edit', 'label' => 'Edit', 'form_meta_id' => $form->id]);

        $this->getJson("/api/contents/{$theirs}")->assertNotFound();
        $this->getJson("/api/workflows/{$workflow->id}/records/{$this->theirs}")->assertNotFound();
    }

    public function test_who_also_has_a_list_of_everyones_records_or_no_list_opens_them_all(): void
    {
        [, , $theirs] = $this->formWithFiles();
        [$workflow, $move] = $this->workflow();
        $all = Meta::create(['code' => 'all_orders', 'name' => 'All orders', 'type_id' => $this->grid->type_id, 'table_name' => 'test_orders', 'is_active' => true]);
        $this->getJson("/api/contents/{$theirs}")->assertNotFound(); // A list they may not open changes nothing.

        $this->allow($this->me, [$all->id]);
        $this->get("/api/contents/{$theirs}")->assertOk();
        $this->postJson("/api/workflows/{$workflow->id}/records/{$this->theirs}/move", ['transition_id' => $move])->assertOk();

        MetaPermission::whereIn('meta_id', [$all->id, $this->grid->id])->delete();
        $this->get("/api/contents/{$theirs}")->assertOk();
    }

    public function test_an_admin_still_opens_any_record(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/metas/{$this->grid->id}/data/{$this->theirs}")->assertOk()->assertJsonPath('title', 'Theirs');
    }
}
