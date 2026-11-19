<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BrandAssetIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Test that all eight authorized brand assets exist with expected SHA-256 checksums.
     */
    public function test_authorized_static_brand_assets_exist_and_match_checksums(): void
    {
        $expectedAssets = [
            'public/images/brand/asatechub-horizontal-no-tagline.png' => '53FA766EB6FD40D78F5F5372279BFF09290E3D1A660425C7F55C1D01C206EAB9',
            'public/images/brand/asatechub-horizontal-no-tagline.webp' => '5661F9D3709194EFCC85F3CEF454546FC1A40A58A000CC6D7054E8D589B8895D',
            'public/images/brand/asatechub-horizontal-with-tagline.png' => '415676A28232F7187D963876852148384AE64FCD856A53E15BE597D9785C13E0',
            'public/images/brand/asatechub-horizontal-with-tagline.webp' => '072C2F96981BF5D3306543E9937A12CEDB97482E575189563ECEF0E936D542C4',
            'public/favicon-16x16.png' => 'F0AA9FBDD1082B6DA96DB957A09F34B98A0382FFF55C70076E35B4D4E74CF510',
            'public/favicon-32x32.png' => '53C7B048E111A964EA41D702EAE75C89C09D536B7D75C2F17FCA49DA8603FB99',
            'public/apple-touch-icon.png' => 'BE4BC9E67568BBA864E510B8D63D2247CC5368CC5D523CD4173FF107CFED2848',
            'public/images/brand/asatechub-email-header-600.png' => 'ABF8399B99AFB9358EA318F83456AEE6C0C46F4639926D7A287C856C59583BEF',
        ];

        foreach ($expectedAssets as $relativePath => $expectedHash) {
            $fullPath = base_path($relativePath);
            $this->assertFileExists($fullPath, "Brand asset {$relativePath} must exist.");
            $this->assertGreaterThan(0, filesize($fullPath), "Brand asset {$relativePath} must not be empty.");
            $this->assertSame(
                strtoupper($expectedHash),
                strtoupper(hash_file('sha256', $fullPath)),
                "Checksum mismatch for {$relativePath}."
            );
        }
    }

    /**
     * Test that the unconsumed 192px icon is strictly excluded per Product Owner safeguards.
     */
    public function test_unconsumed_192px_icon_is_not_installed(): void
    {
        $this->assertFileDoesNotExist(
            base_path('public/images/brand/asatechub-icon-192.png'),
            'The 192px launcher icon must not be deployed without an identified consumer.'
        );
    }

    /**
     * Test that no unapproved PWA manifest exists.
     */
    public function test_no_pwa_manifest_is_deployed(): void
    {
        $this->assertFileDoesNotExist(
            base_path('public/manifest.json'),
            'PWA manifest must not be deployed during Gate 4.0-B.'
        );
    }

    /**
     * Test that application shell contains favicon and touch icon references.
     */
    public function test_app_shell_contains_brand_meta_tags(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $html = $response->getContent();
        $this->assertStringContainsString('rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png"', $html);
        $this->assertStringContainsString('rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png"', $html);
        $this->assertStringContainsString('rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png"', $html);
        $this->assertStringNotContainsString('rel="manifest"', $html);
    }

    /**
     * Test that Instrument Sans typography token is defined.
     */
    public function test_tokens_css_prioritizes_instrument_sans(): void
    {
        $tokensCss = file_get_contents(resource_path('css/tokens.css'));
        $this->assertStringContainsString('--font-family-base: "Instrument Sans"', $tokensCss);
    }

    /**
     * Test that assets.css contains official brand classes with responsive and print constraints.
     */
    public function test_assets_css_defines_brand_classes(): void
    {
        $assetsCss = file_get_contents(resource_path('css/assets.css'));
        $this->assertStringContainsString('.brand-logo-img', $assetsCss);
        $this->assertStringContainsString('aspect-ratio: 759 / 142', $assetsCss);
        $this->assertStringContainsString('.brand-doc-logo', $assetsCss);
        $this->assertStringContainsString('aspect-ratio: 759 / 183', $assetsCss);
    }

    /**
     * Test that order transactional email layout renders absolute image URL and readable text fallback.
     */
    public function test_order_email_layout_renders_brand_banner_and_text_fallback(): void
    {
        $order = new Order([
            'reference' => 'ASH-TEST-9999',
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'total_amount_kobo' => 45000000,
            'expires_at' => now()->addHours(24),
        ]);

        $rendered = view('emails.orders.placed', [
            'order' => $order,
            'customerName' => 'John Doe',
            'trackingUrl' => 'http://localhost/orders/' . $order->reference,
        ])->render();

        // Image banner exists with absolute URL and alt text
        $this->assertStringContainsString('/images/brand/asatechub-email-header-600.png', $rendered);
        $this->assertStringContainsString('alt="ASATECHUB — Technology • Reliability • Customer Satisfaction"', $rendered);

        // Readable plain-text fallback outside image exists
        $this->assertStringContainsString('ASATECHUB', $rendered);
        $this->assertStringContainsString('Kaduna State, Nigeria', $rendered);
        $this->assertStringContainsString('Order Reference:', $rendered);
        $this->assertStringContainsString('ASH-TEST-9999', $rendered);
    }

    /**
     * Test that staff invitation email renders brand banner and text fallback.
     */
    public function test_staff_invitation_email_renders_brand_banner(): void
    {
        $rendered = view('emails.staff-invitation', [
            'name' => 'Ahmad Musa',
            'roleName' => 'Sales Staff',
            'acceptUrl' => 'http://localhost/invitations/accept?token=sample-token-123',
            'expiresAt' => '21 Nov 2026, 12:00 PM',
        ])->render();

        $this->assertStringContainsString('/images/brand/asatechub-email-header-600.png', $rendered);
        $this->assertStringContainsString('alt="ASATECHUB — Technology • Reliability • Customer Satisfaction"', $rendered);
        $this->assertStringContainsString('ASATECH', $rendered);
        $this->assertStringContainsString('UB', $rendered);
        $this->assertStringContainsString('Official Staff Invitation', $rendered);
    }
}
