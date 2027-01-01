<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\User;
use Database\Seeders\ProcurementDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** What metas are made of is read once and kept between requests, until any of it changes. */
class MetaCacheTest extends TestCase
{
    use RefreshDatabase;

    private Meta $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementDemoSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->form = Meta::where('code', 'proc_order_form')->firstOrFail();
    }

    private function params(): array
    {
        return array_column($this->getJson("/api/metas/{$this->form->id}/params")->assertOk()->json(), 'label_name', 'field_path');
    }

    /** @return list<string> the reads of metas' own tables while $work runs */
    private function metaReads(callable $work): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return array_values(preg_grep('/^select .* from "(metas|meta_params|meta_types|meta_meta_map|wfm_status)"/', array_column(DB::getQueryLog(), 'query')));
    }

    public function test_the_next_save_reads_no_metas(): void
    {
        $save = fn () => $this->postJson("/api/metas/{$this->form->id}/data", [
            'supplier_id' => DB::table('proc_suppliers')->value('id'), 'order_date' => '2026-10-21',
            'lines' => [['item_id' => DB::table('proc_items')->value('id'), 'quantity' => 2, 'unit_price' => 10]],
        ])->assertCreated();

        $this->assertNotEmpty($this->metaReads($save));
        $this->assertSame([], $this->metaReads($save));
    }

    public function test_a_change_shows_in_the_next_request_however_it_is_written(): void
    {
        $param = MetaParam::where('main_meta_id', $this->form->id)->where('field_path', 'notes')->firstOrFail();
        $this->params();

        $this->putJson("/api/params/{$param->id}", ['label_name' => 'By the studio'] + $param->only(['field_path', 'param_name', 'data_type']))->assertOk();
        $this->assertSame('By the studio', $this->params()['notes']);

        DB::table('meta_params')->where('id', $param->id)->update(['label_name' => 'By the builder']);
        $this->assertSame('By the builder', $this->params()['notes']);

        DB::statement("update meta_params set label_name = 'By raw SQL' where id = {$param->id}");
        $this->assertSame('By raw SQL', $this->params()['notes']);

        DB::table('meta_params')->insertGetId(['main_meta_id' => $this->form->id, 'field_path' => 'extra', 'param_name' => 'extra', 'label_name' => 'Extra', 'data_type' => 'string', 'order_number' => 99]);
        $this->assertArrayHasKey('extra', $this->params());
    }

    public function test_a_change_that_is_undone_is_never_kept(): void
    {
        $before = $this->params()['notes'];
        try {
            DB::transaction(function () {
                DB::table('meta_params')->where('main_meta_id', $this->form->id)->where('field_path', 'notes')->update(['label_name' => 'Undone']);
                $this->assertSame('Undone', $this->params()['notes']);
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
        }

        $this->assertSame($before, $this->params()['notes']);
    }

    public function test_a_damaged_or_older_entry_is_read_afresh(): void
    {
        $params = $this->params();
        $key = 'meta_cache:'.md5("GET api/metas/{meta}/params {$this->form->id}");
        $kept = Cache::get($key);
        $this->assertNotNull($kept);

        foreach ([['reads' => 'damaged'] + $kept, array_diff_key($kept, ['until' => 1])] as $bad) {
            Cache::put($key, $bad);
            $this->assertSame($params, $this->params());
        }
    }

    public function test_taking_a_permission_away_works_at_once(): void
    {
        $user = $this->allow(User::factory()->create(), [$this->form->id]);
        Sanctum::actingAs($user);
        $this->params();

        DB::table('meta_permissions')->where('meta_id', $this->form->id)->delete();
        DB::table('user_roles')->where('user_id', $user->id)->delete();
        $this->getJson("/api/metas/{$this->form->id}/params")->assertForbidden();
    }

    public function test_a_form_opens_with_one_payload_that_says_what_the_separate_calls_say(): void
    {
        $order = $this->postJson("/api/metas/{$this->form->id}/data", [
            'supplier_id' => DB::table('proc_suppliers')->value('id'), 'order_date' => '2026-10-21',
            'lines' => [['item_id' => DB::table('proc_items')->value('id'), 'quantity' => 2, 'unit_price' => 10, 'deliveries' => [['delivery_date' => '2026-10-25', 'quantity' => 1]]]],
        ])->assertCreated()->json('id');

        $document = $this->getJson("/api/metas/{$this->form->id}/document?record={$order}")->assertOk()->json();

        $this->assertSame($this->getJson("/api/metas/{$this->form->id}/data/{$order}")->json(), $document['record']);
        $codes = collect($document['metas'])->pluck('meta.code');
        foreach (['proc_order_form', 'proc_order_line_form', 'proc_order_line_delivery_form'] as $code) {
            $this->assertContains($code, $codes);
        }
        foreach ($document['metas'] as $id => $part) {
            $this->assertSame($this->getJson("/api/metas/{$id}?translated=1")->json(), $part['meta']);
            $this->assertSame($this->getJson("/api/metas/{$id}/params?effective=1&translated=1&layout=1")->json(), $part['params']);
            $this->assertSame($this->getJson("/api/metas/{$id}/actions?effective=1&translated=1")->json(), $part['actions']);
        }
    }

    public function test_the_payload_leaves_out_what_the_user_may_not_open(): void
    {
        $items = Meta::where('code', 'proc_suppliers_grid')->value('id');
        Sanctum::actingAs($this->allow(User::factory()->create(), [$this->form->id]));

        $document = $this->getJson("/api/metas/{$this->form->id}/document?record=999999")->assertOk()->json();

        $this->assertArrayHasKey($this->form->id, $document['metas']);
        $this->assertNull($document['record']);
        foreach (array_keys($document['metas']) as $id) {
            $this->getJson("/api/metas/{$id}")->assertOk();
        }
        $this->getJson("/api/metas/{$items}/document")->assertForbidden();
    }
}
