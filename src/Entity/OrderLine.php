<?php

namespace App\Entity;

use App\Domain\Order\OrderLineStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_line')]
class OrderLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: RestaurantOrder::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?RestaurantOrder $order = null;

    #[ORM\ManyToOne(targetEntity: Dish::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Dish $dish;

    #[ORM\ManyToOne(targetEntity: Menu::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Menu $menu;

    #[ORM\Column(length: 160)]
    private string $itemNameSnapshot;

    #[ORM\Column(type: 'bigint')]
    private string $unitPriceCents;

    #[ORM\Column(type: 'smallint')]
    private int $quantity;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $ingredientCostSnapshotCents = null;

    #[ORM\Column(enumType: OrderLineStatus::class, length: 16)]
    private OrderLineStatus $status = OrderLineStatus::WAITING;

    /** @var Collection<int, OrderSelection> */
    #[ORM\OneToMany(mappedBy: 'orderLine', targetEntity: OrderSelection::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $selections;

    private function __construct(?Dish $dish, ?Menu $menu, int $quantity)
    {
        if (($dish === null) === ($menu === null)) {
            throw new \InvalidArgumentException('An order line must reference exactly one dish or menu.');
        }
        if ($quantity < 1 || $quantity > 100) {
            throw new \InvalidArgumentException('Order quantity must be between 1 and 100.');
        }

        $this->dish = $dish;
        $this->menu = $menu;
        $this->quantity = $quantity;
        $this->itemNameSnapshot = $dish?->getName() ?? $menu->getName();
        $this->unitPriceCents = (string) ($dish?->getPriceCents() ?? $menu->getPriceCents());
        $this->selections = new ArrayCollection();
    }

    public static function forDish(Dish $dish, int $quantity = 1): self
    {
        if (!$dish->isActive()) {
            throw new \InvalidArgumentException('Inactive dishes cannot be ordered.');
        }
        return new self($dish, null, $quantity);
    }

    public static function forMenu(Menu $menu, int $quantity = 1): self
    {
        if (!$menu->isActive()) {
            throw new \InvalidArgumentException('Inactive menus cannot be ordered.');
        }
        return new self(null, $menu, $quantity);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function attachTo(RestaurantOrder $order): void
    {
        if ($this->order !== null && $this->order !== $order) {
            throw new \LogicException('An order line cannot be moved to another order.');
        }
        $this->order = $order;
    }

    public function getOrder(): ?RestaurantOrder
    {
        return $this->order;
    }

    public function getDish(): ?Dish
    {
        return $this->dish;
    }

    public function getMenu(): ?Menu
    {
        return $this->menu;
    }

    public function getItemNameSnapshot(): string
    {
        return $this->itemNameSnapshot;
    }

    public function getUnitPriceCents(): int
    {
        return (int) $this->unitPriceCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getStatus(): OrderLineStatus
    {
        return $this->status;
    }

    public function getIngredientCostSnapshotCents(): ?int
    {
        return $this->ingredientCostSnapshotCents === null ? null : (int) $this->ingredientCostSnapshotCents;
    }

    /** @return Collection<int, OrderSelection> */
    public function getSelections(): Collection
    {
        return $this->selections;
    }

    public function addSelection(OrderSelection $selection): void
    {
        if ($this->menu === null || $selection->getChoice()->getMenu() !== $this->menu) {
            throw new \DomainException('A menu selection must belong to the menu on this order line.');
        }
        if (!$this->selections->contains($selection)) {
            if ($this->getUnitPriceCents() > PHP_INT_MAX - $selection->getSurchargeSnapshotCents()) {
                throw new \OverflowException('Menu price exceeds the supported range.');
            }
            $price = $this->getUnitPriceCents() + $selection->getSurchargeSnapshotCents();
            $selection->attachTo($this);
            $this->selections->add($selection);
            $this->unitPriceCents = (string) $price;
        }
    }

    public function startPreparation(): void
    {
        $this->transition(OrderLineStatus::WAITING, OrderLineStatus::PREPARING);
    }

    public function markReady(): void
    {
        $this->transition(OrderLineStatus::PREPARING, OrderLineStatus::READY);
    }

    public function markServed(int $ingredientCostCents): void
    {
        if ($ingredientCostCents < 0) {
            throw new \InvalidArgumentException('Ingredient cost snapshot cannot be negative.');
        }
        $this->transition(OrderLineStatus::READY, OrderLineStatus::SERVED);
        $this->ingredientCostSnapshotCents = (string) $ingredientCostCents;
    }

    public function cancel(): void
    {
        if (in_array($this->status, [OrderLineStatus::SERVED, OrderLineStatus::CANCELLED], true)) {
            throw new \DomainException('A served or cancelled order line cannot be cancelled.');
        }
        $this->status = OrderLineStatus::CANCELLED;
    }

    private function transition(OrderLineStatus $from, OrderLineStatus $to): void
    {
        if ($this->status !== $from) {
            throw new \DomainException(sprintf('Cannot move order line from %s to %s.', $this->status->value, $to->value));
        }
        $this->status = $to;
    }
}
