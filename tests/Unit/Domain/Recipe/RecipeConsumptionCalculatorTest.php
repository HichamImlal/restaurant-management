<?php

namespace App\Tests\Unit\Domain\Recipe;

use App\Domain\Quantity\Unit;
use App\Domain\Recipe\RecipeConsumptionCalculator;
use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Preparation;
use App\Entity\Recipe;
use App\Entity\RecipeComponent;
use DomainException;
use PHPUnit\Framework\TestCase;
use OverflowException;

final class RecipeConsumptionCalculatorTest extends TestCase
{
    public function testScalesIngredientUsageByDishPortions(): void
    {
        $flour = new Ingredient('Flour', Unit::GRAM);
        $recipe = new Recipe('Bread batch', 4_000, Unit::PIECE);
        $recipe->addComponent(RecipeComponent::ingredient($flour, 600_000));
        $dish = new Dish('Bread', $recipe, 250);

        $consumption = (new RecipeConsumptionCalculator())->forDishPortions($dish, 2);

        self::assertSame(300_000, array_values($consumption)[0]['quantityMilli']);
    }

    public function testExpandsReusablePreparation(): void
    {
        $tomatoes = new Ingredient('Tomatoes', Unit::GRAM);
        $sauceRecipe = new Recipe('Sauce batch', 1_000_000, Unit::GRAM);
        $sauceRecipe->addComponent(RecipeComponent::ingredient($tomatoes, 500_000));
        $sauce = new Preparation('Tomato sauce', $sauceRecipe);

        $dishRecipe = new Recipe('Pasta batch', 4_000, Unit::PIECE);
        $dishRecipe->addComponent(RecipeComponent::preparation($sauce, 200_000));
        $dish = new Dish('Pasta', $dishRecipe, 1_200);

        $consumption = (new RecipeConsumptionCalculator())->forDishPortions($dish, 1);

        self::assertSame(25_000, array_values($consumption)[0]['quantityMilli']);
    }

    public function testRoundsIngredientRequirementsUp(): void
    {
        $salt = new Ingredient('Salt', Unit::GRAM);
        $recipe = new Recipe('Three portions', 3_000, Unit::PIECE);
        $recipe->addComponent(RecipeComponent::ingredient($salt, 2_000));
        $dish = new Dish('Soup', $recipe, 600);

        $consumption = (new RecipeConsumptionCalculator())->forDishPortions($dish, 1);

        self::assertSame(667, array_values($consumption)[0]['quantityMilli']);
    }

    public function testRejectsCyclesInReusablePreparations(): void
    {
        $recipeA = new Recipe('A', 1_000, Unit::GRAM);
        $recipeB = new Recipe('B', 1_000, Unit::GRAM);
        $prepA = new Preparation('Prep A', $recipeA);
        $prepB = new Preparation('Prep B', $recipeB);
        $recipeA->addComponent(RecipeComponent::preparation($prepB, 1_000));
        $recipeB->addComponent(RecipeComponent::preparation($prepA, 1_000));

        $dishRecipe = new Recipe('Dish batch', 1_000, Unit::PIECE);
        $dishRecipe->addComponent(RecipeComponent::preparation($prepA, 1_000));
        $dish = new Dish('Cyclic dish', $dishRecipe, 100);

        $this->expectException(DomainException::class);
        (new RecipeConsumptionCalculator())->forDishPortions($dish, 1);
    }

    public function testRejectsInactiveIngredient(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $ingredient->deactivate();
        $recipe = new Recipe('Bread batch', 1_000, Unit::PIECE);
        $recipe->addComponent(RecipeComponent::ingredient($ingredient, 1_000));
        $dish = new Dish('Bread', $recipe, 300);

        $this->expectException(DomainException::class);
        (new RecipeConsumptionCalculator())->forDishPortions($dish, 1);
    }

    public function testRejectsUnsupportedPortionCount(): void
    {
        $dish = new Dish('Bread', new Recipe('Bread batch', 1_000, Unit::PIECE), 300);

        $this->expectException(\InvalidArgumentException::class);
        (new RecipeConsumptionCalculator())->forDishPortions($dish, PHP_INT_MAX);
    }

    public function testRejectsArithmeticOverflow(): void
    {
        $ingredient = new Ingredient('Flour', Unit::GRAM);
        $recipe = new Recipe('Large batch', PHP_INT_MAX, Unit::PIECE);
        $recipe->addComponent(RecipeComponent::ingredient($ingredient, PHP_INT_MAX));
        $dish = new Dish('Large dish', $recipe, 300);

        $this->expectException(OverflowException::class);
        (new RecipeConsumptionCalculator())->forDishPortions($dish, 2);
    }
}
