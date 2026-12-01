<?php

namespace App\Entity;

use App\Domain\Order\OrderStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'restaurant_order')]
class RestaurantOrder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $createdBy;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $tableNumber = null;

    #[ORM\Column(enumType: OrderStatus::class, length: 16)]
    private OrderStatus $status = OrderStatus::DRAFT;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, OrderLine> */
    #[ORM\OneToMany(mappedBy: 'order', targetEntity: OrderLine::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $lines;

    public function __construct(User $createdBy, ?int $tableNumber = null)
    {
        if (!$createdBy->isActive()) {
            throw new \InvalidArgumentException('Inactive staff cannot create orders.');
        }
        if (!$createdBy->canCreateOrders()) {
            throw new \InvalidArgumentException('Only servers and managers can create orders.');
        }
        if ($tableNumber !== null && $tableNumber < 1) {
            throw new \InvalidArgumentException('Table number must be positive.');
        }
        $this->createdBy = $createdBy;
        $this->tableNumber = $tableNumber;
        $this->createdAt = new \DateTimeImmutable();
        $this->lines = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedBy(): User
    {
        return $this->createdBy;
    }

    public function getTableNumber(): ?int
    {
        return $this->tableNumber;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function addLine(OrderLine $line): void
    {
        if ($this->status !== OrderStatus::DRAFT) {
            throw new \DomainException('Lines can only be added to a draft order.');
        }
        if (!$this->lines->contains($line)) {
            $line->attachTo($this);
            $this->lines->add($line);
        }
    }

    /** @return Collection<int, OrderLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function place(): void
    {
        if ($this->status !== OrderStatus::DRAFT || $this->lines->isEmpty()) {
            throw new \DomainException('Only non-empty draft orders can be sent to the kitchen.');
        }
        $this->status = OrderStatus::PLACED;
    }

    public function markServed(): void
    {
        if ($this->status !== OrderStatus::PLACED) {
            throw new \DomainException('Only a placed order can be completed.');
        }
        foreach ($this->lines as $line) {
            if (!in_array($line->getStatus(), [\App\Domain\Order\OrderLineStatus::SERVED, \App\Domain\Order\OrderLineStatus::CANCELLED], true)) {
                throw new \DomainException('Every order line must be served or cancelled before completing the order.');
            }
        }
        $this->status = OrderStatus::SERVED;
    }

    public function cancel(): void
    {
        if (!in_array($this->status, [OrderStatus::DRAFT, OrderStatus::PLACED], true)) {
            throw new \DomainException('This order cannot be cancelled.');
        }
        foreach ($this->lines as $line) {
            if ($line->getStatus() === \App\Domain\Order\OrderLineStatus::SERVED) {
                throw new \DomainException('An order with served items cannot be cancelled.');
            }
        }
        foreach ($this->lines as $line) {
            if ($line->getStatus() !== \App\Domain\Order\OrderLineStatus::CANCELLED) {
                $line->cancel();
            }
        }
        $this->status = OrderStatus::CANCELLED;
    }
}
