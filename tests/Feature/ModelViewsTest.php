<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\User;
use App\Support\Documents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A model's tabs, its calendar, gantt and map, and the document its records print as. */
class ModelViewsTest extends TestCase
{
    use RefreshDatabase;

    private Meta $visits;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->visits = $this->model('mv_visits', [['name', 'string'], ['kind', 'string'], ['starts', 'date'], ['ends', 'date'], ['checked', 'date'], ['place', 'map']]);
        foreach ([['Early', 'a', '2026-01-05', '2026-01-08', '2026-03-01', '47.9,106.9'], ['Late', 'b', '2026-02-10', null, null, null]] as [$name, $kind, $starts, $ends, $checked, $place]) {
            $this->postJson("/api/metas/{$this->visits->id}/data", compact('name', 'kind', 'starts', 'ends', 'checked', 'place'))->assertCreated();
        }
    }

    /** @param  list<array{0: string, 1: string, 2?: array<string, mixed>}>  $fields */
    private function model(string $code, array $fields): Meta
    {
        $meta = Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', 'model')->value('id'), 'is_active' => true]);
        foreach ($fields as $i => $field) {
            $this->param($meta, $field[0], $field[1], $i + 1, $field[2] ?? []);
        }
        $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk();

        return $meta->refresh();
    }

    private function param(Meta $meta, string $field, string $type, int $order, array $more = []): MetaParam
    {
        return MetaParam::create($more + ['main_meta_id' => $meta->id, 'order_number' => $order, 'field_path' => $field, 'param_name' => $field, 'label_name' => $field, 'data_type' => $type, 'is_show' => true]);
    }

    private function names(Meta $meta, string $query): array
    {
        return collect($this->getJson("/api/metas/{$meta->id}/data?sort=name&{$query}")->assertOk()->json('data'))->pluck('name')->all();
    }

    public function test_tabs_show_other_metas_or_its_own_records_kept_to_values(): void
    {
        $other = $this->model('mv_other', [['name', 'string']]);
        $url = "/api/metas/{$this->visits->id}";
        $tabs = [
            ['label' => 'Kind A', 'meta_id' => null, 'view' => 'calendar', 'fixed' => ['kind' => 'a', 'name' => '']],
            ['label' => 'Others', 'meta_id' => $other->id, 'view' => null, 'fixed' => []],
        ];
        $this->patchJson($url, ['json_config_patch' => ['tabs' => $tabs]])->assertOk();
        // Another setting saved later leaves them.
        $this->patchJson($url, ['json_config_patch' => ['tab_style' => 'pill']])->assertOk();

        $saved = $this->getJson($url)->assertOk()->json('json_config');
        $this->assertSame('pill', $saved['tab_style']);
        $this->assertSame(['kind' => 'a'], $saved['tabs'][0]['fixed']);
        $this->assertSame(['calendar', null], array_column($saved['tabs'], 'view'));
        $this->assertSame([null, $other->id], array_column($saved['tabs'], 'meta_id'));
        // Tabs are settings: no column, no field.
        $this->getJson("{$url}/structure")->assertOk()->assertJsonPath('changes', []);
        $this->assertNotContains('tab', array_column($this->getJson("{$url}/params?layout=1")->json(), 'data_type'));
        $this->assertSame(['Early'], $this->names($this->visits, 'scope[kind]=a'));

        $this->postJson("{$url}/copy", ['code' => 'mv_copy'])->assertCreated();
        $this->assertCount(2, Meta::where('code', 'mv_copy')->first()->json_config['tabs']);

        // The tab of a deleted meta goes; it does not turn into the model's own.
        $other->delete();
        $this->assertSame(['Kind A'], array_column($this->getJson($url)->json('json_config.tabs'), 'label'));
        $this->patchJson($url, ['json_config_patch' => ['tabs' => null]])->assertOk()->assertJsonMissingPath('json_config.tabs');
    }

    public function test_a_view_places_records_by_its_own_fields(): void
    {
        // Left automatic: the first date starts a record, the second ends it on a gantt.
        $this->assertSame(['Early'], $this->names($this->visits, 'view=calendar&from=2026-01-01&to=2026-02-01'));
        $this->assertSame([], $this->names($this->visits, 'view=calendar&from=2026-01-07&to=2026-02-01'));
        $this->assertSame(['Early'], $this->names($this->visits, 'view=gantt&from=2026-01-07&to=2026-02-01'));
        $this->assertSame(['Early'], $this->names($this->visits, 'view=map&per_page=1000'));
        $this->assertSame(['Early', 'Late'], $this->names($this->visits, ''));

        $this->patchJson("/api/metas/{$this->visits->id}", ['json_config_patch' => ['view_calendar' => ['on' => true, 'start_field' => 'checked']]])->assertOk();
        $this->assertSame(['Early'], $this->names($this->visits, 'view=calendar&from=2026-02-01&to=2026-04-01'));
        $this->assertSame(['Early', 'Late'], $this->names($this->visits, 'view=gantt&from=2026-01-07&to=2026-04-01'));
    }

    public function test_a_record_prints_with_the_models_own_layout_and_linked_rows(): void
    {
        $notes = $this->model('mv_notes', [['visit_id', 'integer', ['is_select' => true, 'ref_meta_id' => $this->visits->id]], ['note', 'string']]);
        $this->param($this->visits, 'notes', 'subgrid', 9, ['ref_meta_id' => $notes->id]);
        $id = $this->getJson("/api/metas/{$this->visits->id}/data?sort=name")->json('data.0.id');
        $this->postJson("/api/metas/{$notes->id}/data", ['visit_id' => $id, 'note' => 'Bring keys'])->assertCreated();
        $this->postJson("/api/metas/{$notes->id}/data", ['visit_id' => $id + 1, 'note' => 'Not this one'])->assertCreated();

        $url = "/api/metas/{$this->visits->id}";
        $layout = $this->getJson("{$url}/layout")->assertOk()->assertJsonPath('saved', false)->json('layout');
        $table = collect($layout['sections'])->firstWhere('kind', 'table');
        $this->assertSame(['notes', ['note']], [$table['detail'], array_column($table['columns'], 'field')]);

        // Its form's layout setting is another thing, and neither overwrites the other.
        $this->patchJson($url, ['json_config_patch' => ['layout' => 'tabs']])->assertOk();
        $this->putJson("{$url}/layout", ['layout' => $layout, 'title' => 'Visit', 'number_field' => 'name'])->assertOk();
        $this->getJson("{$url}/layout")->assertOk()->assertJsonPath('saved', true);
        $this->assertSame('tabs', $this->getJson($url)->json('json_config.layout'));

        $meta = $this->visits->refresh();
        $record = Documents::record($meta, $id, auth()->user());
        $html = Documents::html($meta, Documents::layoutOf($meta), [$record]);
        $this->assertStringContainsString('Early', $html);
        $this->assertStringContainsString('Bring keys', $html);
        $this->assertStringNotContainsString('Not this one', $html);
        $pdf = $this->get("{$url}/data/{$id}/pdf")->assertOk();
        $this->assertStringContainsString('Visit Early.pdf', $pdf->headers->get('Content-Disposition'));

        // Someone who may open the visits but not the notes prints them without.
        $this->assertSame([], Documents::record($meta, $id, tap(User::factory()->create(), fn () => $meta->update(['is_open' => true])))['lines']['notes']);
    }
}
