<?php

namespace App\Domain\Inventory;

use App\Domain\Recipe\RecipeConsumptionCalculator;
use App\Entity\Dish;

final class DishAvailabilityService
{
    public function __construct(private readonly RecipeConsumptionCalculator $calculator)
    {
    }

    public function check(Dish $dish, int $portions = 1): AvailabilityResult
    {
        try {
            $requirements = $this->calculator->forDishPortions($dish, $portions);
        } catch (\DomainException $exception) {
            return new AvailabilityResult(false, [], $exception->getMessage());
        }

        $shortages = [];
        foreach ($requirements as $entry) {
            $available = $entry['ingredient']->getAvailableMilli();
            if ($available < $entry['quantityMilli']) {
                $shortages[$entry['ingredient']->getName()] = [
                    'requiredMilli' => $entry['quantityMilli'],
                    'availableMilli' => $available,
                ];
            }
        }

        return new AvailabilityResult($shortages === [], $shortages);
    }
}
