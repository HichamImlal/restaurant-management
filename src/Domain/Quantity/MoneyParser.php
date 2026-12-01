<?php

namespace App\Domain\Quantity;

use InvalidArgumentException;

final class MoneyParser
{
    public function toCents(string $amount): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $amount, $matches)) {
            throw new InvalidArgumentException('Enter a non-negative price with at most two decimal places.');
        }

        $whole = (int) $matches[1];
        $fraction = (int) str_pad($matches[2] ?? '', 2, '0');
        return $whole * 100 + $fraction;
    }
}
