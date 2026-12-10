<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApiErrorResponse
{
    public static function badRequest(string $message = 'The request is invalid.'): JsonResponse
    {
        return self::make(ApiErrorCode::BAD_REQUEST, $message);
    }

    /**
     * @param  array<string, array<int, string>>  $fieldErrors
     */
    public static function validation(
        array $fieldErrors,
        string $message = 'The submitted data is invalid.'
    ): JsonResponse {
        return self::make(
            ApiErrorCode::VALIDATION_FAILED,
            $message,
            ['fields' => $fieldErrors]
        );
    }

    public static function unauthenticated(string $message = 'Unauthenticated.'): JsonResponse
    {
        return self::make(ApiErrorCode::UNAUTHENTICATED, $message);
    }

    public static function forbidden(string $message = 'You are not allowed to perform this action.'): JsonResponse
    {
        return self::make(ApiErrorCode::FORBIDDEN, $message);
    }

    public static function notFound(string $message = 'The requested resource was not found.'): JsonResponse
    {
        return self::make(ApiErrorCode::NOT_FOUND, $message);
    }

    public static function eventNotFound(): JsonResponse
    {
        return self::make(ApiErrorCode::EVENT_NOT_FOUND, 'Event not found.');
    }

    public static function methodNotAllowed(
        string $message = 'The HTTP method is not allowed for this endpoint.'
    ): JsonResponse {
        return self::make(ApiErrorCode::METHOD_NOT_ALLOWED, $message);
    }

    public static function conflict(string $message = 'The request conflicts with the current resource state.'): JsonResponse
    {
        return self::make(ApiErrorCode::CONFLICT, $message);
    }

    public static function gone(string $message = 'The requested resource is no longer available.'): JsonResponse
    {
        return self::make(ApiErrorCode::GONE, $message);
    }

    public static function businessRuleViolation(
        string $message = 'The requested operation cannot be completed.'
    ): JsonResponse {
        return self::make(ApiErrorCode::BUSINESS_RULE_VIOLATION, $message);
    }

    public static function tooManyRequests(string $message = 'Too many requests.'): JsonResponse
    {
        return self::make(ApiErrorCode::TOO_MANY_REQUESTS, $message);
    }

    public static function internalServerError(): JsonResponse
    {
        return self::make(
            ApiErrorCode::INTERNAL_SERVER_ERROR,
            'An unexpected error occurred.'
        );
    }

    public static function serviceUnavailable(): JsonResponse
    {
        return self::make(
            ApiErrorCode::SERVICE_UNAVAILABLE,
            'The service is temporarily unavailable.'
        );
    }

    public static function fromHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();

        [$code, $message] = match ($status) {
            400 => [ApiErrorCode::BAD_REQUEST, 'The request is invalid.'],
            401 => [ApiErrorCode::UNAUTHENTICATED, 'Unauthenticated.'],
            403 => [
                ApiErrorCode::FORBIDDEN,
                $exception->getMessage() ?: 'You are not allowed to perform this action.',
            ],
            404 => [ApiErrorCode::NOT_FOUND, 'The requested resource was not found.'],
            405 => [
                ApiErrorCode::METHOD_NOT_ALLOWED,
                'The HTTP method is not allowed for this endpoint.',
            ],
            409 => [ApiErrorCode::CONFLICT, $exception->getMessage()],
            410 => [ApiErrorCode::GONE, 'The requested resource is no longer available.'],
            422 => [
                ApiErrorCode::BUSINESS_RULE_VIOLATION,
                'The requested operation cannot be completed.',
            ],
            429 => [ApiErrorCode::TOO_MANY_REQUESTS, 'Too many requests.'],
            503 => [ApiErrorCode::SERVICE_UNAVAILABLE, 'The service is temporarily unavailable.'],
            default => [
                $status >= 500
                    ? ApiErrorCode::INTERNAL_SERVER_ERROR
                    : ApiErrorCode::BAD_REQUEST,
                $status >= 500
                    ? 'An unexpected error occurred.'
                    : 'The request could not be completed.',
            ],
        };

        return self::make($code, $message, status: $status, headers: $exception->getHeaders());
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
