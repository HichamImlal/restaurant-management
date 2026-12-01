<?php

namespace App\Entity;

use App\Domain\Inventory\ReservationStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'stock_reservation')]
#[ORM\UniqueConstraint(name: 'uniq_reservation_line_ingredient', columns: ['order_line_id', 'ingredient_id'])]
class StockReservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: OrderLine::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private OrderLine $orderLine;

    #[ORM\ManyToOne(targetEntity: Ingredient::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Ingredient $ingredient;

    #[ORM\Column(type: 'bigint')]
    private string $quantityMilli;

    #[ORM\Column(enumType: ReservationStatus::class, length: 16)]
    private ReservationStatus $status = ReservationStatus::RESERVED;

    public function __construct(OrderLine $orderLine, Ingredient $ingredient, int $quantityMilli)
    {
        if ($quantityMilli <= 0) {
            throw new \InvalidArgumentException('Reservation quantity must be positive.');
        }
        $this->orderLine = $orderLine;
        $this->ingredient = $ingredient;
        $this->quantityMilli = (string) $quantityMilli;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrderLine(): OrderLine
    {
        return $this->orderLine;
    }

    public function getIngredient(): Ingredient
    {
        return $this->ingredient;
    }

    public function getQuantityMilli(): int
    {
        return (int) $this->quantityMilli;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function markConsumed(): void
    {
        $this->transition(ReservationStatus::CONSUMED);
    }

    public function release(): void
    {
        $this->transition(ReservationStatus::RELEASED);
    }

    private function transition(ReservationStatus $newStatus): void
    {
        if ($this->status !== ReservationStatus::RESERVED) {
            throw new \DomainException('Only active stock reservations can be completed or released.');
        }
        $this->status = $newStatus;
    }
}
