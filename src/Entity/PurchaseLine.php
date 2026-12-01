<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'purchase_line')]
class PurchaseLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Purchase::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Purchase $purchase = null;

    #[ORM\ManyToOne(targetEntity: Ingredient::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Ingredient $ingredient;

    #[ORM\Column(type: 'bigint')]
    private string $quantityMilli;

    #[ORM\Column(type: 'bigint')]
    private string $totalCostCents;

    public function __construct(Ingredient $ingredient, int $quantityMilli, int $totalCostCents)
    {
        if (!$ingredient->isActive()) {
            throw new \InvalidArgumentException('Inactive ingredients cannot be purchased.');
        }
        if ($quantityMilli <= 0 || $totalCostCents < 0) {
            throw new \InvalidArgumentException('Purchase quantity must be positive and cost cannot be negative.');
        }
        $this->ingredient = $ingredient;
        $this->quantityMilli = (string) $quantityMilli;
        $this->totalCostCents = (string) $totalCostCents;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function attachTo(Purchase $purchase): void
    {
        if ($this->purchase !== null && $this->purchase !== $purchase) {
            throw new \LogicException('A purchase line cannot be moved to another purchase.');
        }
        $this->purchase = $purchase;
    }

    public function getPurchase(): ?Purchase
    {
        return $this->purchase;
    }

    public function getIngredient(): Ingredient
    {
        return $this->ingredient;
    }

    public function getQuantityMilli(): int
    {
        return (int) $this->quantityMilli;
    }

    public function getTotalCostCents(): int
    {
        return (int) $this->totalCostCents;
    }
}
