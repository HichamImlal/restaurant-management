<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'recipe_component')]
class RecipeComponent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Recipe::class, inversedBy: 'components')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Recipe $recipe = null;

    #[ORM\ManyToOne(targetEntity: Ingredient::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Ingredient $ingredient;

    #[ORM\ManyToOne(targetEntity: Preparation::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Preparation $preparation;

    #[ORM\Column(type: 'bigint')]
    private string $quantityMilli;

    private function __construct(?Ingredient $ingredient, ?Preparation $preparation, int $quantityMilli)
    {
        if (($ingredient === null) === ($preparation === null)) {
            throw new \InvalidArgumentException('A recipe component must reference exactly one ingredient or preparation.');
        }
        if ($quantityMilli <= 0) {
            throw new \InvalidArgumentException('Recipe component quantity must be positive.');
        }
        $this->ingredient = $ingredient;
        $this->preparation = $preparation;
        $this->quantityMilli = (string) $quantityMilli;
    }

    public static function ingredient(Ingredient $ingredient, int $quantityMilli): self
    {
        return new self($ingredient, null, $quantityMilli);
    }

    public static function preparation(Preparation $preparation, int $quantityMilli): self
    {
        return new self(null, $preparation, $quantityMilli);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function attachTo(Recipe $recipe): void
    {
        if ($this->recipe !== null && $this->recipe !== $recipe) {
            throw new \LogicException('A recipe component cannot be moved to another recipe.');
        }
        $this->recipe = $recipe;
    }

    public function getRecipe(): ?Recipe
    {
        return $this->recipe;
    }

    public function getIngredient(): ?Ingredient
    {
        return $this->ingredient;
    }

    public function getPreparation(): ?Preparation
    {
        return $this->preparation;
    }

    public function getQuantityMilli(): int
    {
        return (int) $this->quantityMilli;
    }
}
