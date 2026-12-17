<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\RequireAdminRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Auth SPA por cookie (Sanctum): requisições de origens stateful
        // (SANCTUM_STATEFUL_DOMAINS) recebem sessão + CSRF; demais seguem por
        // token Bearer, sem CSRF (retrocompatível com os clientes de token).
        $middleware->statefulApi();

        $middleware->alias([
            'admin.role' => RequireAdminRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json($e->toArray(), $e->httpStatus());
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $errors = $e->errors();
                $fieldErrors = array_map(fn ($msgs) => $msgs[0], $errors);

                return response()->json([
                    'code' => 'VALIDATION',
                    'message' => $e->getMessage(),
                    'errors' => $errors,
                    'details' => ['fieldErrors' => $fieldErrors],
                ], 422);
            }
        });
    })->create();
