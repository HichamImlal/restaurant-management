<?php

namespace App\Domain\Inventory;

final readonly class AvailabilityResult
{
    /** @param array<string, array{requiredMilli: int, availableMilli: int}> $shortages */
    public function __construct(
        public bool $available,
        public array $shortages = [],
        public ?string $blockedReason = null,
    ) {
    }
}
