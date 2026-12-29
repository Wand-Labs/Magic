<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\User;
use App\Support\MetaCopy;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ModelMetaTest extends TestCase
{
    use RefreshDatabase;

    private Meta $model;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->model = Meta::create([
            'code' => 'md_books', 'name' => 'Books', 'type_id' => MetaType::where('code', 'model')->value('id'),
            // Its code is its table: neither of these is used.
            'table_name' => 'other', 'query_string' => 'SELECT 1', 'is_active' => true,
        ]);
        foreach ([['title', 'Title', 'string', ['is_required' => true, 'is_criteria' => true]], ['isbn', 'ISBN', 'string', ['is_unique' => true]], ['pages', 'Pages', 'integer', []]] as $i => [$field, $label, $type, $extra]) {
            MetaParam::create($extra + ['main_meta_id' => $this->model->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field, 'label_name' => $label, 'data_type' => $type, 'is_show' => true]);
        }
        $this->postJson("/api/metas/{$this->model->id}/structure/apply", ['make_screens' => true])->assertOk()
            ->assertJsonPath('grid_id', null)->assertJsonPath('form_id', null)->assertJsonPath('plan.changes', []);
    }

    public function test_one_meta_is_the_table_the_grid_and_the_form(): void
    {
        $id = $this->model->id;
        $this->assertSame(1, Meta::where('table_name', 'md_books')->count());
        $this->assertSame(['add', 'edit', 'delete', 'import'], MetaAction::where('grid_meta_id', $id)->where('form_meta_id', $id)->orderBy('order_number')->pluck('action')->all());

        $this->postJson("/api/metas/{$id}/data", ['pages' => 1])->assertUnprocessable();
        $row = $this->postJson("/api/metas/{$id}/data", ['title' => 'Dune', 'isbn' => '1', 'pages' => 412])->assertCreated()->json('id');
        $this->postJson("/api/metas/{$id}/data", ['title' => 'Emma', 'isbn' => '2'])->assertCreated();
        $this->putJson("/api/metas/{$id}/data/{$row}", ['title' => 'Dune', 'isbn' => '1', 'pages' => 500])->assertOk();

        $this->getJson("/api/metas/{$id}/data?filter[title]=dun")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.pages', 500);
        $this->deleteJson("/api/metas/{$id}/data/{$row}")->assertSuccessful();
        $this->assertSame(['Emma'], DB::table('md_books')->pluck('title')->all());
    }

    public function test_it_fills_forms_as_a_get_with_the_record_asked_for(): void
    {
        $id = $this->model->id;
        DB::table('md_books')->insert([['title' => 'Dune', 'isbn' => '1', 'pages' => 412], ['title' => 'Emma', 'isbn' => '2', 'pages' => 300]]);

        $this->getJson("/api/metas/{$id}/fill?params[isbn]=1")->assertOk()->assertJsonPath('title', 'Dune');
        $this->getJson("/api/metas/{$id}/fill?params[isbn]=9")->assertOk()->assertExactJson([]);
        $this->getJson("/api/metas/{$id}/fill?params[isbn]=")->assertOk()->assertExactJson([]);
        $this->getJson("/api/metas/{$id}/fill")->assertOk()->assertExactJson([]);
        $this->getJson("/api/metas/{$id}/fill?params[nope]=1")->assertUnprocessable();
        $this->postJson('/api/run', ['code' => 'md_books', 'params' => ['isbn' => '2']])->assertOk()->assertJsonPath('result.title', 'Emma');
    }

    public function test_it_loads_an_excel_file_and_can_update_by_a_unique_column(): void
    {
        $id = $this->model->id;
        $this->get("/api/metas/{$id}/import/template")->assertOk();
        $send = fn (array $rows) => $this->post("/api/metas/{$id}/import", ['file' => UploadedFile::fake()->createWithContent('books.xlsx', Xlsx::write('Books', ['Title', 'ISBN', 'Pages'], $rows))], ['Accept' => 'application/json']);

        $send([['Dune', 'a1', 412], ['Emma', 'a2', 300]])->assertOk()->assertJsonPath('saved', true)->assertJsonPath('inserted', 2);

        $this->patchJson("/api/metas/{$id}", ['json_config_patch' => ['mode' => 'upsert']])->assertOk();
        $send([['Dune', 'a1', 500], ['Ulysses', 'a3', 730]])->assertOk()->assertJsonPath('inserted', 1)->assertJsonPath('updated', 1);
        $this->assertSame(500, (int) DB::table('md_books')->where('isbn', 'a1')->value('pages'));
    }

    public function test_its_records_move_through_a_workflow(): void
    {
        $id = $this->model->id;
        $row = $this->postJson("/api/metas/{$id}/data", ['title' => 'Dune', 'isbn' => '1'])->assertCreated()->json('id');
        $workflow = Meta::create(['code' => 'md_flow', 'name' => 'Flow', 'type_id' => MetaType::where('code', 'workflow')->value('id'), 'is_active' => true]);
        $draft = $this->postJson("/api/workflows/{$workflow->id}/statuses", ['code' => 'draft', 'name' => 'Draft'])->assertCreated()->json('id');
        $move = $this->postJson("/api/workflows/{$workflow->id}/transitions", ['prev_status_id' => null, 'next_status_id' => $draft, 'is_transition' => true])->assertCreated()->json('id');

        // Chosen after the table was made: applying gives the workflow the table.
        $this->putJson("/api/metas/{$id}", ['ref_meta_id' => $workflow->id])->assertOk();
        $this->getJson("/api/metas/{$id}/structure")->assertOk()->assertJsonPath('changes.0.kind', 'change')->assertJsonPath('changes.0.column', 'status_id');
        $this->postJson("/api/metas/{$id}/structure/apply")->assertOk()->assertJsonPath('plan.changes', [])->assertJsonPath('plan.problems', []);
        $this->assertSame('md_books', $workflow->fresh()->table_name);

        $this->postJson("/api/workflows/{$workflow->id}/records/{$row}/move", ['transition_id' => $move, 'source_id' => $id])->assertOk()->assertJsonPath('status.name', 'Draft');
        $this->getJson("/api/metas/{$id}/data")->assertOk()->assertJsonPath('data.0.status_id', $draft);

        // Saving a record leaves its status alone; only a move changes it.
        $this->putJson("/api/metas/{$id}/data/{$row}", ['title' => 'Dune 2', 'isbn' => '1', 'status_id' => null])->assertOk();
        $this->assertSame($draft, (int) DB::table('md_books')->where('id', $row)->value('status_id'));
        MetaParam::create(['main_meta_id' => $id, 'order_number' => 9, 'field_path' => 'status_id', 'param_name' => 'status_id', 'data_type' => 'integer', 'is_show' => true]);
        $this->postJson("/api/metas/{$id}/structure/apply")->assertOk()->assertJsonPath('changes', []);
        $this->putJson("/api/metas/{$id}/data/{$row}", ['title' => 'Dune 3', 'isbn' => '1', 'status_id' => null])->assertOk();
        $this->assertSame($draft, (int) DB::table('md_books')->where('id', $row)->value('status_id'), 'showing the status does not make it a field to change');
    }

    public function test_a_workflow_of_another_table_is_refused(): void
    {
        $workflow = Meta::create(['code' => 'md_flow', 'name' => 'Flow', 'type_id' => MetaType::where('code', 'workflow')->value('id'), 'table_name' => 'orders', 'is_active' => true]);
        $this->model->update(['ref_meta_id' => $workflow->id]);

        $this->postJson("/api/metas/{$this->model->id}/structure/apply")->assertUnprocessable();
        $this->assertSame('orders', $workflow->fresh()->table_name);
    }

    public function test_its_code_names_its_table_until_the_table_is_made(): void
    {
        $this->assertSame('md_books', $this->model->fresh()->table_name);
        $this->assertNull($this->model->fresh()->query_string);
        $new = $this->postJson('/api/metas', ['code' => 'Md_Authors', 'name' => 'Authors', 'type_id' => $this->model->type_id])->assertCreated()->json('id');
        $this->assertSame('md_authors', Meta::find($new)->table_name);
        $this->putJson("/api/metas/{$new}", ['code' => 'md_writers'])->assertOk();
        $this->assertSame('md_writers', Meta::find($new)->table_name);

        // A made table keeps its name, and its records.
        $this->putJson("/api/metas/{$this->model->id}", ['code' => 'md_titles'])->assertOk();
        $this->assertSame('md_books', $this->model->fresh()->table_name);
    }

    public function test_a_linked_meta_is_a_section_not_a_column_and_shows_only_the_records_of_one(): void
    {
        $id = $this->model->id;
        $loans = Meta::create(['code' => 'md_loans', 'name' => 'Loans', 'type_id' => $this->model->type_id, 'is_active' => true]);
        MetaParam::create(['main_meta_id' => $loans->id, 'order_number' => 1, 'field_path' => 'book_id', 'param_name' => 'book_id', 'data_type' => 'integer', 'is_select' => true, 'ref_meta_id' => $id, 'is_show' => true]);
        $this->postJson("/api/metas/{$loans->id}/structure/apply")->assertOk();

        $this->postJson("/api/metas/{$id}/params", ['field_path' => 'loans', 'param_name' => 'loans', 'label_name' => 'Loans', 'data_type' => 'subgrid', 'ref_meta_id' => $loans->id, 'is_show' => true, 'order_number' => 9])->assertCreated();
        $this->getJson("/api/metas/{$id}/structure")->assertOk()->assertJsonPath('changes', [])->assertJsonPath('problems', []);

        $dune = $this->postJson("/api/metas/{$id}/data", ['title' => 'Dune', 'isbn' => '1'])->assertCreated()->json('id');
        $emma = $this->postJson("/api/metas/{$id}/data", ['title' => 'Emma', 'isbn' => '2'])->assertCreated()->json('id');
        $this->postJson("/api/metas/{$loans->id}/data", ['book_id' => $dune])->assertCreated();
        $this->postJson("/api/metas/{$loans->id}/data", ['book_id' => $emma])->assertCreated();
        $this->getJson("/api/metas/{$loans->id}/data?scope[book_id]={$dune}")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.book_id', $dune);
    }

    public function test_without_a_permission_nothing_can_be_read_added_or_imported(): void
    {
        $id = $this->model->id;
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/metas/{$id}/data")->assertForbidden();
        $this->getJson("/api/metas/{$id}/fill?params[id]=1")->assertForbidden();
        $this->postJson("/api/metas/{$id}/data", ['title' => 'x'])->assertForbidden();
        $this->postJson("/api/metas/{$id}/import")->assertForbidden();
        $this->postJson("/api/metas/{$id}/structure/apply")->assertForbidden();
    }

    public function test_a_copys_buttons_open_the_copy(): void
    {
        $copy = MetaCopy::copy($this->model, 'md_books_2', 'Books 2', null);

        $this->assertSame('md_books_2', $copy->table_name);
        $this->postJson("/api/metas/{$copy->id}/structure/apply")->assertOk();
        $this->assertSame([$copy->id], MetaAction::where('grid_meta_id', $copy->id)->distinct()->pluck('form_meta_id')->all());
    }

    public function test_new_customer_schemas_get_the_model_type(): void
    {
        $this->assertStringContainsString("'model', 'Model'", File::get(config('customers.core_file')));
    }
}
