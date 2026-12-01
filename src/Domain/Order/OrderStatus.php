<?php

namespace App\Domain\Order;

enum OrderStatus: string
{
    case DRAFT = 'draft';
    case PLACED = 'placed';
    case SERVED = 'served';
    case CANCELLED = 'cancelled';
}
