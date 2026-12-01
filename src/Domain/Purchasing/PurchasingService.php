<?php

namespace App\Domain\Purchasing;

use App\Domain\Inventory\StockMovementType;
use App\Domain\Inventory\StockPolicy;
use App\Entity\Ingredient;
use App\Entity\Purchase;
use App\Entity\StockMovement;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;
use OverflowException;

final class PurchasingService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StockPolicy $stockPolicy,
    ) {
    }

    public function receive(Purchase $purchase): void
    {
        $this->entityManager->wrapInTransaction(function () use ($purchase): void {
            $this->entityManager->persist($purchase);
            $this->entityManager->flush();
            $this->entityManager->lock($purchase, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($purchase);

            if ($purchase->getStatus() !== PurchaseStatus::DRAFT || $purchase->getLines()->isEmpty()) {
                throw new DomainException('Purchase is already received or has no lines.');
            }

            /** @var array<int, array{ingredient: Ingredient, quantityMilli: int}> $totals */
            $totals = [];
            foreach ($purchase->getLines() as $line) {
                $ingredient = $line->getIngredient();
                $ingredientId = $ingredient->getId();
                if ($ingredientId === null) {
                    throw new DomainException('Every purchased ingredient must be saved first.');
                }
                $quantity = $line->getQuantityMilli();
                $existing = $totals[$ingredientId]['quantityMilli'] ?? 0;
                if ($existing > PHP_INT_MAX - $quantity) {
                    throw new OverflowException('Purchase quantity exceeds the supported range.');
                }
                $totals[$ingredientId] = [
                    'ingredient' => $ingredient,
                    'quantityMilli' => $existing + $quantity,
                ];
            }

            ksort($totals, SORT_NUMERIC);
            foreach ($totals as $entry) {
                $ingredient = $entry['ingredient'];
                $this->entityManager->lock($ingredient, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($ingredient);
                $balance = $this->stockPolicy->nextBalance(
                    $ingredient->getStockMilli(),
                    $entry['quantityMilli'],
                    StockMovementType::PURCHASE,
                    $ingredient->getName(),
                );
                $ingredient->applyStockBalance($balance);
            }

            foreach ($purchase->getLines() as $line) {
                $this->entityManager->persist(new StockMovement(
                    $line->getIngredient(),
                    $line->getQuantityMilli(),
                    StockMovementType::PURCHASE,
                    sprintf('Received from %s', $purchase->getSupplier()->getName()),
                    $line->getId() === null ? null : 'purchase_line:'.$line->getId(),
                ));
            }

            $purchase->markReceived();
        });
    }
}
