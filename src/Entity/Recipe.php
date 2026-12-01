<?php

namespace App\Entity;

use App\Domain\Quantity\Unit;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'recipe')]
class Recipe
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160)]
    private string $name;

    #[ORM\Column(type: 'bigint')]
    private string $yieldMilli;

    #[ORM\Column(enumType: Unit::class, length: 10)]
    private Unit $yieldUnit;

    /** @var Collection<int, RecipeComponent> */
    #[ORM\OneToMany(mappedBy: 'recipe', targetEntity: RecipeComponent::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $components;

    public function __construct(string $name, int $yieldMilli, Unit $yieldUnit)
    {
        $this->rename($name);
        if ($yieldMilli <= 0 || $yieldUnit !== $yieldUnit->baseUnit()) {
            throw new \InvalidArgumentException('Recipe yield must be positive and use a canonical unit.');
        }
        $this->yieldMilli = (string) $yieldMilli;
        $this->yieldUnit = $yieldUnit;
        $this->components = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 160) {
            throw new \InvalidArgumentException('Recipe name must contain between 1 and 160 bytes.');
        }
        $this->name = $name;
    }

    public function getYieldMilli(): int
    {
        return (int) $this->yieldMilli;
    }

    public function getYieldUnit(): Unit
    {
        return $this->yieldUnit;
    }

    public function addComponent(RecipeComponent $component): void
    {
        if (!$this->components->contains($component)) {
            $component->attachTo($this);
            $this->components->add($component);
        }
    }

    /** @return Collection<int, RecipeComponent> */
    public function getComponents(): Collection
    {
        return $this->components;
    }
}
