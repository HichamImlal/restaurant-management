<?php

namespace App\Domain\Order;

enum OrderLineStatus: string
{
    case WAITING = 'waiting';
    case PREPARING = 'preparing';
    case READY = 'ready';
    case SERVED = 'served';
    case CANCELLED = 'cancelled';
}
