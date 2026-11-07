<?php

namespace App\Enums;

/**
 * The names of the permission groups created by the seeder.
 */
enum PermissionGroupName: string
{
    case Administrators = 'Administrators';
    case Planners = 'Planners';
    case Viewers = 'Viewers';
}
