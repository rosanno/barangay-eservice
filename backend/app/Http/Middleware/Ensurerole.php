<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Usage: ->middleware('role:admin,staff')
 * Register in bootstrap/app.php:  $middleware->alias(['role' => \App\Http\Middleware\EnsureRole::class]);
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $role = $request->user()?->role;
        $role = $role instanceof \BackedEnum ? $role->value : $role; // works if `role` is enum-cast

        abort_unless($role && in_array($role, $roles, true), 403, 'You do not have access to this resource.');

        return $next($request);
    }
}