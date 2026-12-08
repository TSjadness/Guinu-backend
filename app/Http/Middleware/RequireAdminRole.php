<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Exceptions\DomainException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            throw DomainException::unauthenticated();
        }

        if (! $user instanceof User || ! in_array($user->role, [Role::Admin, Role::Staff], strict: true)) {
            throw DomainException::forbidden('Esta conta não tem acesso ao painel administrativo.');
        }

        return $next($request);
    }
}
