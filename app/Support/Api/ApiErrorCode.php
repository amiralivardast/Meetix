<?php

namespace App\Support\Api;

enum ApiErrorCode: string
{
    case BAD_REQUEST = 'BAD_REQUEST';
    case VALIDATION_FAILED = 'VALIDATION_FAILED';
    case UNAUTHENTICATED = 'UNAUTHENTICATED';
    case FORBIDDEN = 'FORBIDDEN';
    case NOT_FOUND = 'NOT_FOUND';
    case EVENT_NOT_FOUND = 'EVENT_NOT_FOUND';
    case METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';
    case CONFLICT = 'CONFLICT';
    case GONE = 'GONE';
    case BUSINESS_RULE_VIOLATION = 'BUSINESS_RULE_VIOLATION';
    case TOO_MANY_REQUESTS = 'TOO_MANY_REQUESTS';
    case INTERNAL_SERVER_ERROR = 'INTERNAL_SERVER_ERROR';
    case SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    public function httpStatus(): int
    {
        return match ($this) {
            self::BAD_REQUEST => 400,
            self::UNAUTHENTICATED => 401,
            self::FORBIDDEN => 403,
            self::NOT_FOUND => 404,
            self::EVENT_NOT_FOUND => 404,
            self::METHOD_NOT_ALLOWED => 405,
            self::CONFLICT => 409,
            self::GONE => 410,
            self::VALIDATION_FAILED,
            self::BUSINESS_RULE_VIOLATION => 422,
            self::TOO_MANY_REQUESTS => 429,
            self::INTERNAL_SERVER_ERROR => 500,
            self::SERVICE_UNAVAILABLE => 503,
        };
    }
}
