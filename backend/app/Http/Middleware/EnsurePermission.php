<?php

namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;

/**
 * Usage: ->middleware(EnsurePermission::for('documents.approve'))   // any-of when several are listed
 */
class EnsurePermission
{
    public static function for(string ...$permissions): string
    {
        return static::class . ':' . implode(',', $permissions);
    }

    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        abort_unless(
            $request->user() && Permissions::can($request->user(), ...$permissions),
            403,
            'You do not have permission to do this.'
        );

        return $next($request);
    }
}