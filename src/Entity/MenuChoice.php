<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'menu_choice')]
#[ORM\UniqueConstraint(name: 'uniq_menu_choice_dish', columns: ['section_id', 'dish_id'])]
class MenuChoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MenuSection::class, inversedBy: 'choices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?MenuSection $section = null;

    #[ORM\ManyToOne(targetEntity: Dish::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Dish $dish;

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private string $surchargeCents = '0';

    public function __construct(Dish $dish, int $surchargeCents = 0)
    {
        if ($surchargeCents < 0) {
            throw new \InvalidArgumentException('Menu choice surcharge cannot be negative.');
        }
        $this->dish = $dish;
        $this->surchargeCents = (string) $surchargeCents;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function attachTo(MenuSection $section): void
    {
        if ($this->section !== null && $this->section !== $section) {
            throw new \LogicException('A menu choice cannot be moved to another section.');
        }
        $this->section = $section;
    }

    public function getSection(): ?MenuSection
    {
        return $this->section;
    }

    public function getMenu(): ?Menu
    {
        return $this->section?->getMenu();
    }

    public function getDish(): Dish
    {
        return $this->dish;
    }

    public function getSurchargeCents(): int
    {
        return (int) $this->surchargeCents;
    }
}
