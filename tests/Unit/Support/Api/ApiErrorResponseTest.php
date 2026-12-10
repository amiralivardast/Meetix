<?php

namespace Tests\Unit\Support\Api;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApiErrorResponseTest extends TestCase
{
    public static function errorResponses(): array
    {
        return [
            'bad request' => [ApiErrorCode::BAD_REQUEST, fn () => ApiErrorResponse::badRequest()],
            'validation' => [ApiErrorCode::VALIDATION_FAILED, fn () => ApiErrorResponse::validation([])],
            'unauthenticated' => [ApiErrorCode::UNAUTHENTICATED, fn () => ApiErrorResponse::unauthenticated()],
            'forbidden' => [ApiErrorCode::FORBIDDEN, fn () => ApiErrorResponse::forbidden()],
            'not found' => [ApiErrorCode::NOT_FOUND, fn () => ApiErrorResponse::notFound()],
            'conflict' => [ApiErrorCode::CONFLICT, fn () => ApiErrorResponse::conflict()],
            'business rule violation' => [
                ApiErrorCode::BUSINESS_RULE_VIOLATION,
                fn () => ApiErrorResponse::businessRuleViolation(),
            ],
            'too many requests' => [
                ApiErrorCode::TOO_MANY_REQUESTS,
                fn () => ApiErrorResponse::tooManyRequests(),
            ],
            'internal server error' => [
                ApiErrorCode::INTERNAL_SERVER_ERROR,
                fn () => ApiErrorResponse::internalServerError(),
            ],
            'service unavailable' => [
                ApiErrorCode::SERVICE_UNAVAILABLE,
                fn () => ApiErrorResponse::serviceUnavailable(),
            ],
        ];
    }

    #[DataProvider('errorResponses')]
    public function test_error_response_uses_the_code_http_status_and_safe_structure(
        ApiErrorCode $code,
        callable $responseFactory
    ): void {
        $response = $responseFactory();
        $payload = $response->getData(true);

        $this->assertSame($code->httpStatus(), $response->getStatusCode());
        $this->assertSame($code->value, $payload['errors'][0]['code']);
        $this->assertArrayHasKey('message', $payload['errors'][0]);
        $this->assertArrayHasKey('details', $payload['errors'][0]);
    }

    public function test_validation_error_includes_field_messages_and_returns_422(): void
    {
        $response = ApiErrorResponse::validation([
            'email' => ['The email field is invalid.'],
        ]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([
            'email' => ['The email field is invalid.'],
        ], $response->getData(true)['errors'][0]['details']['fields']);
    }

    public function test_internal_server_error_does_not_accept_or_expose_exception_details(): void
    {
        $payload = ApiErrorResponse::internalServerError()->getData(true);

        $this->assertSame('An unexpected error occurred.', $payload['errors'][0]['message']);
        $this->assertSame([], (array) $payload['errors'][0]['details']);
    }
}
