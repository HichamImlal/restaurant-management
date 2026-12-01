<?php

namespace App\Domain\Inventory;

enum ReservationStatus: string
{
    case RESERVED = 'reserved';
    case CONSUMED = 'consumed';
    case RELEASED = 'released';
}
