<?php

namespace App\Domain\Menu;

use App\Entity\Menu;
use App\Entity\MenuChoice;

final class MenuSelectionPolicy
{
    /** @param list<MenuChoice> $choices */
    public function assertValid(Menu $menu, array $choices): void
    {
        if (!$menu->isActive()) {
            throw new \DomainException('Inactive menus cannot be ordered.');
        }

        $sections = [];
        foreach ($menu->getSections() as $section) {
            $sections[spl_object_id($section)] = ['section' => $section, 'count' => 0];
        }

        foreach ($choices as $choice) {
            if (!$choice instanceof MenuChoice || $choice->getMenu() !== $menu) {
                throw new \DomainException('Every selected dish must be an option in the ordered menu.');
            }
            if (!$choice->getDish()->isActive()) {
                throw new \DomainException('Inactive dishes cannot be selected for a menu.');
            }
            $section = $choice->getSection();
            if ($section === null || !isset($sections[spl_object_id($section)])) {
                throw new \DomainException('Selected dish does not belong to a menu section.');
            }
            ++$sections[spl_object_id($section)]['count'];
        }

        if ($sections === []) {
            throw new \DomainException('A menu must contain at least one section.');
        }

        foreach ($sections as $entry) {
            $section = $entry['section'];
            if ($entry['count'] < $section->getMinimumChoices() || $entry['count'] > $section->getMaximumChoices()) {
                throw new \DomainException(sprintf('Selection count for "%s" is outside the allowed range.', $section->getName()));
            }
        }
    }
}
