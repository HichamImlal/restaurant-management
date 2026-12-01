<?php

namespace App\Domain\Allergen;

enum AllergenSummaryStatus: string
{
    case VERIFIED = 'verified';
    case UNKNOWN = 'unknown';
    case CONFLICT = 'conflict';
}
