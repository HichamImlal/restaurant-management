<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'menu_section')]
class MenuSection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Menu::class, inversedBy: 'sections')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Menu $menu = null;

    #[ORM\Column(length: 100)]
    private string $name;

    #[ORM\Column(type: 'smallint')]
    private int $minimumChoices;

    #[ORM\Column(type: 'smallint')]
    private int $maximumChoices;

    #[ORM\Column(name: 'sort_order', type: 'smallint')]
    private int $position;

    /** @var Collection<int, MenuChoice> */
    #[ORM\OneToMany(mappedBy: 'section', targetEntity: MenuChoice::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $choices;

    public function __construct(string $name, int $minimumChoices, int $maximumChoices, int $position = 0)
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 100) {
            throw new \InvalidArgumentException('Menu section name must contain between 1 and 100 bytes.');
        }
        if ($minimumChoices < 0 || $maximumChoices < 1 || $minimumChoices > $maximumChoices || $position < 0) {
            throw new \InvalidArgumentException('Menu section selection limits or position are invalid.');
        }
        $this->name = $name;
        $this->minimumChoices = $minimumChoices;
        $this->maximumChoices = $maximumChoices;
        $this->position = $position;
        $this->choices = new ArrayCollection();
    }

    public function attachTo(Menu $menu): void
    {
        if ($this->menu !== null && $this->menu !== $menu) {
            throw new \LogicException('A menu section cannot be moved to another menu.');
        }
        $this->menu = $menu;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMenu(): ?Menu
    {
        return $this->menu;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMinimumChoices(): int
    {
        return $this->minimumChoices;
    }

    public function getMaximumChoices(): int
    {
        return $this->maximumChoices;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function addChoice(MenuChoice $choice): void
    {
        if (!$this->choices->contains($choice)) {
            $choice->attachTo($this);
            $this->choices->add($choice);
        }
    }

    /** @return Collection<int, MenuChoice> */
    public function getChoices(): Collection
    {
        return $this->choices;
    }
}
