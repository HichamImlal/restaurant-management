<?php

namespace App\Domain\Inventory;

use InvalidArgumentException;
use OverflowException;

final class StockPolicy
{
    public function nextBalance(int $currentMilli, int $deltaMilli, StockMovementType $type, string $ingredientName = 'ingredient'): int
    {
        if ($currentMilli < 0 || $deltaMilli === 0 || $deltaMilli === PHP_INT_MIN) {
            throw new InvalidArgumentException('Stock and movement quantities must be valid non-zero amounts.');
        }

        if ($type === StockMovementType::PURCHASE && $deltaMilli < 0) {
            throw new InvalidArgumentException('A purchase must add stock.');
        }

        if (in_array($type, [StockMovementType::CONSUMPTION, StockMovementType::WASTE], true) && $deltaMilli > 0) {
            throw new InvalidArgumentException('Consumption and waste movements must remove stock.');
        }

        if ($deltaMilli < 0 && $currentMilli < -$deltaMilli) {
            throw InsufficientStock::forIngredient($ingredientName, $currentMilli, -$deltaMilli);
        }
        if ($deltaMilli > 0 && $currentMilli > PHP_INT_MAX - $deltaMilli) {
            throw new OverflowException('Stock balance exceeds the supported range.');
        }

        return $currentMilli + $deltaMilli;
    }
}
