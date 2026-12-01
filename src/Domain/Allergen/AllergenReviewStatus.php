<?php

namespace App\Domain\Allergen;

enum AllergenReviewStatus: string
{
    case UNKNOWN = 'unknown';
    case VERIFIED = 'verified';
    case CONFLICT = 'conflict';
}
