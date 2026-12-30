<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaStructure;
use App\Models\MetaType;
use App\Models\User;
use App\Support\CustomerSchema;
use App\Support\ModelColumns;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Every model's table keeps who made and changed a record, its status and its company, and gives each company its own. */
class ModelColumnsTest extends TestCase
{
    use RefreshDatabase;

    private Meta $model;

    private User $ann;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->ann = User::factory()->admin()->create());
        $this->other = Customer::create(['code' => 'other', 'name' => 'Other', 'schema_name' => 'other']);
        $this->model = $this->model('mc_items', [['name', 'string', ['is_criteria' => true]], ['code', 'string', ['is_unique' => true]]]);
        $this->postJson("/api/metas/{$this->model->id}/structure/apply")->assertOk()->assertJsonPath('plan.changes', []);
    }

    /** @param  list<array{0: string, 1: string, 2: array<string, mixed>}>  $fields */
    private function model(string $code, array $fields): Meta
    {
        $meta = Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', 'model')->value('id'), 'is_active' => true]);
        foreach ($fields as $i => [$field, $type, $more]) {
            $this->param($meta, $field, $type, $i + 1, $more);
        }

        return $meta;
    }

    private function param(Meta $meta, string $field, string $type, int $order, array $more = []): MetaParam
    {
        return MetaParam::create($more + ['main_meta_id' => $meta->id, 'order_number' => $order, 'field_path' => $field, 'param_name' => $field, 'label_name' => $field, 'data_type' => $type, 'is_show' => true]);
    }

    private function import(array $rows): array
    {
        return $this->post("/api/metas/{$this->model->id}/import", ['file' => UploadedFile::fake()->createWithContent('i.xlsx', Xlsx::write('I', ['name', 'code'], $rows))], ['Accept' => 'application/json'])->assertOk()->json();
    }

    public function test_the_server_fills_them_in_and_no_screen_shows_them(): void
    {
        $url = "/api/metas/{$this->model->id}/data";
        $company = CustomerSchema::current()->id;
        $id = $this->postJson($url, ['name' => 'Pen', 'code' => 'a', 'company_id' => $this->other->id, 'created_by' => 999, 'status_id' => 5])->assertCreated()
            ->assertJsonMissingPath('company_id')->assertJsonMissingPath('created_by')->json('id');
        $this->assertSame([$company, $this->ann->id, $this->ann->id, null], array_values((array) DB::table('mc_items')->select('company_id', 'created_by', 'updated_by', 'status_id')->first()));

        Sanctum::actingAs($bob = User::factory()->admin()->create());
        $this->putJson("{$url}/{$id}", ['name' => 'Pencil', 'code' => 'a'])->assertOk();
        $this->assertSame([$this->ann->id, $bob->id], array_values((array) DB::table('mc_items')->select('created_by', 'updated_by')->first()));
        $this->import([['Cup', 'b']]);
        $this->assertSame([$company, $bob->id], array_values((array) DB::table('mc_items')->where('code', 'b')->select('company_id', 'created_by')->first()));

        // A param of that name shows one, and is still the server's to fill in.
        $this->param($this->model, 'created_by', 'integer', 9);
        $this->postJson("/api/metas/{$this->model->id}/structure/apply")->assertOk()->assertJsonPath('changes', []);
        $this->putJson("{$url}/{$id}", ['name' => 'Pencil', 'code' => 'a', 'created_by' => 999])->assertOk()->assertJsonPath('created_by', $this->ann->id);
        $this->assertTrue(collect($this->getJson("/api/metas/{$this->model->id}/params")->json())->firstWhere('field_path', 'created_by')['is_managed']);
    }

    public function test_a_company_sees_only_its_records(): void
    {
        $url = "/api/metas/{$this->model->id}/data";
        $id = $this->postJson($url, ['name' => 'Pen', 'code' => 'a'])->assertCreated()->json('id');
        $orders = $this->model('mc_orders', [['item_id', 'integer', ['is_select' => true, 'ref_meta_id' => $this->model->id]]]);
        $this->postJson("/api/metas/{$orders->id}/structure/apply")->assertOk();
        $grid = Meta::create(['code' => 'mc_grid', 'name' => 'Grid', 'table_name' => 'mc_items', 'type_id' => MetaType::where('code', 'datagrid')->value('id'), 'is_active' => true]);
        $this->param($grid, 'name', 'string', 1);

        CustomerSchema::run($this->other, function () use ($url, $id, $orders, $grid) {
            Sanctum::actingAs(User::factory()->admin()->create());
            $this->getJson($url)->assertOk()->assertJsonPath('total', 0);
            $this->getJson("/api/metas/{$grid->id}/data")->assertOk()->assertJsonPath('total', 0);
            $this->getJson("{$url}/{$id}")->assertNotFound();
            $this->getJson("{$url}/{$id}/log")->assertNotFound();
            $this->putJson("{$url}/{$id}", ['name' => 'Mine', 'code' => 'a'])->assertNotFound();
            $this->deleteJson("{$url}/{$id}")->assertNotFound();
            $this->getJson("/api/metas/{$this->model->id}/fill?params[code]=a")->assertOk()->assertExactJson([]);
            $this->postJson("/api/metas/{$orders->id}/data", ['item_id' => $id])->assertUnprocessable();
            // A unique value is one within the company, for the form and for the database.
            $this->postJson($url, ['name' => 'Theirs', 'code' => 'a'])->assertCreated();
            $this->postJson($url, ['name' => 'Again', 'code' => 'a'])->assertUnprocessable();
            // An import that updates by a unique column finds its own company's record.
            $this->patchJson("/api/metas/{$this->model->id}", ['json_config_patch' => ['mode' => 'upsert']])->assertOk();
            $this->assertSame(1, $this->import([['Theirs 2', 'a']])['updated']);
        });
        $this->getJson($url)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Pen');
        $this->assertSame(['Pen', 'Theirs 2'], DB::table('mc_items')->orderBy('id')->pluck('name')->all());
    }

    public function test_a_table_made_before_gets_them_and_keeps_showing_its_records(): void
    {
        $old = $this->model('mc_old', [['name', 'string', []], ['code', 'string', ['is_unique' => true]], ['company_id', 'string', []]]);
        $columns = collect(['name' => false, 'code' => true, 'company_id' => false])->map(fn (bool $unique, string $name) => ['name' => $name, 'label' => $name, 'type' => 'string', 'length' => 255, 'required' => false, 'unique' => $unique])->all();
        foreach (['mc_old' => $columns, 'mc_older' => array_diff_key($columns, ['company_id' => 1])] as $table => $made) {
            Schema::create($table, function ($t) use ($made, $table) {
                $t->id();
                foreach ($made as $c) {
                    $t->string($c['name'])->nullable();
                }
                $t->unique('code', "{$table}_code_unique");
                $t->timestamps();
            });
            DB::table($table)->insert(['name' => 'Old', 'code' => 'a']);
        }
        $older = $this->model('mc_older', [['name', 'string', []], ['code', 'string', ['is_unique' => true]]]);
        foreach ([[$old, 'mc_old', $columns], [$older, 'mc_older', array_diff_key($columns, ['company_id' => 1])]] as [$meta, $table, $made]) {
            MetaStructure::create(['meta_id' => $meta->id, 'table_name' => $table, 'columns' => $made, 'applied_at' => now()]);
            $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk()->assertJsonPath('plan.changes', []);
        }

        $this->getJson("/api/metas/{$older->id}/data")->assertOk()->assertJsonPath('total', 1);
        $this->postJson("/api/metas/{$older->id}/data", ['name' => 'New', 'code' => 'b'])->assertCreated();
        CustomerSchema::run($this->other, fn () => $this->postJson("/api/metas/{$older->id}/data", ['name' => 'Theirs', 'code' => 'b'])->assertCreated());
        $this->getJson("/api/metas/{$older->id}/data")->assertOk()->assertJsonPath('total', 2);

        // A company_id somebody made themselves stays their column.
        $this->assertFalse(ModelColumns::byCompany('mc_old'));
        $this->postJson("/api/metas/{$old->id}/data", ['name' => 'New', 'code' => 'b', 'company_id' => 'Acme'])->assertCreated()->assertJsonPath('company_id', 'Acme');
    }

    public function test_a_models_records_are_lines_of_other_models_without_a_foreign_key(): void
    {
        $orders = $this->model('mc_orders', [['title', 'string', []], ['items', 'detail', ['ref_meta_id' => $this->model->id]]]);
        $bills = $this->model('mc_bills', [['title', 'string', []], ['items', 'detail', ['ref_meta_id' => $this->model->id]]]);
        foreach ([$orders, $bills] as $meta) {
            $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk()->assertJsonPath('plan.problems', []);
        }
        $save = fn (Meta $meta, string $name) => $this->postJson("/api/metas/{$meta->id}/data", ['title' => 'T', 'items' => [['name' => $name, 'src_record_id' => 99]]])->assertCreated()->json();
        $order = $save($orders, 'Pen');
        $bill = $save($bills, 'Cup');

        // Both records have the same id: each keeps its own lines, also when one is changed or deleted.
        $this->assertSame($order['id'], $bill['id']);
        $this->assertSame([[$orders->id, $order['id']], [$bills->id, $bill['id']]], DB::table('mc_items')->orderBy('id')->get()->map(fn ($r) => [$r->src_meta_id, $r->src_record_id])->all());
        $this->assertSame(CustomerSchema::current()->id, DB::table('mc_items')->value('company_id'));
        $url = "/api/metas/{$orders->id}/data/{$order['id']}";
        $this->putJson($url, ['title' => 'T', 'items' => [['id' => $order['items'][0]['id'], 'name' => 'Pencil'], ['name' => 'Ink']]])->assertOk();
        $this->assertSame(['Pencil', 'Ink'], array_column($this->getJson($url)->assertOk()->json('items'), 'name'));
        $this->deleteJson($url)->assertNoContent();
        $this->assertSame(['Cup'], DB::table('mc_items')->pluck('name')->all());

        // A form over the model's table finds the same lines; a second detail over them is refused.
        $form = Meta::create(['code' => 'mc_bill_form', 'name' => 'F', 'table_name' => 'mc_bills', 'type_id' => MetaType::where('code', 'form')->value('id'), 'is_active' => true]);
        $this->param($form, 'title', 'string', 1);
        $this->param($form, 'items', 'detail', 2, ['ref_meta_id' => $this->model->id]);
        $this->getJson("/api/metas/{$form->id}/data/{$bill['id']}")->assertOk()->assertJsonPath('items.0.name', 'Cup');
        $this->param($form, 'more', 'detail', 3, ['ref_meta_id' => $this->model->id]);
        $this->getJson("/api/metas/{$form->id}/data/{$bill['id']}")->assertUnprocessable();
    }

    public function test_a_multiselect_saves_a_line_for_each_pick(): void
    {
        $tags = $this->model('mc_tags', [['name', 'string', []]]);
        $picks = $this->model('mc_picks', [['note', 'string', ['default_value' => 'new']], ['tag_id', 'integer', []]]);
        $post = $this->model('mc_posts', [['title', 'string', []]]);
        $field = ['order_number' => 2, 'field_path' => 'tags', 'param_name' => 'tags', 'data_type' => 'detail', 'render_type' => 'multiselect', 'is_show' => true, 'is_required' => true, 'ref_meta_id' => $picks->id];
        $this->postJson("/api/metas/{$post->id}/params", $field)->assertJsonValidationErrors('ref_meta_id');
        MetaParam::where('main_meta_id', $picks->id)->where('field_path', 'tag_id')->first()->update(['is_select' => true, 'ref_meta_id' => $tags->id]);
        $this->postJson("/api/metas/{$post->id}/params", $field)->assertCreated();
        foreach ([$tags, $picks, $post] as $meta) {
            $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk()->assertJsonPath('plan.problems', []);
        }
        $a = $this->postJson("/api/metas/{$tags->id}/data", ['name' => 'A'])->json('id');
        $b = $this->postJson("/api/metas/{$tags->id}/data", ['name' => 'B'])->json('id');

        $this->postJson("/api/metas/{$post->id}/data", ['title' => 'T', 'tags' => []])->assertJsonValidationErrors('tags');
        $saved = $this->postJson("/api/metas/{$post->id}/data", ['title' => 'T', 'tags' => [['tag_id' => $a], ['tag_id' => $b]]])->assertCreated()->assertJsonPath('tags.1.note', 'new')->json();
        $this->putJson("/api/metas/{$post->id}/data/{$saved['id']}", ['title' => 'T', 'tags' => [['id' => $saved['tags'][1]['id'], 'tag_id' => $b]]])->assertOk();
        $this->assertSame([$b], DB::table('mc_picks')->pluck('tag_id')->all());
    }

    public function test_a_params_description_is_kept_and_copied(): void
    {
        $id = $this->postJson("/api/metas/{$this->model->id}/params", ['field_path' => 'size', 'param_name' => 'size', 'data_type' => 'string', 'order_number' => 5, 'description' => 'In centimetres'])
            ->assertCreated()->assertJsonPath('description', 'In centimetres')->json('id');
        $this->putJson("/api/params/{$id}", ['description' => 'In metres'])->assertOk();
        $this->postJson("/api/metas/{$this->model->id}/copy", ['code' => 'mc_copy'])->assertCreated();
        $this->assertSame(['In metres', 'In metres'], MetaParam::where('field_path', 'size')->pluck('description')->all());
    }
}
