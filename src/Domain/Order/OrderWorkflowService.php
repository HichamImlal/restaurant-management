<?php

namespace App\Domain\Order;

use App\Domain\Inventory\InsufficientStock;
use App\Domain\Inventory\ReservationStatus;
use App\Domain\Inventory\StockMovementType;
use App\Domain\Menu\MenuSelectionPolicy;
use App\Domain\Recipe\RecipeConsumptionCalculator;
use App\Entity\Ingredient;
use App\Entity\OrderLine;
use App\Entity\OrderSelection;
use App\Entity\RestaurantOrder;
use App\Entity\StockMovement;
use App\Entity\StockReservation;
use App\Entity\User;
use App\Domain\Security\StaffRole;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;
use OverflowException;

final class OrderWorkflowService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RecipeConsumptionCalculator $recipeCalculator,
        private readonly MenuSelectionPolicy $menuSelectionPolicy,
    ) {
    }

    public function sendToKitchen(RestaurantOrder $order): void
    {
        $this->entityManager->wrapInTransaction(function () use ($order): void {
            $this->entityManager->persist($order);
            $this->entityManager->flush();
            $this->entityManager->lock($order, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($order);

            if ($order->getStatus() !== OrderStatus::DRAFT || $order->getLines()->isEmpty()) {
                throw new DomainException('Only non-empty draft orders can be sent to the kitchen.');
            }

            $requirementsByLine = [];
            $requirementsByIngredient = [];
            foreach ($order->getLines() as $line) {
                foreach ($this->requirementsForLine($line) as $ingredientId => $entry) {
                    $lineId = $line->getId();
                    if ($lineId === null) {
                        throw new DomainException('Order lines must be saved before stock is reserved.');
                    }
                    if ($entry['ingredient']->getId() === null) {
                        throw new DomainException('Every recipe ingredient must be saved before the order is sent to the kitchen.');
                    }
                    $requirementsByLine[$lineId][$ingredientId] = $entry;
                    $global = $requirementsByIngredient[$ingredientId] ?? ['ingredient' => $entry['ingredient'], 'quantityMilli' => 0];
                    $global['quantityMilli'] = $this->checkedAdd($global['quantityMilli'], $entry['quantityMilli']);
                    $requirementsByIngredient[$ingredientId] = $global;
                }
            }

            ksort($requirementsByIngredient, SORT_NUMERIC);
            foreach ($requirementsByIngredient as $entry) {
                $ingredient = $entry['ingredient'];
                $this->entityManager->lock($ingredient, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($ingredient);
                if ($ingredient->getAvailableMilli() < $entry['quantityMilli']) {
                    throw InsufficientStock::forIngredient(
                        $ingredient->getName(),
                        $ingredient->getAvailableMilli(),
                        $entry['quantityMilli'],
                    );
                }
                $ingredient->reserve($entry['quantityMilli']);
            }

            foreach ($requirementsByLine as $lineId => $requirements) {
                $line = $this->findLine($order, (int) $lineId);
                foreach ($requirements as $entry) {
                    $this->entityManager->persist(new StockReservation($line, $entry['ingredient'], $entry['quantityMilli']));
                }
            }

            $order->place();
        });
    }

    public function serveLine(OrderLine $line, int $ingredientCostSnapshotCents): void
    {
        if ($ingredientCostSnapshotCents < 0) {
            throw new \InvalidArgumentException('Ingredient cost snapshot cannot be negative.');
        }
        $order = $line->getOrder();
        if ($order === null || $order->getId() === null || $line->getId() === null) {
            throw new DomainException('Order line must belong to a saved order.');
        }

        $this->entityManager->wrapInTransaction(function () use ($line, $order, $ingredientCostSnapshotCents): void {
            $this->entityManager->lock($order, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($order);
            $this->entityManager->lock($line, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($line);

            if ($order->getStatus() !== OrderStatus::PLACED || $line->getStatus() !== OrderLineStatus::READY) {
                throw new DomainException('Only a ready line in a placed order can be served.');
            }

            $reservations = $this->reservationsForLine($line, ReservationStatus::RESERVED);
            usort($reservations, static fn (StockReservation $a, StockReservation $b): int => $a->getIngredient()->getId() <=> $b->getIngredient()->getId());
            foreach ($reservations as $reservation) {
                $ingredient = $reservation->getIngredient();
                $this->entityManager->lock($ingredient, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($ingredient);
                $this->entityManager->lock($reservation, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($reservation);
                if ($reservation->getStatus() !== ReservationStatus::RESERVED) {
                    throw new DomainException('Order line reservation is no longer active.');
                }

                $quantity = $reservation->getQuantityMilli();
                $ingredient->consumeReserved($quantity);
                $reservation->markConsumed();
                $this->entityManager->persist(new StockMovement(
                    $ingredient,
                    -$quantity,
                    StockMovementType::CONSUMPTION,
                    sprintf('Served order line %d', $line->getId()),
                    'order_line:'.$line->getId(),
                ));
            }

            $line->markServed($ingredientCostSnapshotCents);
            if ($this->allLinesComplete($order)) {
                $order->markServed();
            }
        });
    }

    public function startPreparation(OrderLine $line, User $actor): void
    {
        $this->transitionKitchenLine($line, $actor, static fn (OrderLine $orderLine) => $orderLine->startPreparation());
    }

    public function markReady(OrderLine $line, User $actor): void
    {
        $this->transitionKitchenLine($line, $actor, static fn (OrderLine $orderLine) => $orderLine->markReady());
    }

    public function cancelOrder(RestaurantOrder $order): void
    {
        if ($order->getId() === null) {
            throw new DomainException('Only saved orders can be cancelled.');
        }

        $this->entityManager->wrapInTransaction(function () use ($order): void {
            $this->entityManager->lock($order, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($order);
            foreach ($order->getLines() as $line) {
                if ($line->getStatus() === OrderLineStatus::SERVED) {
                    throw new DomainException('An order with served items cannot be cancelled.');
                }
            }

            $reservations = $this->reservationsForOrder($order, ReservationStatus::RESERVED);
            usort($reservations, static fn (StockReservation $a, StockReservation $b): int => $a->getIngredient()->getId() <=> $b->getIngredient()->getId());
            foreach ($reservations as $reservation) {
                $ingredient = $reservation->getIngredient();
                $this->entityManager->lock($ingredient, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($ingredient);
                $this->entityManager->lock($reservation, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($reservation);
                if ($reservation->getStatus() !== ReservationStatus::RESERVED) {
                    continue;
                }
                $ingredient->release($reservation->getQuantityMilli());
                $reservation->release();
            }

            $order->cancel();
        });
    }

    /** @return array<string, array{ingredient: Ingredient, quantityMilli: int}> */
    private function requirementsForLine(OrderLine $line): array
    {
        if ($line->getDish() !== null) {
            return $this->recipeCalculator->forDishPortions($line->getDish(), $line->getQuantity());
        }

        $menu = $line->getMenu();
        if ($menu === null) {
            throw new DomainException('Order line has no dish or menu.');
        }
        $choices = array_map(static fn (OrderSelection $selection) => $selection->getChoice(), $line->getSelections()->toArray());
        $this->menuSelectionPolicy->assertValid($menu, $choices);

        $requirements = [];
        foreach ($choices as $choice) {
            foreach ($this->recipeCalculator->forDishPortions($choice->getDish(), $line->getQuantity()) as $key => $entry) {
                $existing = $requirements[$key] ?? ['ingredient' => $entry['ingredient'], 'quantityMilli' => 0];
                $existing['quantityMilli'] = $this->checkedAdd($existing['quantityMilli'], $entry['quantityMilli']);
                $requirements[$key] = $existing;
            }
        }
        return $requirements;
    }

    private function findLine(RestaurantOrder $order, int $lineId): OrderLine
    {
        foreach ($order->getLines() as $line) {
            if ($line->getId() === $lineId) {
                return $line;
            }
        }
        throw new DomainException('Order line was not found in this order.');
    }

    /** @return list<StockReservation> */
    private function reservationsForLine(OrderLine $line, ReservationStatus $status): array
    {
        return $this->entityManager->createQuery(
            'SELECT reservation FROM App\\Entity\\StockReservation reservation WHERE reservation.orderLine = :line AND reservation.status = :status'
        )->setParameter('line', $line)
            ->setParameter('status', $status->value)
            ->getResult();
    }

    /** @return list<StockReservation> */
    private function reservationsForOrder(RestaurantOrder $order, ReservationStatus $status): array
    {
        return $this->entityManager->createQuery(
            'SELECT reservation FROM App\\Entity\\StockReservation reservation JOIN reservation.orderLine line WHERE line.order = :order AND reservation.status = :status'
        )->setParameter('order', $order)
            ->setParameter('status', $status->value)
            ->getResult();
    }

    private function allLinesComplete(RestaurantOrder $order): bool
    {
        foreach ($order->getLines() as $line) {
            if (!in_array($line->getStatus(), [OrderLineStatus::SERVED, OrderLineStatus::CANCELLED], true)) {
                return false;
            }
        }
        return true;
    }

    private function checkedAdd(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) {
            throw new OverflowException('Combined order ingredient quantity is too large.');
        }
        return $left + $right;
    }

    private function transitionKitchenLine(OrderLine $line, User $actor, callable $transition): void
    {
        if (!$actor->isActive() || (!$actor->hasStaffRole(StaffRole::KITCHEN) && !$actor->hasStaffRole(StaffRole::MANAGER))) {
            throw new DomainException('Only active kitchen staff or managers can update kitchen orders.');
        }
        $order = $line->getOrder();
        if ($order === null || $order->getId() === null || $line->getId() === null) {
            throw new DomainException('Order line must belong to a saved order.');
        }

        $this->entityManager->wrapInTransaction(function () use ($line, $order, $transition): void {
            $this->entityManager->lock($order, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($order);
            $this->entityManager->lock($line, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($line);
            if ($order->getStatus() !== OrderStatus::PLACED) {
                throw new DomainException('Only placed orders can be updated by the kitchen.');
            }
            $transition($line);
        });
    }
}
