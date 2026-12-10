<?php

use App\Actions\RecordOperation;
use App\Http\Middleware\EnsureStaffAssigned;
use App\Http\Middleware\EnsureWebAccount;
use App\Http\Middleware\LimitApiTraffic;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        $middleware->web(append: [EnsureWebAccount::class]);
        $middleware->prependToGroup('api', LimitApiTraffic::class);
        $middleware->alias(['assigned' => EnsureStaffAssigned::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception): void {
            if (config('operations.record_application_errors')) {
                app(RecordOperation::class)->handle('application', 'failed', $exception::class);
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return response()->json([
                    'error' => 'validation_error',
                    'status' => $exception->status,
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors(),
                ], $exception->status);
            }

            if ($exception instanceof AuthenticationException) {
                return response()->json([
                    'error' => 'unauthenticated',
                    'status' => 401,
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            if ($exception instanceof AuthorizationException) {
                return response()->json([
                    'error' => 'forbidden',
                    'status' => 403,
                    'message' => $exception->getMessage() ?: 'This action is unauthorized.',
                ], 403);
            }

            if ($exception instanceof ModelNotFoundException || $exception instanceof NotFoundHttpException) {
                return response()->json([
                    'error' => 'not_found',
                    'status' => 404,
                    'message' => 'The requested resource could not be found.',
                ], 404);
            }

            if ($exception instanceof MethodNotAllowedHttpException) {
                return response()->json([
                    'error' => 'method_not_allowed',
                    'status' => 405,
                    'message' => 'The HTTP method is not supported for this endpoint.',
                ], 405, $exception->getHeaders());
            }

            if ($exception instanceof TooManyRequestsHttpException) {
                return response()->json([
                    'error' => 'too_many_requests',
                    'status' => 429,
                    'message' => 'Too many requests. Please try again later.',
                ], 429, $exception->getHeaders());
            }

            if ($exception instanceof HttpExceptionInterface) {
                $status = $exception->getStatusCode();
                $code = match ($status) {
                    401 => 'unauthenticated',
                    403 => 'forbidden',
                    404 => 'not_found',
                    429 => 'too_many_requests',
                    default => 'http_error',
                };
                $defaultMessage = match ($status) {
                    401 => 'Unauthenticated.',
                    403 => 'This action is unauthorized.',
                    404 => 'The requested resource could not be found.',
                    default => 'The request could not be processed.',
                };

                return response()->json([
                    'error' => $code,
                    'status' => $status,
                    'message' => $exception->getMessage() ?: $defaultMessage,
                ], $status, $exception->getHeaders());
            }

            return response()->json([
                'error' => 'server_error',
                'status' => 500,
                'message' => 'An unexpected error occurred.',
            ], 500);
        });
    })->create();
