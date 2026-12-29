<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\User;
use App\Support\ProcessFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sections, tabs, a sidebar and columns are params that hold a form's fields, and each other. */
class FormLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->admin = User::factory()->admin()->create());
    }

    private function meta(string $type, string $code): Meta
    {
        return Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', $type)->value('id'), 'is_active' => true]);
    }

    private function add(Meta $meta, string $field, int $order, ?int $parent = null, array $more = []): int
    {
        return $this->postJson("/api/metas/{$meta->id}/params", $more + ['field_path' => $field, 'param_name' => $field, 'data_type' => 'string', 'is_show' => true, 'order_number' => $order, 'parent_id' => $parent])
            ->assertCreated()->json('id');
    }

    /** name | tabs[ people: section[ columns[ age, email ] ], phone ] | note */
    private function people(string $type = 'model'): array
    {
        $meta = $this->meta($type, 'fl_people');
        $layout = fn (string $as) => ['data_type' => 'layout', 'render_type' => $as];
        $this->add($meta, 'name', 1, null, ['is_required' => true]);
        $tabs = $this->add($meta, 'tabs', 2, null, $layout('tabs'));
        $this->add($meta, 'note', 3);
        $section = $this->add($meta, 'section', 1, $tabs, $layout('section'));
        $this->add($meta, 'phone', 2, $tabs);
        $columns = $this->add($meta, 'columns', 1, $section, $layout('columns'));
        $this->add($meta, 'email', 2, $columns);
        $this->add($meta, 'age', 1, $columns, ['data_type' => 'integer']);

        return [$meta, $tabs, $section, $columns];
    }

    private const FIELDS = ['name', 'age', 'email', 'phone', 'note'];

    public function test_fields_inside_sections_are_the_forms_own_fields_in_its_order(): void
    {
        [$meta] = $this->people();
        $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk();
        $this->assertSame(self::FIELDS, array_values(array_intersect(Schema::getColumnListing('fl_people'), [...self::FIELDS, 'tabs', 'section', 'columns'])));

        $this->postJson("/api/metas/{$meta->id}/data", ['name' => 'Ann', 'age' => 30, 'email' => 'a@b.c', 'phone' => '1', 'note' => 'x'])->assertCreated();
        $this->postJson("/api/metas/{$meta->id}/data", ['name' => 'Bob', 'age' => 'old'])->assertUnprocessable()->assertJsonValidationErrors('age');
        $this->assertSame('a@b.c', DB::table('fl_people')->value('email'));

        // A screen that knows no sections gets the fields as if at the top; one that draws them, the tree.
        $flat = $this->getJson("/api/metas/{$meta->id}/params")->assertOk()->json();
        $this->assertSame(self::FIELDS, array_values(array_intersect(array_column($flat, 'field_path'), self::FIELDS)));
        $this->assertNotContains('tabs', array_column($flat, 'field_path'));
        $tree = collect($this->getJson("/api/metas/{$meta->id}/params?layout=1&effective=1")->assertOk()->json());
        $tabs = $tree->firstWhere('field_path', 'tabs');
        $this->assertSame(['section', 'phone'], array_column($tabs['children'], 'field_path'));
        $this->assertSame(['age', 'email'], array_column($tabs['children'][0]['children'][0]['children'], 'field_path'));
    }

    public function test_a_flow_sees_a_forms_nested_fields(): void
    {
        [$form] = $this->people('form');
        $this->assertSame(self::FIELDS, array_column(ProcessFlow::ports($form, $this->admin)['inputs'], 'field'));
    }

    public function test_taking_a_section_away_keeps_its_fields(): void
    {
        [$meta, $tabs, $section, $columns] = $this->people('form');
        $this->deleteJson("/api/params/{$section}")->assertNoContent();
        $this->assertSame($tabs, MetaParam::withLayout()->find($columns)->parent_id);
        $this->deleteJson("/api/params/{$columns}")->assertNoContent();
        $this->assertSame($tabs, MetaParam::where('main_meta_id', $meta->id)->where('field_path', 'email')->value('parent_id'));

        // It can be changed and moved, but not into itself.
        $this->putJson("/api/params/{$tabs}", ['render_type' => 'sidebar'])->assertOk()->assertJsonPath('render_type', 'sidebar');
        $inner = $this->add($meta, 'inner', 9, $tabs, ['data_type' => 'layout', 'render_type' => 'section']);
        $this->putJson("/api/params/{$tabs}", ['parent_id' => $inner])->assertUnprocessable();
    }

    public function test_the_studio_saves_a_form_with_its_sections(): void
    {
        [$form] = $this->people('form');
        $tree = $this->getJson("/api/metas/{$form->id}/params?layout=1")->json();
        $saved = $this->putJson("/api/metas/{$form->id}/structure", ['items' => $tree])->assertOk()->json();
        $this->assertSame(['name', 'tabs', 'note'], array_column($saved, 'field_path'));
        $this->assertSame(8, MetaParam::withLayout()->where('main_meta_id', $form->id)->count());
    }

    public function test_import_keys_and_copies_reach_fields_inside_sections(): void
    {
        [$meta, , , $columns] = $this->people();
        // A label field is what an Excel import matches rows by, wherever it is laid out.
        MetaParam::where('main_meta_id', $meta->id)->where('field_path', 'email')->sole()->update(['is_label' => true]);
        $this->assertSame(['email'], $meta->labelParams()->pluck('field_path')->all());

        $copy = $this->postJson("/api/metas/{$meta->id}/copy", ['name' => 'Copy', 'code' => 'fl_copy'])->assertSuccessful()->json('id')
            ?? Meta::where('code', 'fl_copy')->value('id');
        $parent = MetaParam::where('main_meta_id', $copy)->where('field_path', 'email')->value('parent_id');
        $this->assertNotSame($columns, $parent);
        $this->assertSame('columns', MetaParam::withLayout()->where('main_meta_id', $copy)->find($parent)->render_type);
    }

    public function test_only_forms_and_models_are_laid_out(): void
    {
        $row = ['field_path' => 's', 'param_name' => 's', 'data_type' => 'layout', 'render_type' => 'tabs', 'order_number' => 1];
        $this->postJson("/api/metas/{$this->meta('datagrid', 'fl_grid')->id}/params", $row)->assertUnprocessable();
        $form = $this->meta('form', 'fl_form');
        $this->postJson("/api/metas/{$form->id}/params", ['render_type' => 'rows'] + $row)->assertUnprocessable();
        $this->postJson("/api/metas/{$form->id}/params", array_diff_key($row, ['render_type' => 1]))->assertUnprocessable();
    }
}
