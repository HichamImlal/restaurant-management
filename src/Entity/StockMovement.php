<?php

namespace App\Entity;

use App\Domain\Inventory\StockMovementType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'stock_movement')]
#[ORM\Index(name: 'idx_stock_movement_ingredient_date', columns: ['ingredient_id', 'moved_at'])]
class StockMovement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Ingredient::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Ingredient $ingredient;

    #[ORM\Column(type: 'bigint')]
    private string $deltaMilli;

    #[ORM\Column(name: 'movement_type', enumType: StockMovementType::class, length: 16)]
    private StockMovementType $type;

    #[ORM\Column(length: 255)]
    private string $reason;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $sourceReference;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $movedAt;

    public function __construct(
        Ingredient $ingredient,
        int $deltaMilli,
        StockMovementType $type,
        string $reason,
        ?string $sourceReference = null,
    ) {
        if ($deltaMilli === 0 || $deltaMilli === PHP_INT_MIN || trim($reason) === '') {
            throw new \InvalidArgumentException('A stock movement needs a non-zero quantity and a reason.');
        }
        if ($type === StockMovementType::PURCHASE && $deltaMilli < 0) {
            throw new \InvalidArgumentException('A purchase movement must increase stock.');
        }
        if (in_array($type, [StockMovementType::CONSUMPTION, StockMovementType::WASTE], true) && $deltaMilli > 0) {
            throw new \InvalidArgumentException('Consumption and waste movements must decrease stock.');
        }
        if ($sourceReference !== null && strlen($sourceReference) > 64) {
            throw new \InvalidArgumentException('Stock movement reference is too long.');
        }

        $this->ingredient = $ingredient;
        $this->deltaMilli = (string) $deltaMilli;
        $this->type = $type;
        $this->reason = trim($reason);
        $this->sourceReference = $sourceReference;
        $this->movedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIngredient(): Ingredient
    {
        return $this->ingredient;
    }

    public function getDeltaMilli(): int
    {
        return (int) $this->deltaMilli;
    }

    public function getType(): StockMovementType
    {
        return $this->type;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getSourceReference(): ?string
    {
        return $this->sourceReference;
    }

    public function getMovedAt(): \DateTimeImmutable
    {
        return $this->movedAt;
    }
}
