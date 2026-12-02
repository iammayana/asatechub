<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\Admin\RejectContentRequest;
use App\Http\Requests\Admin\SaveBannerRequest;
use App\Http\Requests\Admin\SaveFaqRequest;
use App\Http\Requests\Admin\StoreContentPageRequest;
use App\Http\Requests\Admin\StoreProjectRequest;
use App\Http\Requests\Admin\UpdateContentPageRequest;
use App\Http\Requests\Admin\UpdateProjectRequest;
use App\Http\Requests\Admin\UploadContentImageRequest;
use App\Http\Requests\Customer\StoreTestimonialRequest;
use App\Models\ContentPage;
use App\Models\Faq;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\BannerManagementService;
use App\Services\ContentManagementService;
use App\Services\TestimonialService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContentServiceRoleAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(?string $roleSlug, bool $active = true): User
    {
        $roleId = null;
        if ($roleSlug !== null) {
            $role = Role::firstOrCreate(
                ['name' => $roleSlug],
                ['display_name' => ucfirst($roleSlug), 'description' => "{$roleSlug} role"]
            );
            $roleId = $role->id;
        }

        return User::create([
            'name' => ($roleSlug ?? 'customer').' Actor',
            'email' => ($roleSlug ?? 'customer').'.'.Str::lower(Str::random(6)).'@asatechub.test',
            'phone' => '08090000010',
            'password' => Hash::make('Password123!'),
            'role_id' => $roleId,
            'is_active' => $active,
            'email_verified_at' => now(),
        ]);
    }

    public function test_sales_cannot_publish_reject_unpublish_or_activate_banners(): void
    {
        $owner = $this->makeUser(Role::OWNER);
        $sales = $this->makeUser(Role::SALES);
        $contentSvc = app(ContentManagementService::class);
        $bannerSvc = app(BannerManagementService::class);
        $testiSvc = app(TestimonialService::class);
        $customer = $this->makeUser(null);

        $page = $contentSvc->submitPageForApproval($sales, $contentSvc->createPage($sales, [
            'type' => ContentPage::TYPE_ABOUT_SECTION,
            'title' => 'SAMPLE — NOT REAL About ASATECHUB',
            'body' => 'SAMPLE — NOT REAL Overview',
        ]));
        $project = $contentSvc->submitProjectForApproval($sales, $contentSvc->createProject($sales, [
            'title' => 'SAMPLE — NOT REAL Projector Hall',
            'description' => 'SAMPLE — NOT REAL Lecture installation',
        ]));
        $faq = $contentSvc->submitFaqForApproval($sales, $contentSvc->createFaq($sales, [
            'question' => 'SAMPLE — NOT REAL Warranty?',
            'answer' => 'SAMPLE — NOT REAL Vendor terms.',
            'category' => Faq::CATEGORY_ORDERS,
        ]));
        $testimonial = $testiSvc->submit($customer, [
            'display_name' => 'Musa A.',
            'product_or_service' => 'Laptops',
            'testimonial_text' => 'SAMPLE — NOT REAL Great value.',
            'permission_granted' => true,
        ]);
        $banner = $bannerSvc->createBanner($sales, ['headline' => 'SAMPLE — NOT REAL Promo']);

        foreach ([
            fn () => $contentSvc->approveAndPublishPage($sales, $page),
            fn () => $contentSvc->rejectPage($sales, $page, 'Blocked Sales rejection'),
            fn () => $contentSvc->approveAndPublishProject($sales, $project),
            fn () => $contentSvc->rejectProject($sales, $project, 'Blocked Sales rejection'),
            fn () => $contentSvc->approveAndPublishFaq($sales, $faq),
            fn () => $contentSvc->rejectFaq($sales, $faq, 'Blocked Sales rejection'),
            fn () => $testiSvc->approveAndPublish($sales, $testimonial),
            fn () => $testiSvc->reject($sales, $testimonial, 'Blocked Sales rejection'),
            fn () => $bannerSvc->activate($sales, $banner),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected AuthorizationException for Sales.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        // Verify Owner succeeds and Sales cannot unpublish afterward
        $published = $contentSvc->approveAndPublishPage($owner, $page);
        $this->expectException(AuthorizationException::class);
        $contentSvc->unpublishPage($sales, $published);
    }

    public function test_technician_customer_and_inactive_staff_are_denied_content_and_banner_operations(): void
    {
        $technician = $this->makeUser(Role::TECHNICIAN);
        $customer = $this->makeUser(null);
        $inactiveOwner = $this->makeUser(Role::OWNER, false);
        $inactiveCustomer = $this->makeUser(null, false);
        $contentSvc = app(ContentManagementService::class);
        $bannerSvc = app(BannerManagementService::class);
        $testiSvc = app(TestimonialService::class);

        foreach ([$technician, $customer, $inactiveOwner] as $actor) {
            foreach ([
                fn () => $contentSvc->createPage($actor, ['type' => ContentPage::TYPE_ABOUT_SECTION, 'title' => 'No', 'body' => 'No']),
                fn () => $contentSvc->createProject($actor, ['title' => 'No', 'description' => 'No']),
                fn () => $contentSvc->createFaq($actor, ['question' => 'No?', 'answer' => 'No', 'category' => Faq::CATEGORY_ORDERS]),
                fn () => $bannerSvc->createBanner($actor, ['headline' => 'No']),
            ] as $call) {
                try {
                    $call();
                    $this->fail('Expected AuthorizationException for non-authorized actor.');
                } catch (AuthorizationException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        // Only active customers may submit testimonials
        $owner = $this->makeUser(Role::OWNER);
        $sales = $this->makeUser(Role::SALES);
        foreach ([$owner, $sales, $technician, $inactiveCustomer] as $actor) {
            try {
                $testiSvc->submit($actor, [
                    'display_name' => 'Test',
                    'product_or_service' => 'Laptops',
                    'testimonial_text' => 'Test',
                    'permission_granted' => true,
                ]);
                $this->fail('Non-active-customer must not submit testimonials.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_form_requests_and_audit_log_visibility_enforce_role_boundaries(): void
    {
        $owner = $this->makeUser(Role::OWNER);
        $sales = $this->makeUser(Role::SALES);
        $tech = $this->makeUser(Role::TECHNICIAN);
        $cust = $this->makeUser(null);

        $makeReq = static function (string $class, User $u) {
            $req = $class::create('/dummy', 'POST');
            $req->setUserResolver(static fn () => $u);

            return $req;
        };

        $this->assertTrue($makeReq(StoreContentPageRequest::class, $sales)->authorize());
        $this->assertFalse($makeReq(StoreContentPageRequest::class, $tech)->authorize());
        $this->assertTrue($makeReq(UpdateContentPageRequest::class, $sales)->authorize());
        $this->assertTrue($makeReq(StoreProjectRequest::class, $sales)->authorize());
        $this->assertTrue($makeReq(UpdateProjectRequest::class, $sales)->authorize());
        $this->assertTrue($makeReq(SaveFaqRequest::class, $sales)->authorize());
        $this->assertTrue($makeReq(UploadContentImageRequest::class, $sales)->authorize());
        $this->assertTrue($makeReq(SaveBannerRequest::class, $sales)->authorize());
        $this->assertFalse($makeReq(RejectContentRequest::class, $sales)->authorize());
        $this->assertTrue($makeReq(RejectContentRequest::class, $owner)->authorize());
        $this->assertTrue($makeReq(StoreTestimonialRequest::class, $cust)->authorize());
        $this->assertFalse($makeReq(StoreTestimonialRequest::class, $sales)->authorize());

        // Audit visibility alignment: Sales sees content.published, Technician does not
        $contentSvc = app(ContentManagementService::class);
        $page = $contentSvc->createPage($sales, [
            'type' => ContentPage::TYPE_ABOUT_SECTION,
            'title' => 'SAMPLE — NOT REAL Audit Test',
            'body' => 'Body',
        ]);
        $contentSvc->approveAndPublishPage($owner, $page);

        $auditSvc = app(AuditLogService::class);
        $salesSee = $auditSvc->buildAuthorizedQuery($sales, ['action' => 'content.published'])
            ->where('auditable_type', ContentPage::class)
            ->where('auditable_id', (string) $page->id)
            ->count();
        $techSee = $auditSvc->buildAuthorizedQuery($tech)
            ->where('auditable_type', ContentPage::class)
            ->count();

        $this->assertGreaterThanOrEqual(1, $salesSee);
        $this->assertSame(0, $techSee);
    }
}
