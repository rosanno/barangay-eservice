<?php

namespace App\Support;

class Tenant
{
    /** null = no restriction (super admin viewing all, console, guest) */
    public static function id(): ?int
    {
        $user = auth()->user();
        if (!$user)
            return null;

        if ($user->role === 'super_admin') {
            return ((int) request()->header('X-Barangay-Id')) ?: null;
        }

        return $user->barangay_id ?? 0; // 0 matches nothing: fail closed
    }
}