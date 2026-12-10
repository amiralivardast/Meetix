<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApiErrorResponse
{
    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function forCode(
        ApiErrorCode $code,
        ?string $message = null,
        array $details = [],
        ?int $status = null,
        array $headers = []
    ): JsonResponse {
        return self::make(
            $code,
            $message ?? $code->defaultMessage(),
            $details,
            $status,
            $headers
        );
    }

    public static function badRequest(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::BAD_REQUEST, $message);
    }

    /**
     * @param  array<string, array<int, string>>  $fieldErrors
     */
    public static function validation(
        array $fieldErrors,
        ?string $message = null
    ): JsonResponse {
        return self::make(
            ApiErrorCode::VALIDATION_FAILED,
            $message ?? ApiErrorCode::VALIDATION_FAILED->defaultMessage(),
            ['fields' => $fieldErrors]
        );
    }

    public static function unauthenticated(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::UNAUTHENTICATED, $message);
    }

    public static function forbidden(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::FORBIDDEN, $message);
    }

    public static function notFound(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::NOT_FOUND, $message);
    }

    public static function eventNotFound(): JsonResponse
    {
        return self::forCode(ApiErrorCode::EVENT_NOT_FOUND);
    }

    public static function methodNotAllowed(
        ?string $message = null
    ): JsonResponse {
        return self::forCode(ApiErrorCode::METHOD_NOT_ALLOWED, $message);
    }

    public static function conflict(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::CONFLICT, $message);
    }

    public static function gone(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::GONE, $message);
    }

    public static function businessRuleViolation(
        ?string $message = null
    ): JsonResponse {
        return self::forCode(ApiErrorCode::BUSINESS_RULE_VIOLATION, $message);
    }

    public static function tooManyRequests(?string $message = null): JsonResponse
    {
        return self::forCode(ApiErrorCode::TOO_MANY_REQUESTS, $message);
    }

    public static function internalServerError(): JsonResponse
    {
        return self::forCode(ApiErrorCode::INTERNAL_SERVER_ERROR);
    }

    public static function serviceUnavailable(): JsonResponse
    {
        return self::forCode(ApiErrorCode::SERVICE_UNAVAILABLE);
    }

    public static function fromHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();

        [$code, $message] = match ($status) {
            400 => [ApiErrorCode::BAD_REQUEST, null],
            401 => [ApiErrorCode::UNAUTHENTICATED, null],
            403 => [ApiErrorCode::FORBIDDEN, $exception->getMessage() ?: null],
            404 => [ApiErrorCode::NOT_FOUND, null],
            405 => [ApiErrorCode::METHOD_NOT_ALLOWED, null],
            409 => [ApiErrorCode::CONFLICT, $exception->getMessage() ?: null],
            410 => [ApiErrorCode::GONE, null],
            422 => [ApiErrorCode::BUSINESS_RULE_VIOLATION, null],
            429 => [ApiErrorCode::TOO_MANY_REQUESTS, null],
            503 => [ApiErrorCode::SERVICE_UNAVAILABLE, null],
            default => $status >= 500
                ? [ApiErrorCode::INTERNAL_SERVER_ERROR, null]
                : [ApiErrorCode::BAD_REQUEST, null],
        };

        return self::forCode(
            $code,
            $message,
            status: $status,
            headers: $exception->getHeaders()
        );
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private static function make(
        ApiErrorCode $code,
        string $message,
        array $details = [],
        ?int $status = null,
        array $headers = []
    ): JsonResponse {
        return new JsonResponse([
            'errors' => [[
                'code' => $code->value,
                'message' => $message,
                'details' => (object) $details,
            ]],
        ], $status ?? $code->httpStatus(), $headers);
    }
}
