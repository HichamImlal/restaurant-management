<?php

namespace App\Tests\Unit\Domain\Menu;

use App\Domain\Menu\MenuSelectionPolicy;
use App\Domain\Quantity\Unit;
use App\Entity\Dish;
use App\Entity\Menu;
use App\Entity\MenuChoice;
use App\Entity\MenuSection;
use App\Entity\Recipe;
use DomainException;
use PHPUnit\Framework\TestCase;

final class MenuSelectionPolicyTest extends TestCase
{
    public function testAcceptsSelectionWithinSectionLimits(): void
    {
        [$menu, $choices] = $this->menuWithSection(1, 2);

        $this->expectNotToPerformAssertions();
        (new MenuSelectionPolicy())->assertValid($menu, [$choices[0]]);
    }

    public function testRequiresMinimumSelections(): void
    {
        [$menu] = $this->menuWithSection(1, 2);

        $this->expectException(DomainException::class);
        (new MenuSelectionPolicy())->assertValid($menu, []);
    }

    public function testRejectsTooManySelections(): void
    {
        [$menu, $choices] = $this->menuWithSection(1, 1, 2);

        $this->expectException(DomainException::class);
        (new MenuSelectionPolicy())->assertValid($menu, $choices);
    }

    public function testRejectsChoiceFromAnotherMenu(): void
    {
        [$menu] = $this->menuWithSection(1, 1);
        [$otherMenu, $otherChoices] = $this->menuWithSection(1, 1);

        $this->expectException(DomainException::class);
        (new MenuSelectionPolicy())->assertValid($menu, [$otherChoices[0]]);
    }

    public function testRejectsInactiveDish(): void
    {
        [$menu, $choices, $dishes] = $this->menuWithSection(1, 1);
        $dishes[0]->deactivate();

        $this->expectException(DomainException::class);
        (new MenuSelectionPolicy())->assertValid($menu, [$choices[0]]);
    }

    /** @return array{Menu, list<MenuChoice>, list<Dish>} */
    private function menuWithSection(int $minimum, int $maximum, int $choiceCount = 1): array
    {
        $menu = new Menu('Lunch', 1_500);
        $section = new MenuSection('Main', $minimum, $maximum);
        $menu->addSection($section);
        $choices = [];
        $dishes = [];

        for ($i = 1; $i <= $choiceCount; ++$i) {
            $recipe = new Recipe('Recipe '.$i, 1_000, Unit::PIECE);
            $dish = new Dish('Dish '.$i, $recipe, 1_000);
            $choice = new MenuChoice($dish);
            $section->addChoice($choice);
            $choices[] = $choice;
            $dishes[] = $dish;
        }

        return [$menu, $choices, $dishes];
    }
}
