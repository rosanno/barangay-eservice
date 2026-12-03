<?php

namespace App\Models\Concerns;

use App\Support\Permissions;

/**
 * Add to App\Models\User:   use \App\Models\Concerns\HasPermissions;
 * Every serialized user (login response, /api/user) then carries a `permissions` array.
 */
trait HasPermissions
{
    public function initializeHasPermissions(): void
    {
        $this->append('permissions');
        $this->mergeCasts(['extra_permissions' => 'array']);
    }

    public function getPermissionsAttribute(): array
    {
        return Permissions::forUser($this);
    }

    public function hasPermission(string ...$any): bool
    {
        return Permissions::can($this, ...$any);
    }
}