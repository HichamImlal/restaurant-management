<?php

namespace App\Domain\Security;

enum StaffRole: string
{
    case SERVER = 'ROLE_SERVER';
    case KITCHEN = 'ROLE_KITCHEN';
    case MANAGER = 'ROLE_MANAGER';
}
