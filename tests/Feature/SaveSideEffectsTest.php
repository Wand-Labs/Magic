<?php

namespace Tests\Feature;

use App\Jobs\KeepRecordPdfs;
use App\Jobs\SendRecordNotifications;
use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\ProcurementDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** A save is one transaction; telling people and making PDFs wait for it, and nobody waits for them. */
class SaveSideEffectsTest extends TestCase
{
    use RefreshDatabase;

    private int $form;

    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementDemoSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->otherAdmin = User::factory()->admin()->create();
        $this->form = Meta::where('code', 'proc_request_form')->value('id');
    }

    private function request(): array
    {
        return ['request_no' => 'PR-Q-1', 'title' => 'Chairs', 'item_id' => DB::table('proc_items')->value('id'), 'quantity' => 3,
            'department' => 'IT', 'status' => 'draft', 'needed_by' => '2026-11-01'];
    }

    public function test_people_are_told_by_the_queue_about_the_record_as_it_was_saved(): void
    {
        Queue::fake();
        $id = $this->postJson("/api/metas/{$this->form}/data", $this->request())->assertCreated()->json('id');
        $this->assertSame(0, UserNotification::count());
        $job = Queue::pushed(SendRecordNotifications::class)->sole();

        DB::table('proc_purchase_requests')->where('id', $id)->update(['title' => 'Tables']);
        unserialize(serialize($job))->handle();

        $sent = UserNotification::sole();
        $this->assertSame($this->otherAdmin->id, $sent->user_id);
        $this->assertSame('New request PR-Q-1: Chairs', $sent->title);
    }

    public function test_the_worker_tells_people_and_their_browsers(): void
    {
        Http::fake();
        config(['queue.default' => 'database', 'services.centrifugo' => ['url' => 'http://centrifugo:8000', 'api_key' => 'key', 'secret' => 'secret', 'ws_url' => null]]);
        $this->postJson("/api/metas/{$this->form}/data", $this->request())->assertCreated();
        $this->assertSame(0, UserNotification::count());
        Http::assertNothingSent();

        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame([$this->otherAdmin->id], UserNotification::pluck('user_id')->all());
        Http::assertSentCount(1);
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    public function test_a_document_fields_pdf_is_made_by_the_queue(): void
    {
        Queue::fake();
        $this->postJson("/api/metas/{$this->form}/data", $this->request())->assertCreated();
        Queue::assertNotPushed(KeepRecordPdfs::class);

        MetaParam::create(['main_meta_id' => $this->form, 'order_number' => 50, 'field_path' => 'paper', 'param_name' => 'paper', 'data_type' => 'document', 'ref_meta_id' => $this->form, 'is_show' => true]);
        $id = $this->postJson("/api/metas/{$this->form}/data", ['request_no' => 'PR-Q-2'] + $this->request())->assertCreated()->json('id');
        Queue::assertPushed(KeepRecordPdfs::class, fn (KeepRecordPdfs $job) => $job->recordId === $id && $job->formId === $this->form);
    }

    public function test_a_save_that_is_undone_tells_nobody(): void
    {
        Queue::fake();
        try {
            DB::transaction(function () {
                $this->postJson("/api/metas/{$this->form}/data", $this->request())->assertCreated();
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
        }

        $this->assertDatabaseMissing('proc_purchase_requests', ['request_no' => 'PR-Q-1']);
        Queue::assertNothingPushed();
    }

    public function test_an_edit_reads_and_locks_the_record_inside_its_transaction(): void
    {
        $id = $this->postJson("/api/metas/{$this->form}/data", $this->request())->assertCreated()->json('id');
        $outside = DB::transactionLevel();
        $levels = [];
        DB::listen(function ($query) use (&$levels) {
            if (str_contains($query->sql, '"proc_purchase_requests"')) {
                $levels[$query->sql] = DB::transactionLevel();
            }
        });

        $this->putJson("/api/metas/{$this->form}/data/{$id}", ['title' => 'Desks'])->assertOk();
        $this->assertNotEmpty(preg_grep('/for update$/', array_keys($levels)));
        foreach (preg_grep('/for update$|^update /', array_keys($levels)) as $sql) {
            $this->assertSame($outside + 1, $levels[$sql]);
        }
    }
}
