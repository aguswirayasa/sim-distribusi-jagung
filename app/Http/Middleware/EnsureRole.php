<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `role:admin` / `role:pembeli`. Responds 403 when the
 * signed-in user has a different role. Put it after `auth`.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(fn (string $role) => Role::from($role), $roles);

        abort_unless(in_array($request->user()?->role, $allowed, true), 403);

        return $next($request);
    }
}
