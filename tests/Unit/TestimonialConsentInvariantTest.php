<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Role;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\TestimonialService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TestimonialConsentInvariantTest extends TestCase
{
    use DatabaseTransactions;

    private function makeCustomer(): User
    {
        return User::create([
            'name' => 'Ibrahim Musa',
            'email' => 'customer.'.Str::lower(Str::random(6)).'@example.com',
            'phone' => '08030000002',
            'whatsapp_phone' => '08030000003',
            'password' => Hash::make('Password123!'),
            'role_id' => null,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function makeOwner(): User
    {
        $role = Role::firstOrCreate(
            ['name' => Role::OWNER],
            ['display_name' => 'Owner', 'description' => 'Owner role']
        );

        return User::create([
            'name' => 'Owner Reviewer',
            'email' => 'owner.'.Str::lower(Str::random(6)).'@asatechub.test',
            'phone' => '08090000009',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_submission_captures_consent_evidence_and_public_dto_hides_pii(): void
    {
        $customer = $this->makeCustomer();
        $owner = $this->makeOwner();
        $service = app(TestimonialService::class);

        $testimonial = $service->submit($customer, [
            'display_name' => 'Ibrahim M.',
            'organisation' => 'SAMPLE — NOT REAL Zaria College',
            'product_or_service' => 'Laptops & Setup',
            'testimonial_text' => 'SAMPLE — NOT REAL Solid build quality and dependable support.',
            'rating' => 5,
            'permission_granted' => true,
        ]);

        $this->assertTrue($testimonial->has_permission);
        $this->assertSame(Testimonial::CONSENT_VERSION_V1, $testimonial->consent_text_version);
        $this->assertSame(Testimonial::CONSENT_TEXT_V1, $testimonial->consent_text_snapshot);
        $this->assertNotNull($testimonial->permission_recorded_at);
        $this->assertSame(Testimonial::STATUS_AWAITING_APPROVAL, $testimonial->status);

        $service->approveAndPublish($owner, $testimonial);

        $dto = $service->getPublishedPublicTestimonials()->firstWhere('id', $testimonial->id);
        $this->assertNotNull($dto);
        $this->assertSame(['id', 'display_name', 'organisation', 'product_or_service', 'testimonial_text', 'rating', 'published_at'], array_keys($dto));
        $this->assertArrayNotHasKey('user_id', $dto);
        $this->assertArrayNotHasKey('email', $dto);
        $this->assertArrayNotHasKey('phone', $dto);
    }

    public function test_submission_fails_without_permission_granted(): void
    {
        $customer = $this->makeCustomer();
        $service = app(TestimonialService::class);
        $before = Testimonial::count();

        try {
            $service->submit($customer, [
                'display_name' => 'Ibrahim M.',
                'product_or_service' => 'Printer Servicing',
                'testimonial_text' => 'SAMPLE — NOT REAL Good service.',
                'rating' => null,
                'permission_granted' => false,
            ]);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertSame($before, Testimonial::count());
        }
    }

    public function test_rating_out_of_bounds_is_rejected(): void
    {
        $customer = $this->makeCustomer();
        $service = app(TestimonialService::class);

        foreach ([0, 6, 'abc'] as $invalidRating) {
            try {
                $service->submit($customer, [
                    'display_name' => 'Ibrahim M.',
                    'product_or_service' => 'Desktop Support',
                    'testimonial_text' => 'SAMPLE — NOT REAL Quick turnaround.',
                    'rating' => $invalidRating,
                    'permission_granted' => true,
                ]);
                $this->fail('Expected ValidationException for invalid rating.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('rating', $e->errors());
            }
        }
    }

    public function test_tampered_testimonial_without_consent_evidence_cannot_be_published(): void
    {
        $customer = $this->makeCustomer();
        $owner = $this->makeOwner();
        $service = app(TestimonialService::class);

        $tampered = Testimonial::factory()->create([
            'user_id' => $customer->id,
            'has_permission' => false,
            'consent_text_version' => null,
            'consent_text_snapshot' => null,
            'permission_recorded_at' => null,
            'status' => Testimonial::STATUS_AWAITING_APPROVAL,
        ]);

        try {
            $service->approveAndPublish($owner, $tampered);
            $this->fail('Expected ValidationException when publishing without consent evidence.');
        } catch (ValidationException) {
            $this->assertSame(Testimonial::STATUS_AWAITING_APPROVAL, $tampered->fresh()->status);
        }
    }
}
