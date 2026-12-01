<?php

namespace App\Domain\Inventory;

enum StockMovementType: string
{
    case PURCHASE = 'purchase';
    case CONSUMPTION = 'consumption';
    case WASTE = 'waste';
    case ADJUSTMENT = 'adjustment';
}
