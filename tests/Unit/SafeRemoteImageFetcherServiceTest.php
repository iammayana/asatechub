<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SafeRemoteImageFetcherService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SafeRemoteImageFetcherServiceTest extends TestCase
{
    protected SafeRemoteImageFetcherService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SafeRemoteImageFetcherService();
        SafeRemoteImageFetcherService::resetFake();
    }

    protected function tearDown(): void
    {
        SafeRemoteImageFetcherService::resetFake();
        parent::tearDown();
    }

    public function test_rejects_empty_or_whitespace_urls(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->validateUrlStructure('');
    }

    public function test_rejects_non_https_schemes(): void
    {
        $schemes = [
            'http://example.com/photo.jpg',
            'ftp://example.com/photo.jpg',
            'file:///etc/passwd',
            'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            'php://filter/read=convert.base64-encode/resource=index.php',
            'gopher://example.com',
        ];

        foreach ($schemes as $url) {
            try {
                $this->service->validateUrlStructure($url);
                $this->fail("Failed rejecting non-HTTPS scheme: {$url}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
            }
        }
    }

    public function test_rejects_non_standard_ports(): void
    {
        $urls = [
            'https://example.com:80/photo.jpg',
            'https://example.com:8080/photo.jpg',
            'https://example.com:8443/photo.jpg',
            'https://example.com:22/photo.jpg',
            'https://example.com:3306/photo.jpg',
        ];

        foreach ($urls as $url) {
            try {
                $this->service->validateUrlStructure($url);
                $this->fail("Failed rejecting prohibited port: {$url}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
                $this->assertStringContainsString('ports', $e->errors()['url'][0]);
            }
        }
    }

    public function test_rejects_embedded_authentication_credentials(): void
    {
        $urls = [
            'https://user:password@example.com/photo.jpg',
            'https://admin@example.com/photo.jpg',
        ];

        foreach ($urls as $url) {
            try {
                $this->service->validateUrlStructure($url);
                $this->fail("Failed rejecting embedded credentials: {$url}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
                $this->assertStringContainsString('credentials', $e->errors()['url'][0]);
            }
        }
    }

    public function test_rejects_private_and_loopback_ipv4_addresses(): void
    {
        $privateIps = [
            '127.0.0.1',       // Loopback
            '127.0.1.1',       // Loopback block
            '10.0.0.1',        // Private Class A
            '10.254.254.254',  // Private Class A
            '172.16.0.1',      // Private Class B
            '172.31.255.255',  // Private Class B
            '192.168.0.1',     // Private Class C
            '192.168.1.100',   // Private Class C
            '169.254.169.254', // AWS/GCP Metadata & Link-Local
            '169.254.1.1',     // Link-Local
            '100.64.0.1',      // Carrier-grade NAT
            '224.0.0.1',       // Multicast
            '0.0.0.0',         // Unspecified
            '255.255.255.255', // Broadcast
        ];

        foreach ($privateIps as $ip) {
            try {
                $this->service->validateIpIsPublicAndSafe($ip);
                $this->fail("Failed rejecting private/reserved IPv4: {$ip}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
            }
        }
    }

    public function test_rejects_private_and_loopback_ipv6_addresses(): void
    {
        $privateIps = [
            '::1',                         // Loopback
            '::',                          // Unspecified
            'fe80::1',                     // Link-local
            'fc00::1',                     // Unique Local (ULA)
            'fd00:ec2::254',               // AWS IPv6 metadata
            'ff02::1',                     // Multicast
            '::ffff:127.0.0.1',            // IPv4-mapped loopback
            '::ffff:10.0.0.1',             // IPv4-mapped private
            '::ffff:169.254.169.254',      // IPv4-mapped metadata
        ];

        foreach ($privateIps as $ip) {
            try {
                $this->service->validateIpIsPublicAndSafe($ip);
                $this->fail("Failed rejecting private/reserved IPv6: {$ip}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
            }
        }
    }

    public function test_rejects_cloud_metadata_domain_names_immediately(): void
    {
        $domains = [
            'metadata.google.internal',
            'metadata.goog',
            '169.254.169.254',
            'instance-data',
            'localhost',
        ];

        foreach ($domains as $domain) {
            try {
                $this->service->resolveAndValidateHostIp($domain);
                $this->fail("Failed rejecting cloud metadata domain: {$domain}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
                $this->assertStringContainsString('SSRF', $e->errors()['url'][0]);
            }
        }
    }

    public function test_rejects_non_image_and_html_masquerading_files(): void
    {
        $tempHtml = tempnam(sys_get_temp_dir(), 'test_html_');
        file_put_contents($tempHtml, '<!DOCTYPE html><html><head><title>Fake</title></head><body><h1>Not an image</h1></body></html>');

        try {
            $this->service->validateAndInspectImageFile($tempHtml);
            $this->fail('Failed rejecting HTML masquerading file.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('url', $e->errors());
            $this->assertStringContainsString('not an approved image format', $e->errors()['url'][0]);
        } finally {
            @unlink($tempHtml);
        }
    }

    public function test_rejects_corrupted_or_zero_dimension_files(): void
    {
        $tempCorrupt = tempnam(sys_get_temp_dir(), 'test_corrupt_');
        // Random binary payload that is not a valid JPEG/PNG
        file_put_contents($tempCorrupt, "\xFF\xD8\xFF\xE0" . str_repeat("\x00", 64));

        try {
            $this->service->validateAndInspectImageFile($tempCorrupt);
            $this->fail('Failed rejecting corrupted image binary.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('url', $e->errors());
        } finally {
            @unlink($tempCorrupt);
        }
    }

    public function test_validates_real_png_binary(): void
    {
        $tempPng = tempnam(sys_get_temp_dir(), 'test_valid_png_');
        // Valid 1x1 transparent PNG
        file_put_contents(
            $tempPng,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        );

        try {
            $meta = $this->service->validateAndInspectImageFile($tempPng);
            $this->assertSame('image/png', $meta['mime_type']);
            $this->assertSame('png', $meta['extension']);
            $this->assertSame(1, $meta['width']);
            $this->assertSame(1, $meta['height']);
            $this->assertGreaterThan(0, $meta['size_bytes']);
        } finally {
            @unlink($tempPng);
        }
    }

    public function test_validates_real_jpeg_binary(): void
    {
        $tempJpg = tempnam(sys_get_temp_dir(), 'test_valid_jpg_');
        // 1x1 pixel JPEG
        $jpegData = "\xFF\xD8\xFF\xDB\x00\x43\x00\x08\x06\x06\x07\x06\x05\x08\x07\x07\x07\x09\x09\x08\x0A\x0C\x14\x0D\x0C\x0B\x0B\x0C\x19\x12\x13\x0F\x14\x1D\x1A\x1F\x1E\x1D\x1A\x1C\x1C\x20\x24\x2E\x27\x20\x22\x2C\x23\x1C\x1C\x28\x37\x29\x2C\x30\x31\x34\x34\x34\x1F\x27\x39\x3D\x38\x32\x3C\x2E\x33\x34\x32\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xC4\x00\x1F\x00\x00\x01\x05\x01\x01\x01\x01\x01\x01\x00\x00\x00\x00\x00\x00\x00\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00\xBF\x80\xFF\xD9";
        file_put_contents($tempJpg, $jpegData);

        try {
            $meta = $this->service->validateAndInspectImageFile($tempJpg);
            $this->assertSame('image/jpeg', $meta['mime_type']);
            $this->assertSame('jpg', $meta['extension']);
            $this->assertSame(1, $meta['width']);
            $this->assertSame(1, $meta['height']);
        } finally {
            @unlink($tempJpg);
        }
    }

    public function test_validates_real_webp_binary(): void
    {
        $tempWebp = tempnam(sys_get_temp_dir(), 'test_valid_webp_');
        // Standard valid 1x1 WebP binary (RIFF...WEBPVP8...)
        $webpBase64 = 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==';
        file_put_contents($tempWebp, base64_decode($webpBase64));

        try {
            $meta = $this->service->validateAndInspectImageFile($tempWebp);
            $this->assertSame('image/webp', $meta['mime_type']);
            $this->assertSame('webp', $meta['extension']);
            $this->assertGreaterThanOrEqual(1, $meta['width']);
            $this->assertGreaterThanOrEqual(1, $meta['height']);
        } finally {
            @unlink($tempWebp);
        }
    }

    public function test_rejects_decompression_bomb_extreme_dimensions(): void
    {
        $tempBomb = tempnam(sys_get_temp_dir(), 'test_bomb_');
        // Valid PNG header forged with 10,000 x 10,000 dimensions (100 Megapixels)
        // IHDR: width = 0x00002710 (10000), height = 0x00002710 (10000)
        $pngBombHeader = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAFAAAABQCAYAAAC0sQdyAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        // Patch width to 10000 (0x2710) and height to 10000 (0x2710)
        $pngBombHeader[16] = "\x27";
        $pngBombHeader[17] = "\x10";
        $pngBombHeader[20] = "\x27";
        $pngBombHeader[21] = "\x10";
        file_put_contents($tempBomb, $pngBombHeader);

        try {
            $this->service->validateAndInspectImageFile($tempBomb);
            $this->fail('Failed rejecting decompression bomb with extreme dimensions.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('url', $e->errors());
            $this->assertStringContainsString('ceiling', $e->errors()['url'][0]);
        } finally {
            @unlink($tempBomb);
        }
    }

    public function test_fake_handler_cannot_be_activated_in_production_environment(): void
    {
        app()['env'] = 'production';

        try {
            SafeRemoteImageFetcherService::fake(function () {
                return [];
            });
            $this->fail('Expected RuntimeException when activating fake in production.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Security boundary violation', $e->getMessage());
        } finally {
            app()['env'] = 'testing';
            SafeRemoteImageFetcherService::resetFake();
        }
    }

    public function test_sanitize_source_url_removes_embedded_credentials(): void
    {
        $dirty = 'https://admin:SecretPass123@supplier.example.com:443/products/thinkpad.png?utm_source=google';
        $cleaned = SafeRemoteImageFetcherService::sanitizeSourceUrl($dirty);

        $this->assertSame('https://supplier.example.com/products/thinkpad.png?utm_source=google', $cleaned);
        $this->assertStringNotContainsString('admin', $cleaned);
        $this->assertStringNotContainsString('SecretPass123', $cleaned);
    }
}
