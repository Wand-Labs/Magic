<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\Role;
use App\Models\User;
use App\Support\CustomerSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** People keep their own views of a model, and a model's records are kept to the company or not. */
class OwnViewsTest extends TestCase
{
    use RefreshDatabase;

    private Meta $model;

    private User $admin;

    private User $bat;

    private User $saraa;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->admin = User::factory()->admin()->create());
        $this->other = Customer::create(['code' => 'other', 'name' => 'Other', 'schema_name' => 'other']);
        $this->model = Meta::create(['code' => 'ov_items', 'name' => 'Items', 'type_id' => MetaType::where('code', 'model')->value('id'), 'is_active' => true]);
        foreach ([['name', 'string'], ['amount', 'decimal']] as $i => [$field, $type]) {
            MetaParam::create(['main_meta_id' => $this->model->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field, 'data_type' => $type, 'is_show' => true, 'is_criteria' => true]);
        }
        $this->postJson("/api/metas/{$this->model->id}/structure/apply")->assertOk();
        $this->postJson("/api/metas/{$this->model->id}/data", ['name' => 'Pen', 'amount' => 5])->assertCreated();

        $role = Role::create(['name' => 'Seller', 'code' => 'seller']);
        $this->putJson("/api/metas/{$this->model->id}/permissions", ['rows' => [['role_id' => $role->id, 'can_view' => true]]])->assertOk();
        [$this->bat, $this->saraa] = User::factory()->count(2)->create()->all();
        $this->bat->roles()->attach($role);
        $this->saraa->roles()->attach($role);
    }

    public function test_people_keep_and_share_views_within_their_company(): void
    {
        $url = "/api/metas/{$this->model->id}/views";
        $config = ['view' => 'table', 'filters' => ['name' => 'Pen'], 'sort' => ['column' => 'amount', 'direction' => 'descending'], 'hidden' => ['amount']];

        Sanctum::actingAs($this->bat);
        $id = $this->postJson($url, ['name' => 'Pens', 'config' => $config])->assertCreated()->assertJsonPath('config', $config)->assertJsonPath('is_shared', false)->json('id');
        $this->postJson($url, ['name' => 'x', 'config' => ['sql' => '1'] + $config])->assertUnprocessable();
        $this->postJson($url, ['name' => 'x', 'config' => ['search' => str_repeat('a', 30000)] + $config])->assertUnprocessable();

        Sanctum::actingAs($this->saraa);
        $this->getJson($url)->assertOk()->assertJsonCount(0);
        $this->putJson("{$url}/{$id}", ['name' => 'Mine'])->assertNotFound();
        Sanctum::actingAs($this->bat);
        $this->putJson("{$url}/{$id}", ['is_shared' => true])->assertOk();
        Sanctum::actingAs($this->saraa);
        $this->getJson($url)->assertJsonPath('0.by', $this->bat->name)->assertJsonPath('0.can_edit', false);
        $this->deleteJson("{$url}/{$id}")->assertForbidden();

        // Companies use the same metas, but what one shares stays in it, for pivot versions as well.
        Sanctum::actingAs($this->bat);
        $pivots = "/api/metas/{$this->model->id}/pivots";
        $this->postJson($pivots, ['name' => 'P', 'is_shared' => true, 'layout' => ['rows' => ['name'], 'cols' => [], 'agg' => 'count', 'value' => '']])->assertCreated();
        CustomerSchema::run($this->other, function () use ($url, $pivots, $id) {
            Sanctum::actingAs($this->admin);
            $this->getJson($url)->assertOk()->assertJsonCount(0);
            $this->getJson($pivots)->assertOk()->assertJsonCount(0, 'versions');
            $this->deleteJson("{$url}/{$id}")->assertNotFound();
        });
        Sanctum::actingAs($this->admin);
        $this->deleteJson("{$url}/{$id}")->assertNoContent();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertForbidden();
    }

    public function test_people_draw_their_own_chart_of_what_they_can_open(): void
    {
        $url = "/api/metas/{$this->model->id}";
        $config = ['type' => 'kpi', 'measures' => [['agg' => 'sum', 'column' => 'amount']]];
        Sanctum::actingAs($this->bat);
        $this->getJson("{$url}/columns")->assertOk()->assertJsonPath('0.name', 'name');
        $this->postJson("{$url}/chart/preview?filter[name]=Pen", ['config' => $config])->assertOk()->assertJsonPath('kpi.value', 5);
        $this->postJson("{$url}/chart/preview?filter[name]=Cup", ['config' => $config])->assertOk()->assertJsonPath('kpi.value', null);
        // Names out of another table are not theirs to ask for.
        $this->postJson("{$url}/chart/preview", ['config' => ['x' => 'name', 'x_lookup' => ['meta_id' => $this->model->id, 'label_field' => 'amount']]])->assertOk()->assertJsonPath('rows.0.label', 'Pen');
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("{$url}/chart/preview", ['config' => $config])->assertForbidden();
        $this->getJson("{$url}/columns")->assertForbidden();
    }

    public function test_only_the_platform_owner_shows_companies_each_others_records(): void
    {
        $url = "/api/metas/{$this->model->id}";
        config(['customers.single' => false]);
        $seen = fn () => CustomerSchema::run($this->other, fn () => $this->getJson("{$url}/data")->assertOk()->json('total'));
        $this->getJson("{$url}/structure")->assertOk()->assertJsonPath('by_company', true)->assertJsonPath('can_share', false);
        $this->putJson("{$url}/structure/company", ['by_company' => false])->assertForbidden();
        $this->assertSame(0, $seen());

        $this->admin->forceFill(['is_platform_owner' => true])->save();
        $this->putJson("{$url}/structure/company", ['by_company' => false])->assertOk()->assertJsonPath('by_company', false);
        $this->assertSame(1, $seen());
        // Records keep their company, so switching it on again parts them; any administrator may do that.
        CustomerSchema::run($this->other, fn () => $this->postJson("{$url}/data", ['name' => 'Cup', 'amount' => 1])->assertCreated());
        $this->admin->forceFill(['is_platform_owner' => false])->save();
        $this->putJson("{$url}/structure/company", ['by_company' => true])->assertOk()->assertJsonPath('by_company', true);
        $this->assertSame(1, $seen());
        $this->getJson("{$url}/data")->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Pen');
        Sanctum::actingAs($this->bat);
        $this->putJson("{$url}/structure/company", ['by_company' => true])->assertForbidden();
    }
}
