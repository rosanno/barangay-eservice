<?php

namespace App\Models\Concerns;

use App\Support\Permissions;

/**
 * OPTIONAL — add to App\Models\User:   use \App\Models\Concerns\HasPermissions;
 * The app works without it (permissions are loaded from GET /api/me/permissions). With it,
 * `roles` and `extra_permissions` read as arrays and every user payload carries `permissions`.
 */
trait HasPermissions
{
    public function initializeHasPermissions(): void
    {
        $this->append('permissions');
        $this->mergeCasts(['roles' => 'array', 'extra_permissions' => 'array']);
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