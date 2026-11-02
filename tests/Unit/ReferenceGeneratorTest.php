<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ReferenceGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ReferenceGeneratorTest extends TestCase
{
    public function test_validates_order_reference_format(): void
    {
        $this->assertTrue(ReferenceGenerator::validate('ASH-2026-0001', ReferenceGenerator::PREFIX_ORDER));
        $this->assertTrue(ReferenceGenerator::validate('ASH-2026-0142', ReferenceGenerator::PREFIX_ORDER));
        $this->assertFalse(ReferenceGenerator::validate('SRV-2026-0001', ReferenceGenerator::PREFIX_ORDER));
        $this->assertFalse(ReferenceGenerator::validate('RC-ASH-2026-0001', ReferenceGenerator::PREFIX_ORDER));
        $this->assertFalse(ReferenceGenerator::validate('ASH-26-0001', ReferenceGenerator::PREFIX_ORDER));
    }

    public function test_validates_service_reference_format(): void
    {
        $this->assertTrue(ReferenceGenerator::validate('SRV-2026-0001', ReferenceGenerator::PREFIX_SERVICE));
        $this->assertFalse(ReferenceGenerator::validate('ASH-2026-0001', ReferenceGenerator::PREFIX_SERVICE));
    }

    public function test_validates_quote_reference_format(): void
    {
        $this->assertTrue(ReferenceGenerator::validate('QTE-2026-0001', ReferenceGenerator::PREFIX_QUOTE));
        $this->assertFalse(ReferenceGenerator::validate('ASH-2026-0001', ReferenceGenerator::PREFIX_QUOTE));
    }

    public function test_validates_refund_reference_format(): void
    {
        $this->assertTrue(ReferenceGenerator::validate('RFD-2026-0001', ReferenceGenerator::PREFIX_REFUND));
        $this->assertFalse(ReferenceGenerator::validate('ASH-2026-0001', ReferenceGenerator::PREFIX_REFUND));
    }

    public function test_rejects_unknown_prefix(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReferenceGenerator::validate('INV-2026-0001', 'INV');
    }
}
