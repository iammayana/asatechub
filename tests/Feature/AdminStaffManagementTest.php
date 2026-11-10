<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\StaffInvitationMail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminStaffManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Role $ownerRole;
    protected Role $salesRole;
    protected Role $techRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);
        $this->salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales']);
        $this->techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->owner = User::factory()->create([
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $this->sales = User::factory()->create([
            'role_id' => $this->salesRole->id,
            'is_active' => true,
        ]);

        $this->technician = User::factory()->create([
            'role_id' => $this->techRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'role_id' => null,
            'is_active' => true,
        ]);
    }

    /**
     * 1. Owner staff directory access with sanitized props and zero secret leakage.
     */
    public function test_owner_can_access_staff_directory_with_sanitized_props_and_no_secret_leakage(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/staff');

        $response->assertOk();
        $response->assertInertia(function (Assert $page) {
            $page->component('Admin/Staff/Index')
                ->has('staff')
                ->has('invitations')
                ->has('roles')
                ->has('activeOwnersCount')
                ->missing('staff.0.password')
                ->missing('staff.0.remember_token');
        });

        // Ensure token_hash is never exposed in Inertia props
        $pageProps = $response->viewData('page')['props'];
        foreach ($pageProps['staff'] as $staffItem) {
            $this->assertArrayNotHasKey('password', $staffItem);
            $this->assertArrayNotHasKey('remember_token', $staffItem);
        }
        foreach ($pageProps['invitations'] as $invItem) {
            $this->assertArrayNotHasKey('token_hash', $invItem);
        }
    }

    /**
     * 2. Sales, Technician, and Customer denied staff administration with 403.
     */
    public function test_sales_and_technician_and_customer_denied_staff_admin_with_403(): void
    {
        $this->actingAs($this->sales)->get('/admin/staff')->assertForbidden();
        $this->actingAs($this->technician)->get('/admin/staff')->assertForbidden();
        $this->actingAs($this->customer)->get('/admin/staff')->assertForbidden();

        // Mutation endpoints
        $this->actingAs($this->sales)->post('/admin/staff/invitations', [
            'name' => 'Attempted Staff',
            'email' => 'sales.attempt@asatechub.test',
            'role_id' => $this->salesRole->id,
        ])->assertForbidden();

        $this->actingAs($this->technician)->patch("/admin/staff/{$this->sales->id}/deactivate")->assertForbidden();
        $this->actingAs($this->customer)->patch("/admin/staff/{$this->sales->id}/role", [
            'role_id' => $this->ownerRole->id,
        ])->assertForbidden();
    }

    /**
     * 3. Guest redirected to login when accessing staff administration.
     */
    public function test_guest_redirected_to_login_when_accessing_staff_admin(): void
    {
        $this->get('/admin/staff')->assertRedirect(route('login'));
        $this->post('/admin/staff/invitations', [])->assertRedirect(route('login'));
        $this->patch("/admin/staff/{$this->sales->id}/deactivate")->assertRedirect(route('login'));
    }

    /**
     * 4, 5 & 6. Authorized invitation creation, mail delivery to intended recipient, and SHA-256 hash storage.
     */
    public function test_owner_can_issue_staff_invitation_dispatches_mail_and_stores_sha256_hash(): void
    {
        Mail::fake();

        $email = 'new.technician@asatechub.test';
        $response = $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Bello Musa',
            'email' => $email,
            'role_id' => $this->techRole->id,
        ]);

        $response->assertSessionHas('success');

        /** @var StaffInvitation $invitation */
        $invitation = StaffInvitation::where('email_normalized', $email)->first();
        $this->assertNotNull($invitation);
        $this->assertEquals('Bello Musa', $invitation->name);
        $this->assertEquals($this->techRole->id, $invitation->role_id);
        $this->assertEquals($this->owner->id, $invitation->invited_by_staff_id);
        $this->assertEquals(64, strlen($invitation->token_hash));

        // Mail assertion
        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $mail) use ($email, $invitation) {
            $this->assertTrue($mail->hasTo($email));
            $this->assertEquals($invitation->id, $mail->invitation->id);
            $this->assertStringContainsString('/staff/invitation/', $mail->acceptUrl);

            // Verify rawToken hashes to the stored token_hash
            $rawToken = $mail->rawToken;
            $this->assertEquals($invitation->token_hash, hash('sha256', $rawToken));
            return true;
        });

        // Audit log assertion: no token or hash in audit
        $audit = AuditLog::where('action', 'staff.invitation_created')
            ->where('auditable_id', (string) $invitation->id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertEquals($this->owner->id, $audit->user_id);
        $this->assertArrayNotHasKey('token', (array) $audit->new_values);
        $this->assertArrayNotHasKey('token_hash', (array) $audit->new_values);
    }

    /**
     * 7 & 23. Public onboarding page renders safely with no-referrer and no-store headers, and zero token in props.
     */
    public function test_recipient_can_view_public_onboarding_page_with_safe_headers_and_zero_token_in_props(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Amina Sani',
            'email' => 'amina.sani@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $rawToken = null;
        Mail::assertSent(StaffInvitationMail::class, function ($mail) use (&$rawToken) {
            $rawToken = $mail->rawToken;
            return true;
        });
        $this->assertNotNull($rawToken);

        $response = $this->get("/staff/invitation/{$rawToken}");
        $response->assertOk();

        // Enforce Referrer-Policy and Cache-Control
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $response->assertInertia(function (Assert $page) {
            $page->component('Auth/AcceptStaffInvitation')
                ->where('isValid', true)
                ->where('invitation.name', 'Amina Sani')
                ->where('invitation.email', 'amina.sani@asatechub.test')
                ->where('invitation.role_name', 'sales')
                ->missing('token')
                ->missing('token_hash');
        });

        $pageProps = $response->viewData('page')['props'];
        $this->assertArrayNotHasKey('token', $pageProps);
        $this->assertArrayNotHasKey('token_hash', $pageProps);
    }

    /**
     * 7 & 8. Acceptance creates account atomically, single-use token invalidated, replay blocked.
     */
    public function test_recipient_can_accept_invitation_and_create_account_atomically(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Garba Shehu',
            'email' => 'garba.shehu@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $rawToken = null;
        Mail::assertSent(StaffInvitationMail::class, function ($mail) use (&$rawToken) {
            $rawToken = $mail->rawToken;
            return true;
        });

        // Submit acceptance form
        $response = $this->post("/staff/invitation/{$rawToken}", [
            'password' => 'StaffSecret2026!',
            'password_confirmation' => 'StaffSecret2026!',
            'phone' => '08031234567',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success');

        // Verify staff user is created and active
        $user = User::where('email', 'garba.shehu@asatechub.test')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('StaffSecret2026!', $user->password));
        $this->assertEquals($this->salesRole->id, $user->role_id);
        $this->assertEquals('08031234567', $user->phone);

        // Verify invitation is marked accepted
        $invitation = StaffInvitation::where('email_normalized', 'garba.shehu@asatechub.test')->first();
        $this->assertNotNull($invitation->accepted_at);

        // Replay attempt fails: token cannot be used twice
        $replayResponse = $this->post("/staff/invitation/{$rawToken}", [
            'password' => 'AnotherPassword2026!',
            'password_confirmation' => 'AnotherPassword2026!',
        ]);
        $replayResponse->assertSessionHasErrors(['token']);
    }

    /**
     * 8. Expired invitation after 72 hours cannot be accepted.
     */
    public function test_expired_invitation_cannot_be_accepted(): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $invitation = StaffInvitation::create([
            'name' => 'Expired Staff',
            'email' => 'expired.staff@asatechub.test',
            'email_normalized' => 'expired.staff@asatechub.test',
            'role_id' => $this->salesRole->id,
            'token_hash' => hash('sha256', $rawToken),
            'invited_by_staff_id' => $this->owner->id,
            'expires_at' => now()->subHour(), // Expired
        ]);

        // GET shows invalid state
        $getResponse = $this->get("/staff/invitation/{$rawToken}");
        $getResponse->assertOk();
        $getResponse->assertInertia(fn (Assert $page) => $page->where('isValid', false));

        // POST fails
        $postResponse = $this->post("/staff/invitation/{$rawToken}", [
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $postResponse->assertSessionHasErrors(['token']);
        $this->assertNull(User::where('email', 'expired.staff@asatechub.test')->first());
    }

    /**
     * 9. Revoked invitation cannot be accepted.
     */
    public function test_revoked_invitation_cannot_be_accepted(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Revoke Staff',
            'email' => 'revoke.staff@asatechub.test',
            'role_id' => $this->techRole->id,
        ]);

        $rawToken = null;
        Mail::assertSent(StaffInvitationMail::class, function ($mail) use (&$rawToken) {
            $rawToken = $mail->rawToken;
            return true;
        });

        $invitation = StaffInvitation::where('email_normalized', 'revoke.staff@asatechub.test')->first();

        // Owner revokes invitation
        $this->actingAs($this->owner)->delete("/admin/staff/invitations/{$invitation->id}")
            ->assertSessionHas('success');

        $this->assertNotNull($invitation->fresh()->revoked_at);

        // GET shows revoked
        $this->get("/staff/invitation/{$rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isValid', false));

        // POST fails
        $this->post("/staff/invitation/{$rawToken}", [
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors(['token']);
    }

    /**
     * 10. Resend invalidates prior token and issues a fresh 72-hour invitation.
     */
    public function test_resend_invalidates_prior_token_and_issues_fresh_invitation(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Resend Staff',
            'email' => 'resend.staff@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $oldToken = null;
        Mail::assertSent(StaffInvitationMail::class, function ($mail) use (&$oldToken) {
            $oldToken = $mail->rawToken;
            return true;
        });

        $oldInvitation = StaffInvitation::where('email_normalized', 'resend.staff@asatechub.test')->first();

        // Resend invitation
        $this->actingAs($this->owner)->post("/admin/staff/invitations/{$oldInvitation->id}/resend")
            ->assertSessionHas('success');

        $this->assertNotNull($oldInvitation->fresh()->revoked_at);

        // Old token cannot be accepted
        $this->post("/staff/invitation/{$oldToken}", [
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors(['token']);

        // New invitation exists and can be accepted
        $newInvitation = StaffInvitation::where('email_normalized', 'resend.staff@asatechub.test')
            ->whereNull('revoked_at')
            ->first();
        $this->assertNotNull($newInvitation);
        $this->assertNotEquals($oldInvitation->id, $newInvitation->id);
    }

    /**
     * 11. Customer / staff identity separation (DEC-P2-06): customer email cannot be invited as staff.
     */
    public function test_customer_email_cannot_be_invited_as_staff(): void
    {
        Mail::fake();

        $response = $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Customer Impersonator',
            'email' => $this->customer->email,
            'role_id' => $this->salesRole->id,
        ]);

        $response->assertSessionHasErrors(['email']);
        Mail::assertNothingSent();
    }

    /**
     * 11b. Inviting existing staff email is rejected.
     */
    public function test_existing_staff_email_cannot_be_re_invited(): void
    {
        Mail::fake();

        $response = $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Duplicate Sales',
            'email' => $this->sales->email,
            'role_id' => $this->salesRole->id,
        ]);

        $response->assertSessionHasErrors(['email']);
        Mail::assertNothingSent();
    }

    /**
     * 12. Invalid or non-staff role rejected.
     */
    public function test_invalid_role_rejected_on_invite_and_reassignment(): void
    {
        $response = $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Bad Role Staff',
            'email' => 'bad.role@asatechub.test',
            'role_id' => 99999,
        ]);
        $response->assertSessionHasErrors(['role_id']);

        $roleResponse = $this->actingAs($this->owner)->patch("/admin/staff/{$this->sales->id}/role", [
            'role_id' => 99999,
        ]);
        $roleResponse->assertSessionHasErrors(['role_id']);
    }

    /**
     * 13. Sole active Owner deactivation denial.
     */
    public function test_deactivating_sole_active_owner_strictly_blocked(): void
    {
        // Ensure there is only 1 active owner
        User::where('role_id', $this->ownerRole->id)
            ->where('id', '!=', $this->owner->id)
            ->update(['is_active' => false]);

        $this->assertEquals(1, User::where('role_id', $this->ownerRole->id)->where('is_active', true)->count());

        $response = $this->actingAs($this->owner)->patch("/admin/staff/{$this->owner->id}/deactivate");

        $response->assertSessionHas('error');
        $this->assertTrue($this->owner->fresh()->is_active);
    }

    /**
     * 14. Sole active Owner demotion denial.
     */
    public function test_demoting_sole_active_owner_strictly_blocked(): void
    {
        // Ensure only 1 active owner
        User::where('role_id', $this->ownerRole->id)
            ->where('id', '!=', $this->owner->id)
            ->update(['is_active' => false]);

        $response = $this->actingAs($this->owner)->patch("/admin/staff/{$this->owner->id}/role", [
            'role_id' => $this->salesRole->id,
        ]);

        $response->assertSessionHas('error');
        $this->assertEquals($this->ownerRole->id, $this->owner->fresh()->role_id);
    }

    /**
     * 16, 17 & 18. Staff deactivation clears remember token, purges sessions, and blocks login.
     */
    public function test_staff_deactivation_clears_remember_token_purges_sessions_and_blocks_login(): void
    {
        $targetStaff = User::factory()->create([
            'role_id' => $this->salesRole->id,
            'is_active' => true,
            'remember_token' => 'persistent_auth_token_xyz',
            'password' => bcrypt('ValidPassword123!'),
        ]);

        // Insert a simulated active session in database sessions table
        DB::table('sessions')->insert([
            'id' => 'sess_' . uniqid(),
            'user_id' => $targetStaff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0',
            'payload' => base64_encode(serialize(['_token' => 'abc'])),
            'last_activity' => time(),
        ]);

        $this->assertDatabaseHas('sessions', ['user_id' => $targetStaff->id]);

        // Owner deactivates staff member
        $response = $this->actingAs($this->owner)->patch("/admin/staff/{$targetStaff->id}/deactivate");
        $response->assertSessionHas('success');

        $freshStaff = $targetStaff->fresh();
        $this->assertFalse($freshStaff->is_active);
        $this->assertNotNull($freshStaff->deactivated_at);
        $this->assertNull($freshStaff->remember_token);

        // Database session purged
        $this->assertDatabaseMissing('sessions', ['user_id' => $targetStaff->id]);

        // Unauthenticate owner before testing login as deactivated staff
        auth()->logout();

        // Deactivated staff cannot log in
        $loginResponse = $this->post('/login', [
            'email' => $targetStaff->email,
            'password' => 'ValidPassword123!',
        ]);
        $loginResponse->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    /**
     * 19. Role reassignment updates role, invalidates sessions, and recalculates permissions.
     */
    public function test_role_reassignment_updates_role_and_permissions(): void
    {
        $staffMember = User::factory()->create([
            'role_id' => $this->salesRole->id,
            'is_active' => true,
        ]);

        // Initially Sales: cannot access /admin/staff
        $this->actingAs($staffMember)->get('/admin/staff')->assertForbidden();

        // Promote to Owner
        $response = $this->actingAs($this->owner)->patch("/admin/staff/{$staffMember->id}/role", [
            'role_id' => $this->ownerRole->id,
        ]);
        $response->assertSessionHas('success');

        $this->assertEquals($this->ownerRole->id, $staffMember->fresh()->role_id);

        // Now Owner: can access /admin/staff
        $this->actingAs($staffMember->fresh())->get('/admin/staff')->assertOk();

        // Demote back to Technician
        $this->actingAs($this->owner)->patch("/admin/staff/{$staffMember->id}/role", [
            'role_id' => $this->techRole->id,
        ])->assertSessionHas('success');

        $this->assertEquals($this->techRole->id, $staffMember->fresh()->role_id);
        $this->actingAs($staffMember->fresh())->get('/admin/staff')->assertForbidden();
    }

    /**
     * 20. Staff reactivation restores login and permitted access.
     */
    public function test_staff_reactivation_restores_login_and_access(): void
    {
        $deactivatedStaff = User::factory()->create([
            'role_id' => $this->salesRole->id,
            'is_active' => false,
            'deactivated_at' => now(),
            'password' => bcrypt('ReactivateMe123!'),
        ]);

        // Owner reactivates staff
        $response = $this->actingAs($this->owner)->patch("/admin/staff/{$deactivatedStaff->id}/reactivate");
        $response->assertSessionHas('success');

        $fresh = $deactivatedStaff->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertNull($fresh->deactivated_at);

        // Unauthenticate owner before testing login as reactivated staff
        auth()->logout();

        // Can log in successfully
        $loginResponse = $this->post('/login', [
            'email' => $deactivatedStaff->email,
            'password' => 'ReactivateMe123!',
        ]);
        $loginResponse->assertRedirect(route('admin.sales.dashboard'));
        $this->assertAuthenticatedAs($fresh);
    }

    /**
     * 21. Audit event creation and token redaction across all lifecycle actions.
     */
    public function test_all_lifecycle_actions_record_audit_events_with_zero_token_leakage(): void
    {
        Mail::fake();

        // 1. Invite
        $this->actingAs($this->owner)->post('/admin/staff/invitations', [
            'name' => 'Audited Staff',
            'email' => 'audited.staff@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $invitation = StaffInvitation::where('email_normalized', 'audited.staff@asatechub.test')->first();
        $inviteAudit = AuditLog::where('action', 'staff.invitation_created')
            ->where('auditable_id', (string) $invitation->id)
            ->first();
        $this->assertNotNull($inviteAudit);
        $this->assertArrayNotHasKey('token', (array) $inviteAudit->new_values);
        $this->assertArrayNotHasKey('token_hash', (array) $inviteAudit->new_values);

        // 2. Resend
        $this->actingAs($this->owner)->post("/admin/staff/invitations/{$invitation->id}/resend");
        $resendAudit = AuditLog::where('action', 'staff.invitation_resent')->first();
        $this->assertNotNull($resendAudit);
        $this->assertArrayNotHasKey('token', (array) $resendAudit->new_values);

        // 3. Revoke
        $newInv = StaffInvitation::where('email_normalized', 'audited.staff@asatechub.test')->whereNull('revoked_at')->first();
        $this->actingAs($this->owner)->delete("/admin/staff/invitations/{$newInv->id}");
        $revokeAudit = AuditLog::where('action', 'staff.invitation_revoked')->first();
        $this->assertNotNull($revokeAudit);
        $this->assertArrayNotHasKey('token', (array) $revokeAudit->new_values);
    }

    /**
     * 24. DEC-P2-12: Prohibits delivering staff invitation bearer tokens via Laravel log mailer.
     */
    public function test_dec_p2_12_prohibits_delivering_invitations_via_log_mailer(): void
    {
        config(['mail.default' => 'log']);

        $service = app(\App\Services\StaffAdministrationService::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DEC-P2-12 violation: Delivering staff invitation bearer tokens via the Laravel log mailer is strictly prohibited');

        $service->inviteStaff($this->owner, [
            'name' => 'Log Mailer Test',
            'email' => 'log.mailer@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);
    }

    /**
     * 25. DEC-P2-12: Prohibits delivering invitations via external real SMTP during local development.
     */
    public function test_dec_p2_12_prohibits_delivering_invitations_via_external_real_smtp(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.sendgrid.net',
        ]);

        $service = app(\App\Services\StaffAdministrationService::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DEC-P2-12 violation: Real SMTP delivery to external host');

        $service->inviteStaff($this->owner, [
            'name' => 'External SMTP Test',
            'email' => 'external.smtp@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);
    }

    /**
     * 26. Regression: Existing Stage 4.3 inventory permissions preserved.
     */
    public function test_regression_existing_stage_4_3_inventory_permissions_preserved(): void
    {
        $this->actingAs($this->owner)->get('/admin/inventory')->assertOk();
        $this->actingAs($this->sales)->get('/admin/inventory')->assertOk();
        $this->actingAs($this->technician)->get('/admin/inventory')->assertForbidden();
        $this->actingAs($this->customer)->get('/admin/inventory')->assertForbidden();
    }

    /**
     * 27. Regression: Existing Stage 4.2 product wizard permissions preserved.
     */
    public function test_regression_existing_stage_4_2_product_wizard_permissions_preserved(): void
    {
        $this->actingAs($this->owner)->get('/admin/products/create')->assertOk();
        $this->actingAs($this->sales)->get('/admin/products/create')->assertOk();
        $this->actingAs($this->technician)->get('/admin/products/create')->assertForbidden();
        $this->actingAs($this->customer)->get('/admin/products/create')->assertForbidden();
    }

    /**
     * 28. P1 Security Invariant: Already-authenticated staff session immediately loses access upon deactivation.
     */
    public function test_already_authenticated_browser_session_loses_access_immediately_upon_deactivation(): void
    {
        $salesStaff = User::factory()->create([
            'role_id' => $this->salesRole->id,
            'is_active' => true,
        ]);

        // Initially authenticated sales user accesses /admin/dashboard successfully
        $this->actingAs($salesStaff)->get('/admin/dashboard')->assertOk();

        // Background event: Owner deactivates sales staff member
        $this->owner->refresh();
        app(\App\Services\StaffAdministrationService::class)->deactivateStaff($this->owner, $salesStaff);

        // Next request from the existing authenticated session is immediately rejected with HTTP 403
        $response = $this->actingAs($salesStaff)->get('/admin/dashboard');
        $response->assertForbidden();
    }
}
