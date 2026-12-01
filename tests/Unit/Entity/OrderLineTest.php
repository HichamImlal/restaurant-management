<?php

namespace App\Tests\Unit\Entity;

use App\Domain\Order\OrderLineStatus;
use App\Domain\Quantity\Unit;
use App\Entity\Dish;
use App\Entity\OrderLine;
use App\Entity\Recipe;
use DomainException;
use PHPUnit\Framework\TestCase;

final class OrderLineTest extends TestCase
{
    public function testDishPriceIsSnapshottedWhenLineIsCreated(): void
    {
        $dish = $this->dish(1_200);
        $line = OrderLine::forDish($dish, 2);
        $dish->changePrice(1_800);

        self::assertSame(1_200, $line->getUnitPriceCents());
        self::assertSame(2, $line->getQuantity());
    }

    public function testKitchenTransitionsMustFollowOrder(): void
    {
        $line = OrderLine::forDish($this->dish(1_200));

        $this->expectException(DomainException::class);
        $line->markReady();
    }

    public function testServedLineStoresIngredientCostSnapshot(): void
    {
        $line = OrderLine::forDish($this->dish(1_200));
        $line->startPreparation();
        $line->markReady();
        $line->markServed(340);

        self::assertSame(OrderLineStatus::SERVED, $line->getStatus());
        self::assertSame(340, $line->getIngredientCostSnapshotCents());
    }

    public function testCannotServeLineBeforeItIsReady(): void
    {
        $line = OrderLine::forDish($this->dish(1_200));

        $this->expectException(DomainException::class);
        $line->markServed(340);
    }

    public function testQuantityMustBeWithinSupportedBounds(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        OrderLine::forDish($this->dish(1_200), 0);
    }

    private function dish(int $priceCents): Dish
    {
        return new Dish('Soup', new Recipe('Soup recipe', 1_000, Unit::PIECE), $priceCents);
    }
}
