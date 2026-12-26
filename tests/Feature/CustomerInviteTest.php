<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\CustomerUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admins_cannot_manage_invites(): void
    {
        Sanctum::actingAs(User::factory()->outside()->create());

        $this->getJson('/api/customer/invites')->assertForbidden();
        $this->postJson('/api/customer/invites', ['role_ids' => []])->assertForbidden();
    }

    public function test_an_admin_lists_and_revokes_codes(): void
    {
        Sanctum::actingAs($this->admin());
        $invite = $this->invite(['code' => 'ABCD2345']);

        $this->getJson('/api/customer/invites')->assertOk()->assertJsonPath('0.code', 'ABCD2345');
        $this->postJson("/api/customer/invites/{$invite->id}/revoke")->assertOk();

        $this->assertNotNull($invite->fresh()->revoked_at);
    }

    public function test_invites_of_another_customer_are_hidden(): void
    {
        Sanctum::actingAs($this->admin());
        $other = Customer::create(['code' => 'other', 'name' => 'Other', 'schema_name' => 'cust_other']);
        $theirs = $this->invite(['code' => 'THRS2345', 'customer_id' => $other->id]);

        $this->getJson('/api/customer/invites')->assertOk()->assertJsonCount(0);
        $this->postJson("/api/customer/invites/{$theirs->id}/revoke")->assertNotFound();
    }

    private function admin(): User
    {
        $admin = User::factory()->admin()->create();
        CustomerUser::firstOrCreate(['customer_id' => $this->testCustomer->id, 'user_id' => $admin->id]);

        return $admin;
    }

    /** @param array<string, mixed> $values */
    private function invite(array $values): CustomerInvite
    {
        return CustomerInvite::create($values + ['customer_id' => $this->testCustomer->id, 'role_ids' => [], 'uses' => 0]);
    }

    private function joinAs(User $user, string $code): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken)->postJson('/api/customers/join', ['code' => $code]);
    }
}
