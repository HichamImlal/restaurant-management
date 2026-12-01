<?php

namespace App\Tests\Unit\Entity;

use App\Domain\Quantity\Unit;
use App\Entity\Ingredient;
use App\Entity\Purchase;
use App\Entity\PurchaseLine;
use App\Entity\Supplier;
use App\Domain\Purchasing\PurchaseStatus;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PurchaseTest extends TestCase
{
    public function testPurchaseKeepsSupplierAndReceivedLine(): void
    {
        $supplier = new Supplier('Local Market');
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $purchase = new Purchase($supplier, 'INV-42');
        $line = new PurchaseLine($ingredient, 5_000_000, 450);
        $purchase->addLine($line);

        self::assertSame($supplier, $purchase->getSupplier());
        self::assertSame('INV-42', $purchase->getSupplierReference());
        self::assertSame(5_000_000, $purchase->getLines()->first()->getQuantityMilli());
        self::assertSame(450, $purchase->getLines()->first()->getTotalCostCents());
    }

    public function testPurchaseQuantityMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PurchaseLine(new Ingredient('Flour', Unit::GRAM), 0, 450);
    }

    public function testInactiveSupplierCannotBeUsed(): void
    {
        $supplier = new Supplier('Closed supplier');
        $supplier->deactivate();

        $this->expectException(InvalidArgumentException::class);
        new Purchase($supplier);
    }

    public function testPurchaseCanOnlyBeReceivedOnceAndMustHaveLines(): void
    {
        $purchase = new Purchase(new Supplier('Local Market'));
        $this->expectException(DomainException::class);
        $purchase->markReceived();

        self::assertSame(PurchaseStatus::DRAFT, $purchase->getStatus());
    }

    public function testReceivedPurchaseCannotBeChanged(): void
    {
        $purchase = new Purchase(new Supplier('Local Market'));
        $purchase->addLine(new PurchaseLine(new Ingredient('Flour', Unit::GRAM), 1_000, 200));
        $purchase->markReceived();

        $this->expectException(DomainException::class);
        $purchase->addLine(new PurchaseLine(new Ingredient('Rice', Unit::GRAM), 1_000, 200));
    }
}
