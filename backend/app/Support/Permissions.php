<?php

namespace App\Support;

class Permissions
{
    /** Role as a plain string, whether `role` is a string column or an enum cast. */
    public static function roleValue($role): ?string
    {
        if ($role instanceof \BackedEnum)
            return (string) $role->value;
        return $role === null ? null : (string) $role;
    }

    public static function all(): array
    {
        return array_keys(config('permissions.permissions'));
    }

    public static function grantable(): array
    {
        return array_keys(array_filter(config('permissions.permissions'), fn($p) => $p['grantable'] ?? false));
    }

    public static function forRole(?string $role): array
    {
        $list = config("permissions.roles.{$role}.permissions", []);
        return in_array('*', $list, true) ? self::all() : $list;
    }

    /** Role permissions plus any individually authorized ones. */
    public static function forUser($user): array
    {
        if (!$user)
            return [];

        $extra = array_intersect((array) ($user->extra_permissions ?? []), self::grantable());

        return array_values(array_unique(array_merge(self::forRole(self::roleValue($user->role)), $extra)));
    }

    /** True if the user has ANY of the given permissions. */
    public static function can($user, string ...$any): bool
    {
        return (bool) array_intersect($any, self::forUser($user));
    }
}