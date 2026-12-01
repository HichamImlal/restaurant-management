<?php

namespace App\Tests\Unit\Domain\Allergen;

use App\Domain\Allergen\AllergenReviewStatus;
use App\Domain\Allergen\AllergenSummaryStatus;
use App\Domain\Allergen\DishAllergenSummaryService;
use App\Domain\Quantity\Unit;
use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeComponent;
use PHPUnit\Framework\TestCase;

final class DishAllergenSummaryServiceTest extends TestCase
{
    public function testCombinesAllergensFromEveryVerifiedIngredient(): void
    {
        $milk = new Ingredient('Milk', Unit::MILLILITRE);
        $milk->reviewAllergens(['en:milk'], 'Supplier label', AllergenReviewStatus::VERIFIED);
        $flour = new Ingredient('Flour', Unit::GRAM);
        $flour->reviewAllergens(['en:gluten'], 'Supplier label', AllergenReviewStatus::VERIFIED);
        $dish = $this->dishWith([$milk, $flour]);

        $summary = (new DishAllergenSummaryService())->forDish($dish);

        self::assertSame(AllergenSummaryStatus::VERIFIED, $summary->status);
        self::assertSame(['en:gluten', 'en:milk'], $summary->allergens);
    }

    public function testMissingIngredientReviewMakesDishUnknown(): void
    {
        $milk = new Ingredient('Milk', Unit::MILLILITRE);
        $dish = $this->dishWith([$milk]);

        self::assertSame(AllergenSummaryStatus::UNKNOWN, (new DishAllergenSummaryService())->forDish($dish)->status);
    }

    public function testConflictingIngredientReviewMakesDishConflict(): void
    {
        $milk = new Ingredient('Milk', Unit::MILLILITRE);
        $milk->reviewAllergens(null, 'Conflicting package and API data', AllergenReviewStatus::CONFLICT);
        $dish = $this->dishWith([$milk]);

        self::assertSame(AllergenSummaryStatus::CONFLICT, (new DishAllergenSummaryService())->forDish($dish)->status);
    }

    public function testExplicitlyVerifiedNoAllergensIsDifferentFromUnknown(): void
    {
        $rice = new Ingredient('Rice', Unit::GRAM);
        $rice->reviewAllergens([], 'Supplier label', AllergenReviewStatus::VERIFIED);
        $dish = $this->dishWith([$rice]);

        $summary = (new DishAllergenSummaryService())->forDish($dish);

        self::assertSame(AllergenSummaryStatus::VERIFIED, $summary->status);
        self::assertSame([], $summary->allergens);
    }

    /** @param list<Ingredient> $ingredients */
    private function dishWith(array $ingredients): Dish
    {
        $recipe = new Recipe('Dish recipe', 1_000, Unit::PIECE);
        foreach ($ingredients as $ingredient) {
            $recipe->addComponent(RecipeComponent::ingredient($ingredient, 1_000));
        }
        return new Dish('Dish', $recipe, 500);
    }
}
