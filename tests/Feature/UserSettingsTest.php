<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\Role;
use App\Models\User;
use App\Support\Criteria;
use App\Support\CustomerSchema;
use App\Support\SessionValues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A form with no table whose fields name a setting (meta_params.config) keeps the settings themselves. */
class UserSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $bat;

    private User $saraa;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
        $role = Role::create(['name' => 'Seller', 'code' => 'seller']);
        [$this->bat, $this->saraa] = User::factory()->count(2)->create()->each(fn (User $u) => $u->roles()->attach($role))->all();
    }

    /** @param array<string, mixed> $config */
    private function form(string $code, array $config = []): Meta
    {
        $meta = Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', 'form')->value('id'), 'is_active' => true, 'json_config' => $config]);
        foreach ([['rows', 'integer'], ['tax', 'boolean'], ['footer', 'string']] as $i => [$field, $type]) {
            $this->postJson("/api/metas/{$meta->id}/params", ['order_number' => $i, 'field_path' => $field, 'param_name' => $field, 'data_type' => $type, 'config' => "sales.{$field}"])->assertCreated()->assertJsonPath('config', "sales.{$field}");
        }
        $this->putJson("/api/metas/{$meta->id}/permissions", ['rows' => [['role_id' => Role::where('code', 'seller')->value('id'), 'can_view' => true, 'can_edit' => true]]])->assertOk();

        return $meta;
    }

    public function test_a_persons_own_settings_win_over_the_companys_and_follow_it_when_emptied(): void
    {
        $company = "/api/metas/{$this->form('sales_company', ['settings_for' => 'company'])->id}/data/settings";
        $mine = "/api/metas/{$this->form('sales_mine')->id}/data/settings";
        $this->putJson($company, ['rows' => 20, 'tax' => true, 'footer' => 'Thanks'])->assertOk()->assertExactJson(['rows' => '20', 'tax' => '1', 'footer' => 'Thanks']);

        Sanctum::actingAs($this->bat);
        $this->getJson($mine)->assertOk()->assertExactJson(['rows' => '20', 'tax' => '1', 'footer' => 'Thanks']);
        $this->putJson($mine, ['rows' => 'many'])->assertJsonValidationErrors('rows');
        $this->putJson($mine, ['rows' => 50, 'tax' => true, 'footer' => 'Thanks'])->assertOk()->assertJsonPath('rows', '50');
        // Only what they changed became their own.
        $this->assertSame(1, DB::table('config_user_value')->where('user_id', $this->bat->id)->count());
        $this->getJson('/api/run/config')->assertExactJson(['sales.rows' => '50', 'sales.tax' => '1', 'sales.footer' => 'Thanks']);
        $this->getJson($company)->assertJsonPath('rows', '20');

        Sanctum::actingAs($this->saraa);
        $this->getJson('/api/run/config')->assertJsonFragment(['sales.rows' => '20']);

        Sanctum::actingAs($this->bat);
        $this->putJson($mine, ['rows' => null])->assertOk()->assertJsonPath('rows', '20');
    }

    public function test_queries_defaults_and_criteria_use_settings_by_name(): void
    {
        $mine = $this->form('sales_mine');
        $get = Meta::create(['code' => 'us_get', 'name' => 'Get', 'type_id' => MetaType::where('code', 'get')->value('id'), 'is_active' => true, 'query_string' => 'SELECT :config_sales_rows AS n']);
        $this->putJson("/api/metas/{$get->id}/permissions", ['rows' => [['role_id' => Role::where('code', 'seller')->value('id'), 'can_view' => true]]])->assertOk();

        Sanctum::actingAs($this->bat);
        // Known before it is set, so a request can't supply it.
        $this->getJson("/api/metas/{$get->id}/fill?params[config_sales_rows]=9")->assertOk()->assertJsonPath('n', null);
        $this->putJson("/api/metas/{$mine->id}/data/settings", ['rows' => 50, 'tax' => false])->assertOk();
        $this->getJson("/api/metas/{$get->id}/fill")->assertOk()->assertJsonPath('n', '50');
        $this->getJson('/api/user/session')->assertJsonFragment(['config_sales_rows' => '50', 'config_sales_tax' => 0, 'config_sales_footer' => null]);
        $this->assertSame('n 50', SessionValues::fill('n {config_sales_rows}', $this->bat));
        $this->assertTrue(Criteria::passes('config_sales_rows > 9 && !config_sales_tax', Criteria::userVars($this->bat)));
        $this->assertFalse(Criteria::passes('config_sales_rows > 9', Criteria::userVars($this->saraa)));
    }

    public function test_a_companys_settings_stay_in_it(): void
    {
        config(['customers.single' => false]);
        $form = $this->form('sales_company', ['settings_for' => 'company']);
        $url = "/api/metas/{$form->id}/data/settings";
        $one = Customer::create(['code' => 'one', 'name' => 'One', 'schema_name' => 'one']);
        $two = Customer::create(['code' => 'two', 'name' => 'Two', 'schema_name' => 'two']);

        // Outside a company they would be everyone's.
        CustomerSchema::forget();
        $this->putJson($url, ['rows' => 5])->assertUnprocessable();
        CustomerSchema::run($one, fn () => $this->putJson($url, ['rows' => 5])->assertOk());
        CustomerSchema::run($one, fn () => $this->getJson('/api/run/config')->assertExactJson(['sales.rows' => '5']));
        CustomerSchema::run($two, fn () => $this->getJson('/api/run/config')->assertExactJson([]));
        CustomerSchema::run($two, fn () => $this->getJson($url)->assertJsonPath('rows', null));
    }

    public function test_only_a_form_with_no_table_keeps_settings_and_never_secrets(): void
    {
        $form = $this->form('sales_mine');
        $param = ['field_path' => 'key', 'param_name' => 'key', 'data_type' => 'string', 'order_number' => 9];
        $this->postJson("/api/metas/{$form->id}/params", $param + ['render_type' => 'secret', 'config' => 'sales.key'])->assertUnprocessable();
        $this->postJson("/api/metas/{$form->id}/params", $param + ['config' => 'no spaces'])->assertJsonValidationErrors('config');
        $this->postJson("/api/metas/{$form->id}/params", $param)->assertCreated();
        // A field with no setting says so instead of losing what was typed.
        $this->putJson("/api/metas/{$form->id}/data/settings", ['key' => 'typed'])->assertJsonValidationErrors('key');

        $form->update(['table_name' => 'proc_items']);
        $this->postJson("/api/metas/{$form->id}/params", ['field_path' => 'x', 'param_name' => 'x', 'data_type' => 'string', 'config' => 'sales.x'])->assertUnprocessable();
        $this->assertSame(4, MetaParam::where('main_meta_id', $form->id)->count());

        Sanctum::actingAs(User::factory()->create());
        $this->putJson("/api/metas/{$form->id}/data/settings", ['rows' => 1])->assertForbidden();
    }
}
