<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaProcessWorkflow;
use App\Models\MetaType;
use App\Models\User;
use App\Models\WfmStatus;
use App\Models\WfmTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A move to a status runs process flow steps, may be stopped by one with a message, and may lock the record. */
class StatusFlowTest extends TestCase
{
    use RefreshDatabase;

    private Meta $orders;

    private Meta $lines;

    private Meta $workflow;

    /** @var array<string, WfmStatus> */
    private array $status = [];

    /** @var array<string, int> */
    private array $move = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->workflow = $this->meta('sf_flow', 'workflow');
        foreach (['submitted' => true, 'cancelled' => true, 'reopened' => false] as $code => $locked) {
            $this->status[$code] = WfmStatus::findOrFail($this->postJson("/api/workflows/{$this->workflow->id}/statuses", ['code' => $code, 'name' => ucfirst($code), 'is_locked' => $locked])->assertCreated()->json('id'));
        }
        foreach ([[null, 'submitted'], ['submitted', 'cancelled'], ['submitted', 'reopened']] as [$from, $to]) {
            $this->move[$to] = WfmTransition::create(['workflow_meta_id' => $this->workflow->id, 'prev_status_id' => $from ? $this->status[$from]->id : null, 'next_status_id' => $this->status[$to]->id, 'is_transition' => true])->id;
        }
        $this->lines = $this->meta('sf_lines', 'model', [['qty', 'decimal']]);
        $this->orders = $this->meta('sf_orders', 'model', [['name', 'string'], ['total', 'decimal'], ['posted', 'integer'], ['lines', 'detail', ['ref_meta_id' => $this->lines->id]]], ['ref_meta_id' => $this->workflow->id]);
        foreach ([$this->lines, $this->orders] as $model) {
            $this->postJson("/api/metas/{$model->id}/structure/apply")->assertOk();
        }
        $post = $this->meta('sf_post', 'stage_query', [['id', 'integer']], ['query_string' => 'UPDATE sf_orders SET posted = COALESCE(posted, 0) + 1 WHERE id = :id']);
        $check = $this->meta('sf_check', 'get', [], ['query_string' => 'SELECT name AS item, total FROM sf_orders WHERE id = CAST(:id AS integer) AND posted > 0 AND total > 100']);
        $flow = $this->putJson("/api/metas/{$this->orders->id}/process-flow", [
            'steps' => [
                ['key' => 'a', 'process_id' => $post->id, 'on_status_id' => $this->status['submitted']->id, 'behaviours' => [['source_path' => 'main.id', 'target_path' => 'id']]],
                ['key' => 'b', 'process_id' => $check->id, 'stop_message' => '{item} is over the limit: {total}.', 'behaviours' => [['source_path' => 'main.id', 'target_path' => 'id']]],
            ],
            'transitions' => [['source' => 'a', 'target' => 'b', 'criteria' => []]],
        ])->assertOk()->json();
        $this->assertSame([$this->status['submitted']->id, $this->status['submitted']->id], array_column($flow['steps'], 'on_status_id'));
        $this->assertCount(3, $flow['statuses']);
    }

    public function test_a_move_runs_its_steps_and_a_check_stops_it_all(): void
    {
        $order = $this->order(['name' => 'Small', 'total' => 50]);
        $this->assertNull($order['posted'], 'saving a new record does not run a status step');
        $this->move($order['id'], 'submitted')->assertOk();
        $this->assertSame(1, DB::table('sf_orders')->find($order['id'])->posted);
        $this->move($order['id'], 'cancelled')->assertOk();
        $this->assertSame(1, DB::table('sf_orders')->find($order['id'])->posted);

        $big = $this->order(['name' => 'Big', 'total' => 500]);
        $this->move($big['id'], 'submitted')->assertUnprocessable()->assertJsonPath('message', 'Big is over the limit: 500.000000.');
        $row = DB::table('sf_orders')->find($big['id']);
        $this->assertNull($row->status_id);
        $this->assertNull($row->posted);
        $this->assertSame(0, DB::table('wfm_status_log')->where('record_id', $big['id'])->count());
    }

    public function test_a_locked_record_and_its_lines_only_move_on(): void
    {
        $order = $this->order(['name' => 'One', 'total' => 1, 'lines' => [['qty' => 2]]]);
        $path = "/api/metas/{$this->orders->id}/data/{$order['id']}";
        $line = "/api/metas/{$this->lines->id}/data/".DB::table('sf_lines')->value('id');
        $this->putJson($path, ['name' => 'Two'])->assertOk();
        $this->putJson($line, ['qty' => 3])->assertOk();
        $this->move($order['id'], 'submitted')->assertOk();

        $this->getJson($path)->assertOk()->assertJsonPath('_locked', 'Submitted');
        $this->putJson($path, ['name' => 'Three'])->assertUnprocessable()->assertJsonPath('message', 'This record is "Submitted", so it can\'t be changed.');
        $this->deleteJson($path)->assertUnprocessable();
        $this->putJson($line, ['qty' => 4])->assertUnprocessable();
        $this->deleteJson($line)->assertUnprocessable();
        $csv = UploadedFile::fake()->createWithContent('i.csv', "id,name\n{$order['id']},Four\n");
        $this->post("/api/metas/{$this->orders->id}/import", ['file' => $csv, 'mode' => 'update'], ['Accept' => 'application/json']);
        $this->assertSame('Two', DB::table('sf_orders')->value('name'));

        $this->move($order['id'], 'reopened')->assertOk();
        $this->assertNull($this->getJson($path)->json('_locked'));
        $this->putJson($path, ['name' => 'Three'])->assertOk();
    }

    public function test_a_status_steps_wait_for_stays(): void
    {
        $this->deleteJson("/api/wfm-statuses/{$this->status['submitted']->id}")->assertUnprocessable();
        $this->deleteJson("/api/wfm-statuses/{$this->status['reopened']->id}")->assertNoContent();
    }

    public function test_a_file_or_a_version_keeps_what_the_steps_wait_for(): void
    {
        $export = fn (array $ids, int $used) => json_decode($this->get('/api/meta-transfer/export?'.http_build_query(['ids' => $ids, 'with_used' => $used]))->assertOk()->streamedContent(), true);
        $steps = fn (int $id) => MetaProcessWorkflow::where('main_process_id', $id)->orderBy('order_number')->get()->map(fn (MetaProcessWorkflow $s) => [$s->on_status_id, $s->stop_message])->all();
        $before = $steps($this->orders->id);

        $this->postJson('/api/meta-transfer/import', ['package' => $export([$this->workflow->id], 0), 'existing' => 'replace'])->assertOk();
        $this->assertSame($before, $steps($this->orders->id));
        $this->assertTrue($this->status['submitted']->fresh()->is_locked);

        $this->postJson('/api/meta-transfer/import', ['package' => $export([$this->orders->id, $this->workflow->id], 1), 'existing' => 'copy'])->assertOk();
        $status = WfmStatus::where('workflow_meta_id', Meta::where('code', 'sf_flow_copy')->value('id'))->where('code', 'submitted')->sole();
        $this->assertTrue($status->is_locked);
        $this->assertSame([[$status->id, null], [$status->id, '{item} is over the limit: {total}.']], $steps(Meta::where('code', 'sf_orders_copy')->value('id')));
    }

    private function order(array $values): array
    {
        return $this->postJson("/api/metas/{$this->orders->id}/data", $values)->assertCreated()->json();
    }

    private function move(int $id, string $to)
    {
        return $this->postJson("/api/workflows/{$this->workflow->id}/records/{$id}/move", ['transition_id' => $this->move[$to]]);
    }

    private function meta(string $code, string $type, array $fields = [], array $more = []): Meta
    {
        $meta = Meta::create($more + ['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', $type)->value('id'), 'is_active' => true]);
        foreach ($fields as $i => $field) {
            MetaParam::create(($field[2] ?? []) + ['main_meta_id' => $meta->id, 'order_number' => $i + 1, 'field_path' => $field[0], 'param_name' => $field[0], 'label_name' => $field[0], 'data_type' => $field[1], 'is_show' => true]);
        }

        return $meta;
    }
}
