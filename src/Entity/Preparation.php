<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'preparation')]
class Preparation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160, unique: true)]
    private string $name;

    #[ORM\OneToOne(targetEntity: Recipe::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')]
    private Recipe $recipe;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(string $name, Recipe $recipe)
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 160) {
            throw new \InvalidArgumentException('Preparation name must contain between 1 and 160 bytes.');
        }
        $this->name = $name;
        $this->recipe = $recipe;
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

    public function isActive(): bool
    {
        return $this->active;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }
}
