<?php

namespace App\Domain\Purchasing;

enum PurchaseStatus: string
{
    case DRAFT = 'draft';
    case RECEIVED = 'received';
}
