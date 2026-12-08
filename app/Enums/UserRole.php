<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case PLATFORM_OWNER = 'platform_owner';
    case ORGANIZER = 'organizer';
    case CUSTOMER = 'customer';

    public function hasAdminAccess(): bool
    {
        return in_array($this, [self::ADMIN, self::PLATFORM_OWNER], true);
    }
}
