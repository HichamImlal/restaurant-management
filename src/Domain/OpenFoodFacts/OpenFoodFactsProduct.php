<?php

namespace App\Domain\OpenFoodFacts;

final readonly class OpenFoodFactsProduct
{
    /** @param list<string> $allergenCodes */
    public function __construct(
        public string $barcode,
        public ?string $name,
        public ?string $brands,
        public array $allergenCodes,
        public ?string $allergenLabel,
        public bool $hasAllergenData,
        public string $sourceUrl,
    ) {
    }
}
