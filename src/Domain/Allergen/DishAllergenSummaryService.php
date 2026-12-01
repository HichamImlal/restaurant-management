<?php

namespace App\Domain\Allergen;

use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Recipe;

final class DishAllergenSummaryService
{
    public function forDish(Dish $dish): AllergenSummary
    {
        $state = ['seen' => false, 'unknown' => false, 'conflict' => false, 'allergens' => []];
        $this->visitRecipe($dish->getRecipe(), [], $state);
        $allergens = array_keys($state['allergens']);
        sort($allergens);

        if ($state['conflict']) {
            return new AllergenSummary(AllergenSummaryStatus::CONFLICT, $allergens);
        }
        if ($state['unknown'] || !$state['seen']) {
            return new AllergenSummary(AllergenSummaryStatus::UNKNOWN, $allergens);
        }

        return new AllergenSummary(AllergenSummaryStatus::VERIFIED, $allergens);
    }

    /**
     * @param array<int, true> $activeRecipes
     * @param array{seen: bool, unknown: bool, conflict: bool, allergens: array<string, true>} $state
     */
    private function visitRecipe(Recipe $recipe, array $activeRecipes, array &$state): void
    {
        $key = spl_object_id($recipe);
        if (isset($activeRecipes[$key])) {
            $state['conflict'] = true;
            return;
        }
        $activeRecipes[$key] = true;

        foreach ($recipe->getComponents() as $component) {
            $ingredient = $component->getIngredient();
            if ($ingredient !== null) {
                $this->includeIngredient($ingredient, $state);
                continue;
            }

            $preparation = $component->getPreparation();
            if ($preparation === null || !$preparation->isActive()) {
                $state['unknown'] = true;
                continue;
            }
            $this->visitRecipe($preparation->getRecipe(), $activeRecipes, $state);
        }
    }

    /** @param array{seen: bool, unknown: bool, conflict: bool, allergens: array<string, true>} $state */
    private function includeIngredient(Ingredient $ingredient, array &$state): void
    {
        $state['seen'] = true;
        if ($ingredient->getAllergenReviewStatus() === AllergenReviewStatus::CONFLICT) {
            $state['conflict'] = true;
            return;
        }
        if (!$ingredient->hasVerifiedAllergenData()) {
            $state['unknown'] = true;
            return;
        }
        foreach ($ingredient->getVerifiedAllergens() ?? [] as $allergen) {
            $state['allergens'][strtolower($allergen)] = true;
        }
    }
}
