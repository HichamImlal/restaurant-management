<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_selection')]
class OrderSelection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: OrderLine::class, inversedBy: 'selections')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?OrderLine $orderLine = null;

    #[ORM\ManyToOne(targetEntity: MenuChoice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private MenuChoice $choice;

    #[ORM\Column(length: 160)]
    private string $dishNameSnapshot;

    #[ORM\Column(type: 'bigint')]
    private string $surchargeSnapshotCents;

    public function __construct(MenuChoice $choice)
    {
        $this->choice = $choice;
        $this->dishNameSnapshot = $choice->getDish()->getName();
        $this->surchargeSnapshotCents = (string) $choice->getSurchargeCents();
    }

    public function attachTo(OrderLine $orderLine): void
    {
        if ($this->orderLine !== null && $this->orderLine !== $orderLine) {
            throw new \LogicException('A menu selection cannot be moved to another order line.');
        }
        $this->orderLine = $orderLine;
    }

    public function getOrderLine(): ?OrderLine
    {
        return $this->orderLine;
    }

    public function getChoice(): MenuChoice
    {
        return $this->choice;
    }

    public function getDishNameSnapshot(): string
    {
        return $this->dishNameSnapshot;
    }

    public function getSurchargeSnapshotCents(): int
    {
        return (int) $this->surchargeSnapshotCents;
    }
}
