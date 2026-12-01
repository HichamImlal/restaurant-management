<?php

namespace App\Entity;

use App\Domain\Quantity\Unit;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'dish')]
class Dish
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160, unique: true)]
    #[Assert\NotBlank]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\OneToOne(targetEntity: Recipe::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')]
    private Recipe $recipe;

    #[ORM\Column(type: 'bigint')]
    private string $priceCents;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(string $name, Recipe $recipe, int $priceCents)
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 160) {
            throw new \InvalidArgumentException('Dish name must contain between 1 and 160 bytes.');
        }
        if ($recipe->getYieldUnit() !== Unit::PIECE) {
            throw new \InvalidArgumentException('A dish recipe must yield portions measured in pieces.');
        }
        if ($priceCents < 0) {
            throw new \InvalidArgumentException('Dish price cannot be negative.');
        }
        $this->name = $name;
        $this->recipe = $recipe;
        $this->priceCents = (string) $priceCents;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRecipe(): Recipe
    {
        return $this->recipe;
    }

    public function getPriceCents(): int
    {
        return (int) $this->priceCents;
    }

    public function changePrice(int $priceCents): void
    {
        if ($priceCents < 0) {
            throw new \InvalidArgumentException('Dish price cannot be negative.');
        }
        $this->priceCents = (string) $priceCents;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $description = $description === null ? null : trim($description);
        $this->description = $description === '' ? null : $description;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }
}
