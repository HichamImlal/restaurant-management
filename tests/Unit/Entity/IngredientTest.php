<?php

namespace App\Tests\Unit\Entity;

use App\Domain\Allergen\AllergenReviewStatus;
use App\Domain\Inventory\InsufficientStock;
use App\Domain\Quantity\Unit;
use App\Entity\Ingredient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class IngredientTest extends TestCase
{
    public function testStoresTrimmedNameAndCanonicalUnit(): void
    {
        $ingredient = new Ingredient('  Tomato  ', Unit::GRAM, 500_000);

        self::assertSame('Tomato', $ingredient->getName());
        self::assertSame(Unit::GRAM, $ingredient->getBaseUnit());
        self::assertSame(500_000, $ingredient->getReorderThresholdMilli());
    }

    public function testRejectsBlankName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Ingredient(" \t", Unit::GRAM);
    }

    public function testRejectsNonCanonicalBaseUnit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Ingredient('Flour', Unit::KILOGRAM);
    }

    public function testBarcodeMustContainEightToFourteenDigits(): void
    {
        $ingredient = new Ingredient('Milk', Unit::MILLILITRE);
        $ingredient->setBarcode('12345678');
        self::assertSame('12345678', $ingredient->getBarcode());

        $this->expectException(InvalidArgumentException::class);
        $ingredient->setBarcode('not-a-barcode');
    }

    public function testAllergensAreUnknownUntilExplicitlyReviewed(): void
    {
        $ingredient = new Ingredient('Almonds', Unit::GRAM);

        self::assertSame(AllergenReviewStatus::UNKNOWN, $ingredient->getAllergenReviewStatus());
        self::assertFalse($ingredient->hasVerifiedAllergenData());
        self::assertNull($ingredient->getVerifiedAllergens());
    }

    public function testVerifiedEmptyAllergenListMeansReviewedWithNoDeclaredAllergens(): void
    {
        $ingredient = new Ingredient('Rice', Unit::GRAM);
        $ingredient->reviewAllergens([], 'Supplier label, checked 2026-12-01', AllergenReviewStatus::VERIFIED);

        self::assertSame([], $ingredient->getVerifiedAllergens());
        self::assertTrue($ingredient->hasVerifiedAllergenData());
    }

    public function testVerifiedReviewRequiresAnExplicitList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Ingredient('Rice', Unit::GRAM))->reviewAllergens(null, 'Label', AllergenReviewStatus::VERIFIED);
    }

    public function testAllergenCodesMustBeNonEmptyStrings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Ingredient('Rice', Unit::GRAM))->reviewAllergens(['  '], 'Label', AllergenReviewStatus::VERIFIED);
    }

    public function testConflictNeverCountsAsVerified(): void
    {
        $ingredient = new Ingredient('Chocolate', Unit::GRAM);
        $ingredient->reviewAllergens(null, 'Conflicting package and API data', AllergenReviewStatus::CONFLICT);

        self::assertSame(AllergenReviewStatus::CONFLICT, $ingredient->getAllergenReviewStatus());
        self::assertFalse($ingredient->hasVerifiedAllergenData());
    }

    public function testReservationsReduceAvailableStock(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $ingredient->applyStockBalance(10_000);
        $ingredient->reserve(6_000);

        self::assertSame(4_000, $ingredient->getAvailableMilli());
        self::assertSame(6_000, $ingredient->getReservedMilli());
    }

    public function testCannotReserveMoreThanAvailable(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $ingredient->applyStockBalance(10_000);
        $ingredient->reserve(6_000);

        $this->expectException(InsufficientStock::class);
        $ingredient->reserve(5_000);
    }

    public function testReleasingReservationRestoresAvailability(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $ingredient->applyStockBalance(10_000);
        $ingredient->reserve(6_000);
        $ingredient->release(6_000);

        self::assertSame(10_000, $ingredient->getAvailableMilli());
    }

    public function testConsumingReservationReducesPhysicalStockAndReservedBalance(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $ingredient->applyStockBalance(10_000);
        $ingredient->reserve(6_000);
        $ingredient->consumeReserved(6_000);

        self::assertSame(4_000, $ingredient->getStockMilli());
        self::assertSame(0, $ingredient->getReservedMilli());
    }

    public function testPhysicalCountCannotReduceBelowReservations(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $ingredient->applyStockBalance(10_000);
        $ingredient->reserve(6_000);

        $this->expectException(\DomainException::class);
        $ingredient->applyStockBalance(5_000);
    }
}
