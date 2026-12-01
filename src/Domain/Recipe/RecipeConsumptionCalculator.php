<?php

namespace App\Domain\Recipe;

use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeComponent;
use OverflowException;

final class RecipeConsumptionCalculator
{
    /**
     * @return array<string, array{ingredient: Ingredient, quantityMilli: int}>
     */
    public function forDishPortions(Dish $dish, int $portions): array
    {
        if (!$dish->isActive()) {
            throw new \DomainException('Inactive dishes cannot be ordered.');
        }
        if ($portions <= 0 || $portions > intdiv(PHP_INT_MAX, 1000)) {
            throw new \InvalidArgumentException('Dish portions must be a positive supported quantity.');
        }

        return $this->expand($dish->getRecipe(), $portions * 1000, []);
    }

    /**
     * @param array<int, true> $activeRecipes
     * @return array<string, array{ingredient: Ingredient, quantityMilli: int}>
     */
    private function expand(Recipe $recipe, int $requestedOutputMilli, array $activeRecipes): array
    {
        $recipeKey = spl_object_id($recipe);
        if (isset($activeRecipes[$recipeKey])) {
            throw new \DomainException('Recipe preparations cannot contain a cycle.');
        }
        if ($requestedOutputMilli <= 0) {
            throw new \InvalidArgumentException('Requested recipe output must be positive.');
        }

        $activeRecipes[$recipeKey] = true;
        $consumption = [];

        foreach ($recipe->getComponents() as $component) {
            $quantity = $this->multiplyDivideCeiling(
                $component->getQuantityMilli(),
                $requestedOutputMilli,
                $recipe->getYieldMilli(),
            );

            $ingredient = $component->getIngredient();
            if ($ingredient !== null) {
                $this->addIngredientQuantity($consumption, $ingredient, $quantity);
                continue;
            }

            $preparation = $component->getPreparation();
            if ($preparation === null || !$preparation->isActive()) {
                throw new \DomainException('Recipe references an unavailable preparation.');
            }

            foreach ($this->expand($preparation->getRecipe(), $quantity, $activeRecipes) as $key => $entry) {
                $this->addIngredientQuantity($consumption, $entry['ingredient'], $entry['quantityMilli']);
            }
        }

        return $consumption;
    }

    /** @param array<string, array{ingredient: Ingredient, quantityMilli: int}> $consumption */
    private function addIngredientQuantity(array &$consumption, Ingredient $ingredient, int $quantityMilli): void
    {
        if (!$ingredient->isActive()) {
            throw new \DomainException(sprintf('Ingredient "%s" is inactive.', $ingredient->getName()));
        }

        $key = $ingredient->getId() === null
            ? 'object:'.spl_object_id($ingredient)
            : (string) $ingredient->getId();
        $current = $consumption[$key]['quantityMilli'] ?? 0;
        if ($current > PHP_INT_MAX - $quantityMilli) {
            throw new OverflowException('Combined recipe quantity is too large.');
        }

        $consumption[$key] = [
            'ingredient' => $ingredient,
            'quantityMilli' => $current + $quantityMilli,
        ];
    }

    private function multiplyDivideCeiling(int $left, int $right, int $divisor): int
    {
        if ($left <= 0 || $right <= 0 || $divisor <= 0 || $left > intdiv(PHP_INT_MAX, $right)) {
            throw new OverflowException('Recipe quantity calculation exceeds the supported range.');
        }

        $product = $left * $right;
        $quotient = intdiv($product, $divisor);

        return $product % $divisor === 0 ? $quotient : $quotient + 1;
    }
}
