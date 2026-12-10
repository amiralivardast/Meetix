<?php

use App\Support\Api\ApiErrorResponse;
use App\Support\Api\ApiErrorException;
use App\Support\Api\ApiErrorCode;
use App\Models\Event;
use App\Models\EventImage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $exception): bool => $request->is('api/*')
                || $request->expectsJson(),
        );

        $exceptions->render(function (
            ValidationException $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiErrorResponse::validation($exception->errors());
        });

        $exceptions->render(function (
            ApiErrorException $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiErrorResponse::forCode(
                $exception->errorCode,
                $exception->getMessage(),
                $exception->details
            );
        });

        $exceptions->render(function (
            AuthenticationException $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiErrorResponse::unauthenticated();
        });

        $exceptions->render(function (
            AuthorizationException $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiErrorResponse::forbidden(
                $exception->getMessage() ?: 'You are not allowed to perform this action.'
            );
        });

        $exceptions->render(function (
            ModelNotFoundException $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            $code = match ($exception->getModel()) {
                Event::class => ApiErrorCode::EVENT_NOT_FOUND,
                EventImage::class => ApiErrorCode::EVENT_IMAGE_NOT_FOUND,
                default => ApiErrorCode::NOT_FOUND,
            };

            return ApiErrorResponse::forCode($code);
        });

        $exceptions->render(function (
            InvalidSignatureException $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            $code = $request->is('api/v1/email/change/verify/*')
                ? ApiErrorCode::EMAIL_CHANGE_LINK_INVALID
                : ApiErrorCode::EMAIL_VERIFICATION_LINK_INVALID;

            return ApiErrorResponse::forCode($code);
        });

        $exceptions->render(function (
            HttpExceptionInterface $exception,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiErrorResponse::fromHttpException($exception);
        });

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiErrorResponse::internalServerError();
        });
    })->create();
