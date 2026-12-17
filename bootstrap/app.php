<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\RequireAdminRole;
use App\Http\Middleware\SecurityHeaders;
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

        // Cabeçalhos de segurança em toda resposta (nosniff, anti-clickjacking, HSTS).
        $middleware->append(SecurityHeaders::class);

        // Proxies confiáveis (B3): atrás de LB/CDN, define quais origens podem
        // ditar X-Forwarded-*. Vazio = nenhum proxy confiável (padrão seguro).
        // Em produção, TRUSTED_PROXIES recebe os IPs/CIDRs do LB ou "*" se a
        // borda garante os cabeçalhos. X-Forwarded-Prefix fica fora da allowlist.
        $trustedProxies = env('TRUSTED_PROXIES');
        if (! empty($trustedProxies)) {
            $middleware->trustProxies(
                at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)),
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO,
            );
        }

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
