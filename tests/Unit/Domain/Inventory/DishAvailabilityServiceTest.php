<?php

namespace App\Tests\Unit\Domain\Inventory;

use App\Domain\Inventory\DishAvailabilityService;
use App\Domain\Quantity\Unit;
use App\Domain\Recipe\RecipeConsumptionCalculator;
use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeComponent;
use PHPUnit\Framework\TestCase;

final class DishAvailabilityServiceTest extends TestCase
{
    public function testDishIsAvailableWhenAllIngredientsCoverTheRecipe(): void
    {
        [$dish, $flour] = $this->dishWithFlour();
        $flour->applyStockBalance(20_000);

        self::assertTrue($this->service()->check($dish)->available);
    }

    public function testReportsIngredientShortage(): void
    {
        [$dish, $flour] = $this->dishWithFlour();
        $flour->applyStockBalance(9_000);

        $result = $this->service()->check($dish);

        self::assertFalse($result->available);
        self::assertSame(['Flour' => ['requiredMilli' => 10_000, 'availableMilli' => 9_000]], $result->shortages);
    }

    private function service(): DishAvailabilityService
    {
        return new DishAvailabilityService(new RecipeConsumptionCalculator());
    }

    /** @return array{Dish, Ingredient} */
    private function dishWithFlour(): array
    {
        $flour = new Ingredient('Flour', Unit::GRAM);
        $recipe = new Recipe('Bread batch', 1_000, Unit::PIECE);
        $recipe->addComponent(RecipeComponent::ingredient($flour, 10_000));

        return [new Dish('Bread', $recipe, 300), $flour];
    }
}
