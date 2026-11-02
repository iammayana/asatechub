<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\GuestTokenManager;
use PHPUnit\Framework\TestCase;

class GuestTokenManagerTest extends TestCase
{
    public function test_generates_64_char_token_and_sha256_hash(): void
    {
        $generated = GuestTokenManager::generateToken();

        $this->assertArrayHasKey('token', $generated);
        $this->assertArrayHasKey('hash', $generated);

        $this->assertSame(64, strlen($generated['token']));
        $this->assertSame(64, strlen($generated['hash']));

        $this->assertSame(hash('sha256', $generated['token']), $generated['hash']);
    }

    public function test_verifies_valid_token(): void
    {
        $generated = GuestTokenManager::generateToken();

        $this->assertTrue(GuestTokenManager::verifyToken($generated['token'], $generated['hash']));
    }

    public function test_rejects_tampered_token(): void
    {
        $generated = GuestTokenManager::generateToken();
        $tampered = str_repeat('a', 64);

        $this->assertFalse(GuestTokenManager::verifyToken($tampered, $generated['hash']));
    }

    public function test_rejects_empty_or_malformed_tokens(): void
    {
        $this->assertFalse(GuestTokenManager::verifyToken('', 'somehash'));
        $this->assertFalse(GuestTokenManager::verifyToken('short', 'somehash'));
        $this->assertFalse(GuestTokenManager::verifyToken(str_repeat('a', 64), null));
    }
}
