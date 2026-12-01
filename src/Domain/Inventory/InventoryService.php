<?php

namespace App\Domain\Inventory;

use App\Entity\Ingredient;
use App\Entity\StockMovement;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final class InventoryService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StockPolicy $stockPolicy,
    ) {
    }

    public function recordMovement(
        Ingredient $ingredient,
        int $deltaMilli,
        StockMovementType $type,
        string $reason,
        ?string $sourceReference = null,
    ): StockMovement {
        if ($type === StockMovementType::CONSUMPTION) {
            throw new InvalidArgumentException('Order consumption must complete an active stock reservation.');
        }
        if ($ingredient->getId() === null) {
            throw new InvalidArgumentException('Stock can only be changed for a saved ingredient.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($ingredient, $deltaMilli, $type, $reason, $sourceReference): StockMovement {
            $this->entityManager->lock($ingredient, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($ingredient);

            return $this->applyMovementLocked($ingredient, $deltaMilli, $type, $reason, $sourceReference);
        });
    }

    public function reconcilePhysicalCount(Ingredient $ingredient, int $countedMilli, string $reason): ?StockMovement
    {
        if ($countedMilli < 0) {
            throw new InvalidArgumentException('A physical count cannot be negative.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A physical count correction needs a reason.');
        }

        if ($ingredient->getId() === null) {
            throw new InvalidArgumentException('Stock can only be reconciled for a saved ingredient.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($ingredient, $countedMilli, $reason): ?StockMovement {
            $this->entityManager->lock($ingredient, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($ingredient);
            $difference = $countedMilli - $ingredient->getStockMilli();

            if ($difference === 0) {
                return null;
            }

            return $this->applyMovementLocked(
                $ingredient,
                $difference,
                StockMovementType::ADJUSTMENT,
                $reason,
                null,
            );
        });
    }

    private function applyMovementLocked(
        Ingredient $ingredient,
        int $deltaMilli,
        StockMovementType $type,
        string $reason,
        ?string $sourceReference,
    ): StockMovement {
        $nextBalance = $this->stockPolicy->nextBalance(
            $ingredient->getStockMilli(),
            $deltaMilli,
            $type,
            $ingredient->getName(),
        );

        $movement = new StockMovement($ingredient, $deltaMilli, $type, $reason, $sourceReference);
        $ingredient->applyStockBalance($nextBalance);
        $this->entityManager->persist($movement);

        return $movement;
    }
}
