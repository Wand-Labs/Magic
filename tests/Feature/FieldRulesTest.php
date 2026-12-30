<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\User;
use Database\Seeders\ProcurementDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A field's criteria (json_config.rules): what a save must hold when other fields hide it or ask for it. */
class FieldRulesTest extends TestCase
{
    use RefreshDatabase;

    private int $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementDemoSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->form = Meta::where('code', 'proc_order_form')->value('id');
    }

    private function rules(string $form, string $field, array $rules, array $more = []): void
    {
        $param = MetaParam::where('main_meta_id', Meta::where('code', $form)->value('id'))->where('field_path', $field)->firstOrFail();
        $this->patchJson("/api/params/{$param->id}", ['json_config' => ['rules' => $rules] + ($param->json_config ?? []), ...$more])->assertOk();
    }

    private function order(array $extra = []): array
    {
        return $extra + ['supplier_id' => DB::table('proc_suppliers')->value('id'), 'order_date' => '2026-11-15'];
    }

    private function when(string $field, string $op, string $value = ''): array
    {
        return [['field' => $field, 'op' => $op, 'value' => $value]];
    }

    public function test_a_required_field_is_asked_for_only_while_it_shows(): void
    {
        $this->rules('proc_order_form', 'notes', [['type' => 'show', 'when' => $this->when('order_date', '>=', '2027-01-01')]], ['is_required' => true]);

        $id = $this->postJson("/api/metas/{$this->form}/data", $this->order())->assertCreated()->json('id');
        $this->postJson("/api/metas/{$this->form}/data", $this->order(['order_date' => '2027-02-01']))->assertJsonValidationErrors('notes');
        // A change that leaves the other field out goes by what the record holds.
        $this->putJson("/api/metas/{$this->form}/data/{$id}", ['notes' => null])->assertOk();
        DB::table('proc_purchase_orders')->where('id', $id)->update(['order_date' => '2027-02-01']);
        $this->putJson("/api/metas/{$this->form}/data/{$id}", ['notes' => null])->assertJsonValidationErrors('notes');
    }

    public function test_a_line_field_is_asked_for_by_its_own_line_and_the_record(): void
    {
        $this->rules('proc_order_line_form', 'unit_price', [['type' => 'require', 'when' => [...$this->when('quantity', '>', '5'), ...$this->when('notes', '=', "Bat's")]]], ['is_required' => false]);
        $item = DB::table('proc_items')->value('id');
        $lines = [['item_id' => $item, 'quantity' => 1, 'unit_price' => null], ['item_id' => $item, 'quantity' => 9, 'unit_price' => null]];

        $this->postJson("/api/metas/{$this->form}/data", $this->order(['notes' => "Bat's", 'lines' => $lines]))
            ->assertJsonValidationErrors('lines.1.unit_price')->assertJsonMissingValidationErrors('lines.0.unit_price');
    }

    public function test_a_hidden_detail_is_not_saved(): void
    {
        $this->rules('proc_order_form', 'lines', [['type' => 'hide', 'when' => $this->when('notes', 'empty')]]);
        $lines = [['item_id' => DB::table('proc_items')->value('id'), 'quantity' => 1, 'unit_price' => 10]];

        $this->postJson("/api/metas/{$this->form}/data", $this->order(['lines' => $lines]))->assertCreated()->assertJsonCount(0, 'lines');
        $this->postJson("/api/metas/{$this->form}/data", $this->order(['notes' => 'x', 'lines' => $lines]))->assertCreated()->assertJsonCount(1, 'lines');
    }

    public function test_lines_decide_about_the_record(): void
    {
        $this->rules('proc_order_form', 'notes', [['type' => 'require', 'when' => [...$this->when('lines.quantity', '>', '5'), ...$this->when('lines.unit_price', '=', '10')]]]);
        $item = DB::table('proc_items')->value('id');
        $line = fn (int $quantity, int $price) => ['item_id' => $item, 'quantity' => $quantity, 'unit_price' => $price];
        $save = fn (array $lines) => $this->postJson("/api/metas/{$this->form}/data", $this->order(['notes' => null, 'lines' => $lines]));

        // One line must meet both.
        $save([$line(9, 1), $line(1, 10)])->assertCreated();
        $save([$line(1, 1), $line(9, 10)])->assertJsonValidationErrors('notes');

        $this->rules('proc_order_form', 'notes', [['type' => 'require', 'when' => $this->when('lines', 'not_empty')]]);
        $save([])->assertCreated();
        $save([$line(1, 1)])->assertJsonValidationErrors('notes');
    }

    public function test_rules_are_checked_when_the_field_is_saved(): void
    {
        $param = MetaParam::where('main_meta_id', $this->form)->where('field_path', 'notes')->first();

        foreach ([[['type' => 'explode']], [['type' => 'hide', 'when' => [['field' => 'a b', 'op' => '=']]]], [['type' => 'filter', 'value' => 'x']], 'text'] as $rules) {
            $this->patchJson("/api/params/{$param->id}", ['json_config' => ['rules' => $rules]])->assertJsonValidationErrors('json_config');
        }
    }
}
