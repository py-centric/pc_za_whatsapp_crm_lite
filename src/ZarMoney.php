<?php
/**
 * ZarMoney - Strict 64-bit integer ZAR cents handling
 * Implements [INV-ZAR-CENTS] invariant: all monetary amounts stored as integer cents
 */
declare(strict_types=1);

namespace PcZaWhatsappCrm;

final class ZarMoney implements \JsonSerializable
{
    private int $cents;

    private function __construct(int $cents)
    {
        if ($cents < 0) {
            throw new \InvalidArgumentException('ZAR cents cannot be negative');
        }
        if ($cents > PHP_INT_MAX) {
            throw new \OverflowException('ZAR cents exceeds 64-bit integer maximum');
        }
        $this->cents = $cents;
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function fromRands(float|string $rands): self
    {
        $value = is_string($rands) ? (float)$rands : $rands;
        if ($value < 0) {
            throw new \InvalidArgumentException('ZAR amount cannot be negative');
        }
        $cents = (int)round($value * 100);
        return new self($cents);
    }

    public static function fromString(string $amount): self
    {
        // Replace comma with dot for decimal separator, remove other non-numeric chars
        $cleaned = preg_replace('/[^0-9.,]/', '', $amount);
        $cleaned = str_replace(',', '.', $cleaned);
        $parts = explode('.', $cleaned);
        $rands = (int)$parts[0];
        $cents = 0;
        if (isset($parts[1])) {
            $centsStr = substr($parts[1] . '00', 0, 2);
            $cents = (int)$centsStr;
        }
        $total = $rands * 100 + $cents;
        return new self($total);
    }

    public function getCents(): int
    {
        return $this->cents;
    }

    public function getRands(): float
    {
        return $this->cents / 100.0;
    }

    public function formatted(): string
    {
        $rands = $this->cents / 100;
        return 'R' . number_format($rands, 2, '.', ' ');
    }

    public function add(self $other): self
    {
        $sum = $this->cents + $other->cents;
        if ($sum > PHP_INT_MAX) {
            throw new \OverflowException('Addition exceeds 64-bit integer maximum');
        }
        return new self($sum);
    }

    public function subtract(self $other): self
    {
        if ($this->cents < $other->cents) {
            throw new \InvalidArgumentException('Cannot subtract larger amount');
        }
        return new self($this->cents - $other->cents);
    }

    public function multiply(int $factor): self
    {
        if ($factor < 0) {
            throw new \InvalidArgumentException('Multiplication factor cannot be negative');
        }
        $product = $this->cents * $factor;
        if ($product > PHP_INT_MAX) {
            throw new \OverflowException('Multiplication exceeds 64-bit integer maximum');
        }
        return new self($product);
    }

    public function divide(int $divisor): self
    {
        if ($divisor <= 0) {
            throw new \InvalidArgumentException('Divisor must be positive');
        }
        return new self((int)round($this->cents / $divisor));
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function lessThan(self $other): bool
    {
        return $this->cents < $other->cents;
    }

    public function greaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }

    public function __toString(): string
    {
        return $this->formatted();
    }

    public function jsonSerialize(): int
    {
        return $this->cents;
    }
}