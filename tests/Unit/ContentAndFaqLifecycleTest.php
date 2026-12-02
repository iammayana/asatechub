<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\ContentPage;
use App\Models\Faq;
use App\Models\Role;
use App\Models\User;
use App\Services\ContentManagementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContentAndFaqLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    private function makeStaff(string $roleSlug): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleSlug],
            ['display_name' => ucfirst($roleSlug), 'description' => "{$roleSlug} role"]
        );

        return User::create([
            'name' => ucfirst($roleSlug).' Tester',
            'email' => $roleSlug.'.'.Str::lower(Str::random(6)).'@asatechub.test',
            'phone' => '08090000001',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_content_page_lifecycle_and_hybrid_legal_draft_guard(): void
    {
        $owner = $this->makeStaff(Role::OWNER);
        $sales = $this->makeStaff(Role::SALES);
        $service = app(ContentManagementService::class);

        $privacy = $service->createPage($sales, [
            'type' => ContentPage::TYPE_LEGAL_PAGE,
            'title' => 'Privacy Policy',
            'slug' => 'privacy',
            'body' => '[CLIENT TO SUPPLY]',
        ]);

        $this->assertSame(ContentPage::STATUS_DRAFT, $privacy->status);
        $this->assertNull($service->findPublishedLegalPage('privacy'));
        $this->assertNull($service->findPublishedBySlug('privacy'));

        $submitted = $service->submitPageForApproval($sales, $privacy);
        $this->assertSame(ContentPage::STATUS_AWAITING_APPROVAL, $submitted->status);
        $this->assertNull($service->findPublishedLegalPage('privacy'));

        $rejected = $service->rejectPage($owner, $submitted, 'Legal copy still contains [CLIENT TO SUPPLY].');
        $this->assertSame(ContentPage::STATUS_REJECTED, $rejected->status);
        $this->assertNull($service->findPublishedLegalPage('privacy'));

        $redrafted = $service->reDraftPage($sales, $rejected);
        $this->assertSame(ContentPage::STATUS_DRAFT, $redrafted->status);
        $this->assertNull($redrafted->rejection_reason);

        $service->updatePage($sales, $redrafted, ['body' => 'SAMPLE — NOT REAL Approved privacy policy text.']);
        $published = $service->approveAndPublishPage($owner, $redrafted->fresh());
        $this->assertSame(ContentPage::STATUS_PUBLISHED, $published->status);
        $this->assertSame($published->id, $service->findPublishedLegalPage('privacy')?->id);

        $unpublished = $service->unpublishPage($owner, $published);
        $this->assertSame(ContentPage::STATUS_UNPUBLISHED, $unpublished->status);
        $this->assertNull($service->findPublishedLegalPage('privacy'));
    }

    public function test_invalid_transitions_and_empty_rejection_reason_fail(): void
    {
        $owner = $this->makeStaff(Role::OWNER);
        $sales = $this->makeStaff(Role::SALES);
        $service = app(ContentManagementService::class);

        $faq = $service->createFaq($sales, [
            'question' => 'SAMPLE — NOT REAL How long does delivery take?',
            'answer' => 'SAMPLE — NOT REAL Delivery timing is set in launch setup.',
            'category' => Faq::CATEGORY_DELIVERY,
        ]);

        $this->expectException(DomainException::class);
        $service->rejectFaq($owner, $faq, 'Cannot reject a draft directly');
    }

    public function test_empty_rejection_reason_throws_validation_exception(): void
    {
        $owner = $this->makeStaff(Role::OWNER);
        $sales = $this->makeStaff(Role::SALES);
        $service = app(ContentManagementService::class);

        $project = $service->createProject($sales, [
            'title' => 'SAMPLE — NOT REAL Lab Setup',
            'description' => 'SAMPLE — NOT REAL Kaduna computer lab installation.',
        ]);
        $project = $service->submitProjectForApproval($sales, $project);

        $this->expectException(ValidationException::class);
        $service->rejectProject($owner, $project, 'no');
    }

    public function test_sales_cannot_edit_published_item_directly(): void
    {
        $owner = $this->makeStaff(Role::OWNER);
        $sales = $this->makeStaff(Role::SALES);
        $service = app(ContentManagementService::class);

        $faq = $service->createFaq($sales, [
            'question' => 'SAMPLE — NOT REAL Can I pay on delivery?',
            'answer' => 'SAMPLE — NOT REAL Bank transfer verification is required.',
            'category' => Faq::CATEGORY_PAYMENTS,
        ]);
        $faq = $service->approveAndPublishFaq($owner, $faq);

        $this->expectException(AuthorizationException::class);
        $service->updateFaq($sales, $faq, ['question' => 'Tampered by Sales']);
    }
}
