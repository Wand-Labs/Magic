<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\Role;
use App\Models\User;
use App\Support\Documents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Connector fields: a record connected to records of another meta, kept in meta_record_map. */
class ConnectorTest extends TestCase
{
    use RefreshDatabase;

    private Meta $people;

    private Meta $events;

    private MetaParam $guests;

    /** @var list<int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->people = $this->model('cn_people');
        $this->events = $this->model('cn_events');
        $this->guests = MetaParam::create(['main_meta_id' => $this->events->id, 'order_number' => 5, 'field_path' => 'guests', 'param_name' => 'guests', 'label_name' => 'Guests', 'data_type' => 'connector', 'ref_meta_id' => $this->people->id, 'is_show' => true]);
        $this->ids = array_map(fn ($name) => $this->postJson("/api/metas/{$this->people->id}/data", ['name' => $name])->assertCreated()->json('id'), ['Bat', 'Saraa', 'Tuya']);
    }

    private function model(string $code): Meta
    {
        $meta = Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', 'model')->value('id'), 'is_active' => true]);
        MetaParam::create(['main_meta_id' => $meta->id, 'order_number' => 1, 'field_path' => 'name', 'param_name' => 'name', 'data_type' => 'string', 'is_show' => true, 'is_label' => true]);
        $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk();

        return $meta->refresh();
    }

    public function test_a_record_connects_to_records_of_another_meta(): void
    {
        [$bat, $saraa, $tuya] = $this->ids;
        $url = "/api/metas/{$this->events->id}/data";
        // No column: the model's table is still up to date.
        $this->getJson("/api/metas/{$this->events->id}/structure")->assertOk()->assertJsonPath('changes', []);

        $made = $this->postJson($url, ['name' => 'Party', 'guests' => [$bat, ['id' => $saraa, 'label' => 'x'], $bat]])->assertCreated()
            ->assertJsonPath('guests', [['id' => $bat, 'label' => 'Bat'], ['id' => $saraa, 'label' => 'Saraa']])->json('id');
        $this->assertDatabaseCount('meta_record_map', 2);
        $this->assertDatabaseHas('meta_record_map', ['src_meta_id' => $this->events->id, 'src_record_id' => $made, 'trg_meta_id' => $this->people->id, 'trg_record_id' => $bat]);

        // Left out of a save they stay; sent, the list is what it says.
        $this->putJson("{$url}/{$made}", ['name' => 'Big party'])->assertOk()->assertJsonCount(2, 'guests');
        $this->putJson("{$url}/{$made}", ['guests' => [$saraa, $tuya]])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.guests.*.label', ['Saraa', 'Tuya']);
        $this->assertSame('Saraa, Tuya', Documents::record($this->events, $made, auth()->user())['names']['guests']);

        // A deleted record leaves no connections, whichever side it was on.
        $this->deleteJson("/api/metas/{$this->people->id}/data/{$tuya}")->assertNoContent();
        $this->assertDatabaseCount('meta_record_map', 1);
        $this->deleteJson("{$url}/{$made}")->assertNoContent();
        $this->assertDatabaseCount('meta_record_map', 0);
    }

    public function test_only_records_the_person_may_see_connect_and_hidden_ones_stay(): void
    {
        [$bat, $saraa] = $this->ids;
        $url = "/api/metas/{$this->events->id}/data";
        $this->postJson($url, ['name' => 'Party', 'guests' => [999999]])->assertUnprocessable()->assertJsonValidationErrors('guests');
        $made = $this->postJson($url, ['name' => 'Party', 'guests' => [$bat, $saraa]])->assertCreated()->json('id');

        // Another company's record is neither shown, nor connected, nor taken off by a save.
        DB::table('cn_people')->where('id', $bat)->update(['company_id' => 12345]);
        $this->getJson("{$url}/{$made}")->assertOk()->assertJsonPath('guests.*.label', ['Saraa']);
        $this->putJson("{$url}/{$made}", ['guests' => []])->assertOk()->assertJsonPath('guests', []);
        $this->assertSame([$bat], DB::table('meta_record_map')->pluck('trg_record_id')->all());
        $this->postJson($url, ['name' => 'Other', 'guests' => [$bat]])->assertUnprocessable();

        // Someone who may use the events but not read the people can't connect them.
        $this->guests->update(['is_required' => true]);
        $this->postJson($url, ['name' => 'Empty'])->assertUnprocessable()->assertJsonValidationErrors('guests');
        $role = Role::create(['name' => 'Host', 'code' => 'host']);
        $this->putJson("/api/metas/{$this->events->id}/permissions", ['rows' => [['role_id' => $role->id, 'can_view' => true, 'can_create' => true]]])->assertOk();
        $user = User::factory()->create();
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->postJson($url, ['name' => 'Mine', 'guests' => [$saraa]])->assertUnprocessable()->assertJsonValidationErrors('guests');
    }

    public function test_a_button_connects_a_row_with_or_without_a_connector_field(): void
    {
        [$bat, $saraa, $tuya] = $this->ids;
        $row = $this->postJson("/api/metas/{$this->events->id}/data", ['name' => 'Party', 'guests' => [$bat]])->assertCreated()->json('id');
        $button = ['action' => 'connector', 'label' => 'Connect'];
        $form = Meta::create(['code' => 'cn_form', 'name' => 'Form', 'type_id' => MetaType::where('code', 'form')->value('id')]);
        $this->postJson("/api/metas/{$this->events->id}/actions", $button + ['form_meta_id' => $form->id])->assertJsonValidationErrors('form_meta_id');
        $action = $this->postJson("/api/metas/{$this->events->id}/actions", $button + ['form_meta_id' => $this->people->id])->assertCreated()->assertJsonPath('needs_row', true)->json('id');
        $url = "/api/metas/{$this->events->id}/connections/{$action}/{$row}";

        // It shows what the field connects, and what it adds shows in the field.
        $this->getJson($url)->assertOk()->assertJsonPath('records.*.label', ['Bat'])->assertJsonPath('display_as', 'name');
        $this->putJson($url, ['ids' => [$saraa]])->assertOk()->assertJsonPath('records.*.label', ['Saraa']);
        $this->getJson("/api/metas/{$this->events->id}/data/{$row}")->assertJsonPath('guests.*.label', ['Saraa']);
        $this->putJson($url, ['ids' => [999999]])->assertUnprocessable();

        // Without a connector field the button keeps them itself.
        $back = $this->postJson("/api/metas/{$this->people->id}/actions", $button + ['form_meta_id' => $this->events->id])->assertCreated()->json('id');
        $this->putJson("/api/metas/{$this->people->id}/connections/{$back}/{$tuya}", ['ids' => [$row]])->assertOk()->assertJsonPath('records.*.id', [$row]);
        $this->assertDatabaseHas('meta_record_map', ['src_meta_id' => $this->people->id, 'src_record_id' => $tuya, 'trg_record_id' => $row, 'src_param_id' => null]);
        $this->getJson("/api/metas/{$this->people->id}/connections/{$action}/{$tuya}")->assertNotFound();

        // Seeing the grid is not enough to connect its rows.
        $role = Role::create(['name' => 'Reader', 'code' => 'reader']);
        foreach ([$this->events, $this->people] as $meta) {
            $this->putJson("/api/metas/{$meta->id}/permissions", ['rows' => [['role_id' => $role->id, 'can_view' => true]]])->assertOk();
        }
        $user = User::factory()->create();
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->putJson($url, ['ids' => []])->assertForbidden();
    }
}
