<?php

namespace App\Domain\Inventory;

use DomainException;

final class InsufficientStock extends DomainException
{
    public static function forIngredient(string $name, int $availableMilli, int $requestedMilli): self
    {
        return new self(sprintf(
            'Insufficient stock for %s: %d milli-units available, %d requested.',
            $name,
            $availableMilli,
            $requestedMilli,
        ));
    }
}
