<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\Role;
use App\Models\User;
use App\Support\Integrations\Integrations;
use App\Support\IntegrationTables;
use App\Support\SecretFields;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private const KHAN = ['name' => 'Khan', 'username' => 'corp-user', 'password' => 'corp-pass'];

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
    }

    private function url(string $code, string $rest = 'data'): string
    {
        return '/api/metas/'.Meta::where('code', $code)->value('id').'/'.$rest;
    }

    public function test_every_service_has_its_table_grid_and_form_in_the_app_menu(): void
    {
        $app = Meta::where('code', 'integrations_app')->value('id');
        foreach (Integrations::providers() as $key => $provider) {
            $columns = Schema::getColumnListing("int_{$key}");
            $this->assertSame([], array_diff(array_column($provider->fields(), 'key'), $columns), "{$key} has a column per field");
            $form = Meta::where('code', "int_{$key}_form")->firstOrFail();
            $this->assertEqualsCanonicalizing($provider->secretKeys(), MetaParam::where('main_meta_id', $form->id)->where('render_type', 'secret')->pluck('field_path')->all());
            $grid = Meta::where('code', "int_{$key}_grid")->value('id');
            $this->assertTrue(MetaParam::where('main_meta_id', $app)->where('ref_meta_id', $grid)->exists(), "{$key} is in the menu");
            $this->getJson("/api/metas/{$grid}/data")->assertOk();
        }
        $this->assertFalse(Meta::whereIn('code', ['screen_integrations', 'screen_bank'])->exists());
    }

    public function test_secrets_are_encrypted_never_sent_back_and_kept_when_left_alone(): void
    {
        $id = $this->postJson($this->url('int_khan_bank_form'), self::KHAN)->assertCreated()->assertJsonMissing(['password' => 'corp-pass'])->json('id');
        $stored = DB::table('int_khan_bank')->value('password');
        $this->assertNotSame('corp-pass', $stored);
        $this->assertSame('corp-pass', Integration::find($id)->secret('password'));

        $this->getJson($this->url('int_khan_bank_form', "data/{$id}"))->assertOk()->assertJsonPath('password', SecretFields::MASK);
        // Saved with the mask the form shows: the password stays; typed anew, it changes.
        $this->putJson($this->url('int_khan_bank_form', "data/{$id}"), ['name' => 'Khan 2', 'username' => 'corp-user', 'password' => SecretFields::MASK])->assertOk()->assertJsonMissing(['password' => $stored]);
        $this->assertSame($stored, DB::table('int_khan_bank')->value('password'));
        $this->putJson($this->url('int_khan_bank_form', "data/{$id}"), ['password' => 'new-pass'])->assertOk();
        $this->assertSame('new-pass', Integration::find($id)->secret('password'));

        // A form that doesn't mark the column as a secret still treats it as one.
        MetaParam::where('main_meta_id', Meta::where('code', 'int_khan_bank_form')->value('id'))->where('field_path', 'password')->update(['render_type' => null]);
        $this->getJson($this->url('int_khan_bank_form', "data/{$id}"))->assertJsonPath('password', SecretFields::MASK);
        $this->putJson($this->url('int_khan_bank_form', "data/{$id}"), ['password' => 'third-pass'])->assertOk();
        $this->assertSame('third-pass', Integration::find($id)->secret('password'));
    }

    public function test_a_logged_form_keeps_no_secrets_in_its_history(): void
    {
        $form = Meta::where('code', 'int_khan_bank_form')->firstOrFail();
        $form->update(['is_log' => true]);
        $id = $this->postJson($this->url('int_khan_bank_form'), self::KHAN)->assertCreated()->json('id');
        $this->putJson($this->url('int_khan_bank_form', "data/{$id}"), ['username' => 'other', 'password' => 'new-pass'])->assertOk();

        $log = json_encode(DB::table('record_log')->get());
        $this->assertStringContainsString('other', $log);
        $this->assertStringNotContainsString('new-pass', $log);
        $this->assertStringNotContainsString(trim(json_encode(DB::table('int_khan_bank')->value('password')), '"'), $log);
    }

    public function test_the_list_of_connections_follows_the_services_tables_and_is_read_only(): void
    {
        $id = $this->postJson($this->url('int_khan_bank_form'), self::KHAN)->assertCreated()->json('id');
        $other = $this->postJson($this->url('int_tdb_bank_form'), ['name' => 'TDB', 'client_id' => 'c', 'client_secret' => 's'])->assertCreated()->json('id');
        $this->assertNotSame($id, $other);
        $this->putJson($this->url('int_khan_bank_form', "data/{$id}"), ['name' => 'Payroll', 'is_active' => false])->assertOk();

        $rows = collect($this->getJson($this->url('int_connections_grid'))->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(['Khan Bank', 'Payroll', false], [$rows[$id]['service'], $rows[$id]['name'], $rows[$id]['is_active']]);
        $this->postJson($this->url('int_connections_grid'), ['name' => 'x'])->assertUnprocessable();

        $this->deleteJson($this->url('int_khan_bank_form', "data/{$id}"))->assertSuccessful();
        $this->assertSame([$other], DB::table('integrations')->pluck('id')->all());
    }

    public function test_connections_stay_with_administrators_even_for_a_role_given_their_metas(): void
    {
        $id = $this->postJson($this->url('int_khan_bank_form'), self::KHAN)->assertCreated()->json('id');
        $grid = Meta::where('code', 'int_khan_bank_grid')->firstOrFail();
        $form = Meta::where('code', 'int_khan_bank_form')->firstOrFail();
        $test = MetaAction::where('grid_meta_id', $grid->id)->get()->firstWhere('json_config.service', 'integration.test');
        Http::fake();

        Sanctum::actingAs($this->allow(User::factory()->create(), [$grid->id, $form->id], ['view', 'create', 'edit', 'delete']));
        $this->getJson("/api/metas/{$grid->id}/data")->assertForbidden();
        $this->getJson("/api/metas/{$form->id}/data/{$id}")->assertForbidden();
        $this->putJson("/api/metas/{$form->id}/data/{$id}", ['environment' => 'test'])->assertForbidden();
        $this->deleteJson("/api/metas/{$form->id}/data/{$id}")->assertForbidden();
        $this->postJson("/api/metas/{$grid->id}/service/{$test->id}", ['id' => $id])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_testing_a_connection_says_how_it_went_and_keeps_the_last_error(): void
    {
        $id = $this->postJson($this->url('int_khan_bank_form'), self::KHAN)->assertCreated()->json('id');
        $grid = Meta::where('code', 'int_khan_bank_grid')->value('id');
        $test = MetaAction::where('grid_meta_id', $grid)->get()->firstWhere('json_config.service', 'integration.test')->id;
        $accounts = [['number' => '5001', 'type' => 'D'], ['number' => '5002', 'type' => 'D']];
        Http::fake([
            'api.khanbank.com/v1/auth/token*' => Http::response(['access_token' => 'tok', 'access_token_expires_in' => 1799]),
            'api.khanbank.com/v1/accounts/' => Http::sequence()->push(['message' => 'Down for maintenance'], 500)->push(['accounts' => $accounts]),
        ]);

        $this->postJson("/api/metas/{$grid}/service/{$test}", ['id' => $id])->assertUnprocessable();
        $this->assertNotNull(DB::table('integrations')->value('last_error'));
        $this->postJson("/api/metas/{$grid}/service/{$test}", ['id' => $id])->assertOk()->assertJsonPath('message', 'Signed in. Found 2 accounts.');
        $this->assertNull(DB::table('int_khan_bank')->value('last_error'));
        $this->assertNotNull(DB::table('int_khan_bank')->value('last_used_at'));
    }

    public function test_only_administrators_make_service_buttons_and_only_over_their_tables(): void
    {
        $grid = Meta::where('code', 'bank_accounts_grid')->firstOrFail();
        $form = Meta::where('code', 'bank_account_form')->value('id');
        $button = ['action' => 'service', 'label' => 'Go', 'form_meta_id' => $form];
        $this->postJson("/api/metas/{$grid->id}/actions", $button)->assertUnprocessable();
        $wrong = $this->postJson("/api/metas/{$grid->id}/actions", $button + ['json_config' => ['service' => 'bank.unmatch']])->assertCreated()->json('id');
        $this->postJson("/api/metas/{$grid->id}/service/{$wrong}", ['id' => 1])->assertUnprocessable();

        $builder = User::factory()->create();
        $builder->roles()->attach(Role::create(['code' => 'integration_builder', 'name' => 'Builder', 'features' => ['build']])->id);
        $grid->forceFill(['created_by' => $builder->id])->save();
        Sanctum::actingAs($builder);
        $this->postJson("/api/metas/{$grid->id}/actions", $button + ['json_config' => ['service' => 'bank.read_all']])->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_connections_kept_the_old_way_move_into_the_services_table(): void
    {
        Schema::drop('int_khan_bank');
        Schema::table('integrations', function (Blueprint $table) {
            $table->json('settings')->nullable();
            $table->text('secrets')->nullable();
        });
        $old = fn (?string $secrets) => DB::table('integrations')->insertGetId(['provider' => 'khan_bank', 'name' => 'Old Khan', 'settings' => json_encode(['username' => 'corp-user']), 'secrets' => $secrets]);
        $id = $old(Crypt::encryptString(json_encode(['password' => 'corp-pass'])));
        $unreadable = $old('made with another key');

        IntegrationTables::create('khan_bank', function (Blueprint $table) {
            $table->string('environment')->default('production');
            $table->string('username');
            $table->text('password');
        });

        $this->assertSame(['corp-user', 'corp-pass'], [Integration::find($id)->setting('username'), Integration::find($id)->secret('password')]);
        $this->assertNull(DB::table('integrations')->where('id', $id)->value('secrets'));
        // One that can't be read is left where it was.
        $this->assertSame([$id], DB::table('int_khan_bank')->pluck('id')->all());
        $this->assertSame('made with another key', DB::table('integrations')->where('id', $unreadable)->value('secrets'));
    }
}
