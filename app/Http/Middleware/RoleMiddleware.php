<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\V1\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Map route role aliases to the actual role names stored in the database.
     */
    protected array $roleAliases = [
        'admin' => 'transport admin',
    ];

    public function handle(
        Request $request,
        Closure $next,
        ...$roles
    ): Response {
        $user = $request->user();

        if (!$user) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        $user->loadMissing('roles');

        $allowedRoles = collect($roles)
            ->map(fn (string $role) => strtolower(trim($role)))
            ->map(fn (string $role) => $this->roleAliases[$role] ?? $role)
            ->filter()
            ->values();

        $hasRole = $user->roles
            ->pluck('name')
            ->map(fn (string $name) => strtolower(trim($name)))
            ->intersect($allowedRoles)
            ->isNotEmpty();

        if (!$hasRole) {
            return ApiResponse::error('You do not have permission to access this resource.', 403);
        }

        return $next($request);
    }
}
