<?php

namespace App\Domain\Allergen;

final readonly class AllergenSummary
{
    /** @param list<string> $allergens */
    public function __construct(public AllergenSummaryStatus $status, public array $allergens)
    {
    }
}
