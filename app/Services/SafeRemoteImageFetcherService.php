<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SafeRemoteImageFetcherService
{
    /**
     * Maximum allowed image size in bytes (5 MB per DEC-P2-10).
     */
    public const MAX_BYTES = 5 * 1024 * 1024; // 5,242,880 bytes

    /**
     * Maximum allowed pixel dimensions (prevents image decompression bombs).
     */
    public const MAX_DIMENSION = 8192; // 8K maximum on either width or height
    public const MAX_PIXELS = 25_000_000; // 25 Megapixels maximum

    /**
     * Allowed image MIME types.
     */
    public const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Allowed image type constants from getimagesize().
     */
    public const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    /**
     * Maximum allowed HTTP redirect hops.
     */
    public const MAX_REDIRECT_HOPS = 3;

    /**
     * Testing fake handler.
     *
     * @var (Closure(string): array)|null
     */
    protected static ?Closure $fakeHandler = null;

    /**
     * Register a fake handler for testing.
     * Strictly barred from activating in production environment.
     *
     * @param (Closure(string): array)|null $handler
     */
    public static function fake(?Closure $handler = null): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Security boundary violation: Testing fake cannot be activated in production.');
        }
        static::$fakeHandler = $handler;
    }

    /**
     * Reset the fake handler.
     */
    public static function resetFake(): void
    {
        static::$fakeHandler = null;
    }

    /**
     * Fetch and securely validate a remote image from an HTTPS URL.
     *
     * @param string $rawUrl
     * @return array{
     *     temp_path: string,
     *     mime_type: string,
     *     extension: string,
     *     size_bytes: int,
     *     width: int,
     *     height: int
     * }
     * @throws ValidationException
     */
    public function fetch(string $rawUrl): array
    {
        // Allow testing fake handler ONLY in non-production environments
        if (static::$fakeHandler !== null) {
            if (app()->environment('production')) {
                static::$fakeHandler = null;
                throw new \RuntimeException('Security violation: Fake handler active in production.');
            }
            $handler = static::$fakeHandler;
            return $handler($rawUrl);
        }

        $url = trim($rawUrl);

        // 1. Initial URL structural and scheme verification
        $this->validateUrlStructure($url);

        // 2. Resolve DNS and validate target IP against SSRF rules
        $parsed = parse_url($url);
        $host = strtolower($parsed['host'] ?? '');
        $validatedIp = $this->resolveAndValidateHostIp($host);

        // 3. Download image via bounded streaming with DNS-pinning & redirect security
        $tempFile = $this->downloadBoundedStream($url, $host, $validatedIp);

        // 4. Verify file content, MIME type and image structure
        return $this->validateAndInspectImageFile($tempFile);
    }

    /**
     * Validate the structural composition and protocol of the URL.
     *
     * @throws ValidationException
     */
    public function validateUrlStructure(string $url): void
    {
        if (empty($url)) {
            throw ValidationException::withMessages([
                'url' => ['Please provide a direct HTTPS image URL.'],
            ]);
        }

        if (strlen($url) > 2048) {
            throw ValidationException::withMessages([
                'url' => ['The image URL exceeds the maximum allowed length of 2048 characters.'],
            ]);
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw ValidationException::withMessages([
                'url' => ['The provided URL is structurally invalid.'],
            ]);
        }

        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['scheme']) || empty($parsed['host'])) {
            throw ValidationException::withMessages([
                'url' => ['The provided URL could not be parsed.'],
            ]);
        }

        // Scheme MUST be strictly HTTPS
        if (strtolower($parsed['scheme']) !== 'https') {
            throw ValidationException::withMessages([
                'url' => ['Only secure HTTPS image URLs are permitted (e.g. https://...). Non-HTTPS schemes are rejected.'],
            ]);
        }

        // Port restrictions: Only default 443 permitted if specified
        if (isset($parsed['port']) && $parsed['port'] !== 443) {
            throw ValidationException::withMessages([
                'url' => ['Non-standard network ports are strictly prohibited for image imports.'],
            ]);
        }

        // Embedded credentials strictly rejected
        if (!empty($parsed['user']) || !empty($parsed['pass'])) {
            throw ValidationException::withMessages([
                'url' => ['URLs containing embedded authentication credentials are strictly prohibited.'],
            ]);
        }
    }

    /**
     * Resolve host DNS and verify every resolved IP against SSRF restrictions.
     * Returns the primary safe IP for DNS-pinning.
     *
     * @throws ValidationException
     */
    public function resolveAndValidateHostIp(string $host): string
    {
        // Strip IPv6 brackets if present
        $cleanHost = trim($host, '[]');

        // Check if host is already a literal IP address
        if (filter_var($cleanHost, FILTER_VALIDATE_IP)) {
            $this->validateIpIsPublicAndSafe($cleanHost);
            return $cleanHost;
        }

        // Reject known cloud metadata domains immediately
        $lowerHost = strtolower($cleanHost);
        $cloudMetadataDomains = [
            'metadata.google.internal',
            'metadata.goog',
            '169.254.169.254',
            'instance-data',
            'localhost',
            'local',
        ];
        foreach ($cloudMetadataDomains as $blocked) {
            if ($lowerHost === $blocked || str_ends_with($lowerHost, '.' . $blocked)) {
                throw ValidationException::withMessages([
                    'url' => ['Access to internal or cloud metadata destinations is strictly prohibited (SSRF defense).'],
                ]);
            }
        }

        // Resolve DNS records (A and AAAA)
        $ips = [];
        $records = @dns_get_record($cleanHost, DNS_A | DNS_AAAA);
        if (is_array($records) && !empty($records)) {
            foreach ($records as $r) {
                if (isset($r['ip'])) {
                    $ips[] = $r['ip'];
                }
                if (isset($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }

        // Fallback for IPv4 resolution
        if (empty($ips)) {
            $ipv4List = @gethostbynamel($cleanHost);
            if (is_array($ipv4List)) {
                $ips = array_merge($ips, $ipv4List);
            }
        }

        $ips = array_values(array_unique($ips));

        if (empty($ips)) {
            throw ValidationException::withMessages([
                'url' => ["Unable to resolve the remote domain name '{$cleanHost}'."],
            ]);
        }

        // Every resolved IP address must be public and safe (prevent multi-homed mixed DNS attacks)
        foreach ($ips as $ip) {
            $this->validateIpIsPublicAndSafe($ip);
        }

        // Prefer public IPv4 for DNS-pinning compatibility, or safe IPv6 if IPv4 is absent
        $ipv4Candidates = array_values(array_filter($ips, fn($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)));
        if (!empty($ipv4Candidates)) {
            return $ipv4Candidates[0];
        }

        return $ips[0];
    }

    /**
     * Validate that an IP address (IPv4 or IPv6) is a public routable address.
     *
     * @throws ValidationException
     */
    public function validateIpIsPublicAndSafe(string $ip): void
    {
        // 1. Native PHP validation for private and reserved ranges
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (!filter_var($ip, FILTER_VALIDATE_IP, $flags)) {
            throw ValidationException::withMessages([
                'url' => ['The destination IP address belongs to a private, loopback, or reserved network range (SSRF defense).'],
            ]);
        }

        // 2. Explicit IPv4 subnet checks
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            if ($long === false) {
                throw ValidationException::withMessages([
                    'url' => ['Invalid IPv4 destination address format.'],
                ]);
            }

            // Loopback: 127.0.0.0/8
            if (($long & 0xFF000000) === 0x7F000000) {
                throw ValidationException::withMessages([
                    'url' => ['Loopback addresses (127.0.0.0/8) are strictly prohibited.'],
                ]);
            }

            // Private 10.0.0.0/8
            if (($long & 0xFF000000) === 0x0A000000) {
                throw ValidationException::withMessages([
                    'url' => ['Private network destinations (10.0.0.0/8) are strictly prohibited.'],
                ]);
            }

            // Private 172.16.0.0/12
            if (($long & 0xFFF00000) === 0xAC100000) {
                throw ValidationException::withMessages([
                    'url' => ['Private network destinations (172.16.0.0/12) are strictly prohibited.'],
                ]);
            }

            // Private 192.168.0.0/16
            if (($long & 0xFFFF0000) === 0xC0A80000) {
                throw ValidationException::withMessages([
                    'url' => ['Private network destinations (192.168.0.0/16) are strictly prohibited.'],
                ]);
            }

            // Link-local / Cloud metadata: 169.254.0.0/16
            if (($long & 0xFFFF0000) === 0xA9FE0000) {
                throw ValidationException::withMessages([
                    'url' => ['Link-local and cloud metadata addresses (169.254.0.0/16) are strictly prohibited.'],
                ]);
            }

            // Shared address space (Carrier-grade NAT): 100.64.0.0/10
            if (($long & 0xFFC00000) === 0x64400000) {
                throw ValidationException::withMessages([
                    'url' => ['Shared CGNAT addresses (100.64.0.0/10) are strictly prohibited.'],
                ]);
            }

            // Multicast: 224.0.0.0/4
            if (($long & 0xF0000000) === 0xE0000000) {
                throw ValidationException::withMessages([
                    'url' => ['Multicast addresses are strictly prohibited.'],
                ]);
            }

            // Unspecified / Broadcast: 0.0.0.0/8 or 255.255.255.255
            if (($long & 0xFF000000) === 0x00000000 || $long === -1 || $long === 0xFFFFFFFF) {
                throw ValidationException::withMessages([
                    'url' => ['Broadcast or unspecified addresses are strictly prohibited.'],
                ]);
            }
        }

        // 3. Explicit IPv6 checks
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $lowerIp = strtolower($ip);

            // Loopback and unspecified
            if ($lowerIp === '::1' || $lowerIp === '::') {
                throw ValidationException::withMessages([
                    'url' => ['IPv6 loopback or unspecified addresses are strictly prohibited.'],
                ]);
            }

            // Unique Local Address (ULA): fc00::/7
            if (str_starts_with($lowerIp, 'fc') || str_starts_with($lowerIp, 'fd')) {
                throw ValidationException::withMessages([
                    'url' => ['IPv6 unique local addresses (fc00::/7) are strictly prohibited.'],
                ]);
            }

            // Link-local: fe80::/10
            if (str_starts_with($lowerIp, 'fe8') || str_starts_with($lowerIp, 'fe9') ||
                str_starts_with($lowerIp, 'fea') || str_starts_with($lowerIp, 'feb')) {
                throw ValidationException::withMessages([
                    'url' => ['IPv6 link-local addresses (fe80::/10) are strictly prohibited.'],
                ]);
            }

            // Multicast: ff00::/8
            if (str_starts_with($lowerIp, 'ff')) {
                throw ValidationException::withMessages([
                    'url' => ['IPv6 multicast addresses (ff00::/8) are strictly prohibited.'],
                ]);
            }

            // IPv4-mapped IPv6: ::ffff:192.0.2.1
            if (str_starts_with($lowerIp, '::ffff:')) {
                $mappedIpv4 = substr($lowerIp, 7);
                if (filter_var($mappedIpv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $this->validateIpIsPublicAndSafe($mappedIpv4);
                }
            }
        }
    }

    /**
     * Download remote image using bounded streaming, DNS-pinning, and redirect validation.
     *
     * @throws ValidationException
     */
    protected function downloadBoundedStream(string $url, string $host, string $pinnedIp, int $hopCount = 0): string
    {
        if ($hopCount > self::MAX_REDIRECT_HOPS) {
            throw ValidationException::withMessages([
                'url' => ['Too many HTTP redirects encountered during image download (maximum 3 allowed).'],
            ]);
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'ash_url_img_');
        if ($tempFile === false) {
            throw ValidationException::withMessages([
                'url' => ['Internal server error: Unable to allocate temporary storage for remote image.'],
            ]);
        }

        $fp = fopen($tempFile, 'w+b');
        if ($fp === false) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['Internal server error: Unable to open temporary image stream.'],
            ]);
        }

        $downloadedBytes = 0;
        $sizeExceeded = false;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_PROXY, ''); // Explicitly bypass any system/environment proxy
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'ASATECHUB-ProductManager/1.0 (+https://asatechub.com)');
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // Manual hop-by-hop redirect verification
        curl_setopt($ch, CURLOPT_BUFFERSIZE, 65536);

        // DNS-Pinning: Prevent Time-of-Check to Time-of-Use DNS rebinding
        // Pins the specific host:443 to the pre-validated IP address (supporting IPv6 bracketed syntax)
        $resolveEntry = str_contains($pinnedIp, ':') ? "{$host}:443:[{$pinnedIp}]" : "{$host}:443:{$pinnedIp}";
        curl_setopt($ch, CURLOPT_RESOLVE, [$resolveEntry]);

        // Direct write-stream boundary check: Aborts write before exceeding 5 MB limit
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use ($fp, &$downloadedBytes, &$sizeExceeded) {
            $chunkLen = strlen($chunk);
            $downloadedBytes += $chunkLen;
            if ($downloadedBytes > self::MAX_BYTES) {
                $sizeExceeded = true;
                return 0; // Returning 0 causes cURL to terminate with CURLE_WRITE_ERROR immediately
            }
            return fwrite($fp, $chunk);
        });

        // Backup progress callback enforcing 5 MB strict ceiling
        curl_setopt($ch, CURLOPT_NOPROGRESS, false);
        curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, function ($resource, $downloadSize, $downloaded) use (&$sizeExceeded) {
            if ($downloaded > self::MAX_BYTES) {
                $sizeExceeded = true;
                return 1; // Non-zero return aborts cURL transfer immediately
            }
            return 0;
        });

        $success = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        fclose($fp);

        if ($sizeExceeded) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['Remote image exceeds the maximum allowed size of 5MB (DEC-P2-10).'],
            ]);
        }

        // Handle Redirects safely
        if (in_array($httpCode, [301, 302, 303, 307, 308], true)) {
            @unlink($tempFile);

            if (empty($redirectUrl)) {
                throw ValidationException::withMessages([
                    'url' => ['Remote server returned a redirect response without a target Location header.'],
                ]);
            }

            // Validate the redirect URL under the exact same SSRF and HTTPS rules
            $this->validateUrlStructure($redirectUrl);
            $redirectParsed = parse_url($redirectUrl);
            $redirectHost = strtolower($redirectParsed['host'] ?? '');
            $redirectPinnedIp = $this->resolveAndValidateHostIp($redirectHost);

            // Follow redirect securely
            return $this->downloadBoundedStream($redirectUrl, $redirectHost, $redirectPinnedIp, $hopCount + 1);
        }

        if (!$success || $httpCode < 200 || $httpCode >= 300) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ["Failed to download remote image (HTTP {$httpCode}). Please verify the link is accessible."],
            ]);
        }

        return $tempFile;
    }

    /**
     * Inspect downloaded binary, verify real MIME type, format, dimensions and corruption.
     *
     * @return array{
     *     temp_path: string,
     *     mime_type: string,
     *     extension: string,
     *     size_bytes: int,
     *     width: int,
     *     height: int
     * }
     * @throws ValidationException
     */
    public function validateAndInspectImageFile(string $tempFile): array
    {
        if (!file_exists($tempFile)) {
            throw ValidationException::withMessages([
                'url' => ['Temporary downloaded file is missing or unreadable.'],
            ]);
        }

        $size = filesize($tempFile);
        if ($size === false || $size <= 0) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['The downloaded remote file is empty (0 bytes).'],
            ]);
        }

        if ($size > self::MAX_BYTES) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['Remote image exceeds the maximum allowed size of 5MB (DEC-P2-10).'],
            ]);
        }

        // 1. Binary MIME type inspection via fileinfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? finfo_file($finfo, $tempFile) : false;

        if (!$detectedMime || !array_key_exists($detectedMime, self::ALLOWED_MIME_TYPES)) {
            @unlink($tempFile);
            $cleanMime = $detectedMime ? htmlspecialchars($detectedMime) : 'unknown';
            throw ValidationException::withMessages([
                'url' => ["The remote file is not an approved image format (JPG, PNG, WebP). Detected type: {$cleanMime}."],
            ]);
        }

        // 2. Parseable image verification and dimension extraction via getimagesize()
        $imageInfo = @getimagesize($tempFile);
        if ($imageInfo === false || !array_key_exists($imageInfo[2], self::ALLOWED_IMAGE_TYPES)) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['The remote file is corrupted or could not be decoded as a valid image.'],
            ]);
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $typeConst = (int) $imageInfo[2];
        $extension = self::ALLOWED_IMAGE_TYPES[$typeConst];

        if ($width <= 0 || $height <= 0) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['The remote image possesses invalid or zero dimensions.'],
            ]);
        }

        // 3. Decompression bomb prevention: Enforce 8K max dimension & 25 megapixel ceiling
        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION || ($width * $height) > self::MAX_PIXELS) {
            @unlink($tempFile);
            throw ValidationException::withMessages([
                'url' => ['The remote image dimensions exceed the safe processing ceiling of 25 megapixels (8192px max per axis).'],
            ]);
        }

        return [
            'temp_path' => $tempFile,
            'mime_type' => $detectedMime,
            'extension' => $extension,
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Sanitize a source URL for safe administrative display (strips userinfo credentials).
     */
    public static function sanitizeSourceUrl(string $url): string
    {
        $parsed = parse_url(trim($url));
        if ($parsed === false) {
            return $url;
        }

        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) && $parsed['port'] !== 443 ? ':' . $parsed['port'] : '';
        $path = $parsed['path'] ?? '';
        $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';

        return "{$scheme}://{$host}{$port}{$path}{$query}";
    }
}
