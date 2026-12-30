<?php

use App\Http\Controllers\Api\V1\ApiResponse;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $shouldRenderJson = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $shouldRenderJson($request),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($shouldRenderJson) {
            if ($shouldRenderJson($request)) {
                return ApiResponse::error('Unauthenticated.', 401);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($shouldRenderJson) {
            if ($shouldRenderJson($request)) {
                return ApiResponse::error('Validation failed.', 422, $e->errors());
            }
        });

        $exceptions->render(function (HttpResponseException $e, Request $request) use ($shouldRenderJson) {
            if ($shouldRenderJson($request)) {
                if ($e->getResponse()->getStatusCode() >= 500) {
                    return ApiResponse::error('An unexpected server error occurred.', 500);
                }

                return $e->getResponse();
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($shouldRenderJson) {
            if (!$shouldRenderJson($request)) {
                return null;
            }

            $status = $e->getStatusCode();

            $message = match ($status) {
                401 => 'Unauthenticated.',
                403 => 'You do not have permission to access this resource.',
                404 => 'Resource not found.',
                405 => 'Method not allowed.',
                419 => 'Session expired. Please try again.',
                429 => 'Too many requests.',
                default => $status >= 500
                    ? 'An unexpected server error occurred.'
                    : 'Request failed.',
            };

            return ApiResponse::error($message, $status);
        });

        $exceptions->render(function (\Throwable $e, Request $request) use ($shouldRenderJson) {
            if ($shouldRenderJson($request)) {
                return ApiResponse::error('An unexpected server error occurred.', 500);
            }
        });
    })->create();
