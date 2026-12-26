<?php

use App\Exceptions\BusinessException;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SetLocale;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Runs first on every API request so that every message (even errors) is localized.
        $middleware->api(prepend: [
            SetLocale::class,
        ]);

        // General API rate limit (the "api" limiter is defined in AppServiceProvider).
        $middleware->throttleApi();

        // API-only app: never redirect guests to a (non-existent) login page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $wantsJson = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        // Always answer API clients with JSON (never redirects / HTML pages).
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $e): bool => $wantsJson($request)
        );

        // Expected business-rule failures are not bugs: do not log them.
        $exceptions->dontReport(BusinessException::class);

        $exceptions->render(function (ValidationException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(__('messages.validation_failed'), 422, $e->errors());
            }

            return null;
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(__('messages.unauthenticated'), 401);
            }

            return null;
        });

        // Also covers Laravel's AuthorizationException (Policies / Gates).
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(__('messages.forbidden'), 403);
            }

            return null;
        });

        // Also covers ModelNotFoundException (findOrFail, route model binding).
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(__('messages.not_found'), 404);
            }

            return null;
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(__('messages.method_not_allowed'), 405);
            }

            return null;
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return ApiResponse::error(__('messages.too_many_requests'), 429, null, $e->getHeaders());
            }

            return null;
        });

        // Anything unexpected: hide internals in production, keep full details while debugging.
        $exceptions->render(function (Throwable $e, Request $request) use ($wantsJson) {
            $isHandledElsewhere = $e instanceof HttpExceptionInterface || $e instanceof HttpResponseException;

            if ($wantsJson($request) && ! config('app.debug') && ! $isHandledElsewhere) {
                return ApiResponse::error(__('messages.server_error'), 500);
            }

            return null;
        });
    })
    ->create();
