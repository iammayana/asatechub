<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();
    }

    /**
     * POSITIVE TESTS: Authorized roles access their permitted endpoints.
     */
    public function test_owner_can_access_owner_only_bank_settings(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/bank-settings');
        $response->assertStatus(200);
        $response->assertJsonFragment(['status' => 'authorized', 'role' => 'owner']);
    }

    public function test_owner_can_access_payment_verification(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/payment-verification');
        $response->assertStatus(200);
        $response->assertJsonFragment(['status' => 'authorized']);
    }

    public function test_sales_can_access_payment_verification(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/payment-verification');
        $response->assertStatus(200);
        $response->assertJsonFragment(['status' => 'authorized']);
    }

    public function test_technician_can_access_assigned_jobs(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/technician/jobs');
        $response->assertStatus(200);
        $response->assertJsonFragment(['status' => 'authorized', 'role' => 'technician']);
    }

    public function test_customer_can_access_customer_orders(): void
    {
        $response = $this->actingAs($this->customer)->get('/customer/orders');
        $response->assertStatus(200);
        $response->assertJsonFragment(['status' => 'authorized']);
    }

    /**
     * NEGATIVE TESTS: Unauthorized access receives server-enforced 401 or 403.
     */
    public function test_guest_is_redirected_to_login_when_accessing_admin_routes(): void
    {
        $response = $this->get('/admin/bank-settings');
        $response->assertRedirect('/login');
    }

    public function test_guest_receives_401_on_json_request(): void
    {
        $response = $this->getJson('/admin/bank-settings');
        $response->assertStatus(401);
    }

    public function test_sales_cannot_access_owner_bank_settings(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/bank-settings');
        $response->assertStatus(403);
    }

    public function test_technician_cannot_access_owner_bank_settings(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/bank-settings');
        $response->assertStatus(403);
    }

    public function test_technician_cannot_access_payment_verification(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/payment-verification');
        $response->assertStatus(403);
    }

    public function test_sales_cannot_access_technician_jobs(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/technician/jobs');
        $response->assertStatus(403);
    }

    public function test_customer_cannot_access_any_admin_endpoint(): void
    {
        $this->actingAs($this->customer)->get('/admin/bank-settings')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/payment-verification')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/technician/jobs')->assertStatus(403);
    }

    /**
     * DEACTIVATION INVARIANTS:
     * - Deactivation blocks login.
     * - Never deactivate the last active Owner.
     */
    public function test_deactivated_user_cannot_login(): void
    {
        $testSales = User::factory()->create([
            'role_id' => Role::where('name', Role::SALES)->first()->id,
            'is_active' => false,
            'password' => bcrypt('TestSecret123!'),
        ]);

        $response = $this->post('/login', [
            'email' => $testSales->email,
            'password' => 'TestSecret123!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cannot_deactivate_the_last_active_owner(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot deactivate the last active Owner');

        $this->owner->deactivate();
    }
}
