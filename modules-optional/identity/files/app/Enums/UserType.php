<?php

namespace App\Enums;

enum UserType: string
{
    case SUPER_ADMIN = 'super_admin';
    case SUPERVISOR  = 'supervisor';
    case CLIENT      = 'client';
    case GUEST       = 'guest';
}
