<?php

namespace App\Support\Notifications;

use App\Models\User;

final class AdminOrderNotifications
{
    public static function allowed(User $admin): bool
    {
        // Use the same account and permission checks as login and the two order views.
        return (float) $admin->No_Login <= 0
            && $admin->getAllPermissions()->pluck('name')->intersect(['orders placed', 'order delivery'])->isNotEmpty();
    }
}
