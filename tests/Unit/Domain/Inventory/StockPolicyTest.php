<?php

namespace App\Tests\Unit\Domain\Inventory;

use App\Domain\Inventory\InsufficientStock;
use App\Domain\Inventory\StockMovementType;
use App\Domain\Inventory\StockPolicy;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

final class StockPolicyTest extends TestCase
{
    public function testPurchaseIncreasesBalance(): void
    {
        self::assertSame(15_000, (new StockPolicy())->nextBalance(5_000, 10_000, StockMovementType::PURCHASE));
    }

    public function testWasteReducesBalance(): void
    {
        self::assertSame(4_000, (new StockPolicy())->nextBalance(5_000, -1_000, StockMovementType::WASTE));
    }

    public function testExactAvailableAmountCanBeConsumed(): void
    {
        self::assertSame(0, (new StockPolicy())->nextBalance(5_000, -5_000, StockMovementType::CONSUMPTION));
    }

    public function testInsufficientStockIsRejected(): void
    {
        $this->expectException(InsufficientStock::class);
        (new StockPolicy())->nextBalance(4_999, -5_000, StockMovementType::CONSUMPTION);
    }

    public function testMovementDirectionMustMatchItsType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new StockPolicy())->nextBalance(0, -1, StockMovementType::PURCHASE);
    }

    public function testZeroMovementIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new StockPolicy())->nextBalance(0, 0, StockMovementType::ADJUSTMENT);
    }

    public function testAdjustmentCanAddStock(): void
    {
        self::assertSame(6_000, (new StockPolicy())->nextBalance(5_000, 1_000, StockMovementType::ADJUSTMENT));
    }

    public function testWasteCannotAddStock(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new StockPolicy())->nextBalance(0, 1, StockMovementType::WASTE);
    }

    public function testRejectsBalanceOverflow(): void
    {
        $this->expectException(OverflowException::class);
        (new StockPolicy())->nextBalance(PHP_INT_MAX, 1, StockMovementType::ADJUSTMENT);
    }
}
