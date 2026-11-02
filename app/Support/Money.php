<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/**
 * Immutable Monetary value object representing Nigerian currency (NGN)
 * stored strictly in integer minor units (kobo, where 1 Naira = 100 kobo).
 *
 * Implements strict zero-floating-point arithmetic and formatting.
 */
final class Money
{
    private function __construct(private readonly int $kobo)
    {
        if ($this->kobo < 0) {
            throw new InvalidArgumentException("Monetary value cannot be negative: {$this->kobo}");
        }
    }

    public static function fromKobo(int $kobo): self
    {
        return new self($kobo);
    }

    /**
     * Parse a Naira decimal or integer string strictly without floating-point conversion.
     * Examples: '685000', '685000.00', '38500.50', '₦729,000'.
     */
    public static function fromNaira(string $naira): self
    {
        $cleaned = trim(str_replace([',', ' ', '₦'], '', $naira));

        if (!preg_match('/^\d+(\.\d{1,2})?$/', $cleaned)) {
            throw new InvalidArgumentException("Invalid Naira monetary string: '{$naira}'");
        }

        $parts = explode('.', $cleaned);
        $wholePart = $parts[0];
        $fractionPart = $parts[1] ?? '00';

        // Check for integer overflow on whole part
        $maxSafeWhole = intdiv(PHP_INT_MAX, 100);
        if (strlen($wholePart) > strlen((string) $maxSafeWhole)
            || (strlen($wholePart) === strlen((string) $maxSafeWhole) && strcmp($wholePart, (string) $maxSafeWhole) > 0)) {
            throw new OverflowException("Monetary value exceeds maximum integer capacity: {$naira}");
        }

        $wholeKobo = (int) $wholePart * 100;
        $fractionKobo = (int) str_pad(substr($fractionPart, 0, 2), 2, '0', STR_PAD_RIGHT);

        if ($wholeKobo > PHP_INT_MAX - $fractionKobo) {
            throw new OverflowException("Monetary addition overflow: {$naira}");
        }

        return new self($wholeKobo + $fractionKobo);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function getKobo(): int
    {
        return $this->kobo;
    }

    public function isZero(): bool
    {
        return $this->kobo === 0;
    }

    public function add(self $other): self
    {
        if ($this->kobo > PHP_INT_MAX - $other->kobo) {
            throw new OverflowException('Monetary addition exceeds maximum integer capacity.');
        }

        return new self($this->kobo + $other->kobo);
    }

    public function subtract(self $other): self
    {
        if ($this->kobo < $other->kobo) {
            throw new InvalidArgumentException("Subtraction would result in negative money: {$this->kobo} - {$other->kobo}");
        }

        return new self($this->kobo - $other->kobo);
    }

    public function multiply(int $multiplier): self
    {
        if ($multiplier < 0) {
            throw new InvalidArgumentException("Multiplier cannot be negative: {$multiplier}");
        }

        if ($multiplier === 0 || $this->kobo === 0) {
            return self::zero();
        }

        if ($this->kobo > intdiv(PHP_INT_MAX, $multiplier)) {
            throw new OverflowException('Monetary multiplication exceeds maximum integer capacity.');
        }

        return new self($this->kobo * $multiplier);
    }

    public function equals(self $other): bool
    {
        return $this->kobo === $other->kobo;
    }

    public function greaterThan(self $other): bool
    {
        return $this->kobo > $other->kobo;
    }

    public function lessThan(self $other): bool
    {
        return $this->kobo < $other->kobo;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->kobo >= $other->kobo;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->kobo <= $other->kobo;
    }

    /**
     * Formats strictly using integer arithmetic without any float conversions.
     * Examples:
     * - 68500000 kobo => "₦685,000"
     * - 68500050 kobo => "₦685,000.50"
     * - 68500005 kobo => "₦685,000.05"
     * - 0 kobo => "₦0"
     */
    public function formatted(): string
    {
        $naira = intdiv($this->kobo, 100);
        $remainderKobo = $this->kobo % 100;

        $nairaFormatted = number_format($naira, 0, '', ',');

        if ($remainderKobo === 0) {
            return '₦' . $nairaFormatted;
        }

        return '₦' . $nairaFormatted . '.' . str_pad((string) $remainderKobo, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Returns decimal string representation strictly without floats.
     * e.g. "685000.00", "685000.50".
     */
    public function toDecimalString(): string
    {
        $naira = intdiv($this->kobo, 100);
        $remainderKobo = $this->kobo % 100;

        return (string) $naira . '.' . str_pad((string) $remainderKobo, 2, '0', STR_PAD_LEFT);
    }

    public function __toString(): string
    {
        return $this->formatted();
    }
}
