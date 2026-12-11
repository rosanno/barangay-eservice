<?php

namespace App\Support;

/**
 * One account can hold several roles (e.g. resident + secretary).
 * Permissions are the union of every role's permissions plus any individually granted extras.
 */
class Permissions
{
    /** Role as a plain string, whether `role` is a string column or an enum cast. */
    public static function roleValue($role): ?string
    {
        if ($role instanceof \BackedEnum)
            return (string) $role->value;
        return $role === null ? null : (string) $role;
    }

    /** JSON column → array, whether or not the model casts it. */
    public static function decode($value): array
    {
        if (is_array($value))
            return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    public static function all(): array
    {
        return array_keys(config('permissions.permissions'));
    }

    public static function grantable(): array
    {
        return array_keys(array_filter(config('permissions.permissions'), fn($p) => $p['grantable'] ?? false));
    }

    /** Granted only by holding the Resident role / a resident profile — never implied by the admin's "*". */
    private const PORTAL_ONLY = ['resident.services'];

    public static function forRole(?string $role): array
    {
        $list = config("permissions.roles.{$role}.permissions", []);

        return in_array('*', $list, true)
            ? array_values(array_diff(self::all(), self::PORTAL_ONLY))
            : $list;
    }

    /** All roles on the account, in config order. Falls back to the single `role` column for older accounts. */
    public static function rolesOf($user): array
    {
        if (!$user)
            return [];

        $roles = array_map([self::class, 'roleValue'], self::decode($user->roles ?? null));
        if (!$roles && ($single = self::roleValue($user->role ?? null)))
            $roles = [$single];

        // Anyone with a resident profile is a resident, whatever else they are (official, health worker, admin)
        if (!in_array('resident', $roles, true) && ResidentLink::hasProfile($user))
            $roles[] = 'resident';

        return self::sortRoles($roles);
    }

    /** Unique, known roles ordered as in config/permissions.php (admin first). */
    public static function sortRoles(array $roles): array
    {
        $order = array_keys(config('permissions.roles'));
        $roles = array_values(array_intersect($order, array_unique(array_filter($roles))));
        return $roles;
    }

    /** The role stored in users.role: the first back-office role, otherwise "resident". */
    public static function primaryRole(array $roles): string
    {
        foreach (self::sortRoles($roles) as $r) {
            if (!config("permissions.roles.{$r}.public", false))
                return $r;
        }
        return 'resident';
    }

    public static function isBackOffice(array $roles): bool
    {
        return (bool) array_filter($roles, fn($r) => !config("permissions.roles.{$r}.public", false));
    }

    public static function forRoles(array $roles): array
    {
        return array_values(array_unique(array_merge(...array_map([self::class, 'forRole'], $roles ?: [null]))));
    }

    /** Permissions from every role plus any individually authorized extras. */
    public static function forUser($user): array
    {
        if (!$user)
            return [];

        $extra = array_intersect(self::decode($user->extra_permissions ?? null), self::grantable());

        return array_values(array_unique(array_merge(self::forRoles(self::rolesOf($user)), $extra)));
    }

    /** True if the user has ANY of the given permissions. */
    public static function can($user, string ...$any): bool
    {
        return (bool) array_intersect($any, self::forUser($user));
    }
}