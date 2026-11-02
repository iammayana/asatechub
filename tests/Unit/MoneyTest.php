<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_can_create_from_kobo(): void
    {
        $money = Money::fromKobo(68500000);
        $this->assertSame(68500000, $money->getKobo());
        $this->assertFalse($money->isZero());
    }

    public function test_can_create_zero_money(): void
    {
        $zero = Money::zero();
        $this->assertSame(0, $zero->getKobo());
        $this->assertTrue($zero->isZero());
        $this->assertSame('₦0', $zero->formatted());
        $this->assertSame('0.00', $zero->toDecimalString());
    }

    public function test_rejects_negative_kobo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromKobo(-100);
    }

    public function test_parses_naira_string_without_floats(): void
    {
        $money = Money::fromNaira('685000');
        $this->assertSame(68500000, $money->getKobo());
        $this->assertSame('₦685,000', $money->formatted());
        $this->assertSame('685000.00', $money->toDecimalString());

        $moneyWithDecimals = Money::fromNaira('38500.50');
        $this->assertSame(3850050, $moneyWithDecimals->getKobo());
        $this->assertSame('₦38,500.50', $moneyWithDecimals->formatted());
        $this->assertSame('38500.50', $moneyWithDecimals->toDecimalString());

        $moneyWithCurrencySymbol = Money::fromNaira('₦729,000.05');
        $this->assertSame(72900005, $moneyWithCurrencySymbol->getKobo());
        $this->assertSame('₦729,000.05', $moneyWithCurrencySymbol->formatted());
    }

    public function test_rejects_invalid_naira_string(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromNaira('not-a-number');
    }

    public function test_rejects_negative_naira_string(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromNaira('-500');
    }

    public function test_rejects_more_than_two_decimal_places(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromNaira('500.123');
    }

    public function test_arithmetic_operations(): void
    {
        $m1 = Money::fromNaira('100.50');
        $m2 = Money::fromNaira('200.25');

        $sum = $m1->add($m2);
        $this->assertSame(30075, $sum->getKobo());
        $this->assertSame('₦300.75', $sum->formatted());

        $diff = $m2->subtract($m1);
        $this->assertSame(9975, $diff->getKobo());
        $this->assertSame('₦99.75', $diff->formatted());

        $product = $m1->multiply(3);
        $this->assertSame(30150, $product->getKobo());
        $this->assertSame('₦301.50', $product->formatted());
    }

    public function test_subtraction_cannot_go_negative(): void
    {
        $m1 = Money::fromKobo(100);
        $m2 = Money::fromKobo(200);

        $this->expectException(InvalidArgumentException::class);
        $m1->subtract($m2);
    }

    public function test_comparisons(): void
    {
        $m1 = Money::fromKobo(100);
        $m2 = Money::fromKobo(200);
        $m3 = Money::fromKobo(100);

        $this->assertTrue($m1->equals($m3));
        $this->assertFalse($m1->equals($m2));
        $this->assertTrue($m2->greaterThan($m1));
        $this->assertTrue($m1->lessThan($m2));
        $this->assertTrue($m1->greaterThanOrEqual($m3));
        $this->assertTrue($m1->lessThanOrEqual($m3));
    }
}
