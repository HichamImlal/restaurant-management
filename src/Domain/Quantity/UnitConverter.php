<?php

namespace App\Domain\Quantity;

use DomainException;
use InvalidArgumentException;

/** Converts decimal quantities to thousandths of a canonical unit without floats. */
final class UnitConverter
{
    public function toBaseMilli(string $amount, Unit $unit, Unit $baseUnit, bool $allowZero = false): int
    {
        if ($unit->dimension() !== $baseUnit->dimension() || $baseUnit !== $baseUnit->baseUnit()) {
            throw new DomainException(sprintf('Unit "%s" cannot be converted to "%s".', $unit->value, $baseUnit->value));
        }

        $milli = $this->parseMilli($amount, $allowZero);
        $factor = $unit->factorToBase();

        if ($milli > intdiv(PHP_INT_MAX, $factor)) {
            throw new InvalidArgumentException('The quantity is too large.');
        }

        return $milli * $factor;
    }

    private function parseMilli(string $amount, bool $allowZero): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,11})(?:\.([0-9]{1,3}))?$/D', $amount, $matches)) {
            throw new InvalidArgumentException('Enter a positive quantity with at most three decimal places.');
        }

        $whole = (int) $matches[1];
        $fraction = str_pad($matches[2] ?? '', 3, '0');
        $milli = $whole * 1000 + (int) $fraction;

        if ($milli === 0 && $allowZero) {
            return 0;
        }
        if ($milli <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        return $milli;
    }
}
