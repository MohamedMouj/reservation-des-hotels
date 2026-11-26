<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        'admin' => \App\Http\Middleware\AdminMiddleware::class,
        'role' => \App\Http\Middleware\AdminMiddleware::class,
    ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $exception) {
            $request = request();

            if (
                !$request->is('api/*')
                || $exception instanceof ValidationException
                || $exception instanceof AuthenticationException
                || $exception instanceof AuthorizationException
                || $exception instanceof ModelNotFoundException
                || $exception instanceof NotFoundHttpException
                || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500)
            ) {
                return null;
            }

            Log::error('Unhandled API exception.', [
                'exception_class' => $exception::class,
                'source_file' => basename($exception->getFile()),
                'source_line' => $exception->getLine(),
                'route' => $request->route()?->uri(),
                'method' => $request->method(),
            ]);

            return false;
        });

        $exceptions->render(function (\Throwable $exception, Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return null;
            }

            if ($exception instanceof AuthenticationException) {
                return response()->json(['message' => 'Authentification requise.'], 401);
            }

            if ($exception instanceof AuthorizationException) {
                return response()->json(['message' => 'Accès refusé pour cette action.'], 403);
            }

            if (
                $exception instanceof ModelNotFoundException
                || $exception instanceof NotFoundHttpException
            ) {
                return response()->json(['message' => 'La ressource demandée est introuvable.'], 404);
            }

            if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
                $status = $exception->getStatusCode();
                $message = match ($status) {
                    401 => 'Authentification requise.',
                    403 => 'Accès refusé pour cette action.',
                    404 => 'La ressource demandée est introuvable.',
                    409 => 'Cette opération est en conflit avec l’état actuel.',
                    429 => 'Trop de requêtes. Veuillez réessayer plus tard.',
                    default => 'La requête n’a pas pu être traitée.',
                };

                return response()->json(['message' => $message], $status);
            }

            return response()->json([
                'message' => 'Une erreur est survenue. Veuillez réessayer.',
            ], 500);
        });
    })->create();
