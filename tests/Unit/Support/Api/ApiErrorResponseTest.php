<?php

namespace Tests\Unit\Support\Api;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ApiErrorResponseTest extends TestCase
{
    public static function errorResponses(): array
    {
        $responses = [];

        foreach (ApiErrorCode::cases() as $code) {
            $responses[$code->value] = [$code];
        }

        return $responses;
    }

    #[DataProvider('errorResponses')]
    public function test_every_error_code_has_a_status_and_safe_response_structure(ApiErrorCode $code): void
    {
        $response = ApiErrorResponse::forCode($code);
        $payload = $response->getData(true);

        $this->assertSame($code->httpStatus(), $response->getStatusCode());
        $this->assertSame($code->value, $payload['errors'][0]['code']);
        $this->assertSame($code->defaultMessage(), $payload['errors'][0]['message']);
        $this->assertSame([], (array) $payload['errors'][0]['details']);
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

    public static function httpExceptionMappings(): array
    {
        return [
            'bad request' => [400, ApiErrorCode::BAD_REQUEST],
            'unauthenticated' => [401, ApiErrorCode::UNAUTHENTICATED],
            'forbidden' => [403, ApiErrorCode::FORBIDDEN],
            'not found' => [404, ApiErrorCode::NOT_FOUND],
            'method not allowed' => [405, ApiErrorCode::METHOD_NOT_ALLOWED],
            'conflict' => [409, ApiErrorCode::CONFLICT],
            'gone' => [410, ApiErrorCode::GONE],
            'unprocessable' => [422, ApiErrorCode::BUSINESS_RULE_VIOLATION],
            'too many requests' => [429, ApiErrorCode::TOO_MANY_REQUESTS],
            'internal server error' => [500, ApiErrorCode::INTERNAL_SERVER_ERROR],
            'service unavailable' => [503, ApiErrorCode::SERVICE_UNAVAILABLE],
            'unmapped status preserves its status and uses bad request code' => [418, ApiErrorCode::BAD_REQUEST],
        ];
    }

    #[DataProvider('httpExceptionMappings')]
    public function test_http_exceptions_map_to_the_expected_error_code_and_preserve_status(
        int $status,
        ApiErrorCode $expectedCode
    ): void {
        $response = ApiErrorResponse::fromHttpException(new HttpException($status));
        $payload = $response->getData(true);

        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame($expectedCode->value, $payload['errors'][0]['code']);
    }

    public function test_http_exception_preserves_allowed_headers_and_safe_custom_messages(): void
    {
        $response = ApiErrorResponse::fromHttpException(new HttpException(
            403,
            'This operation is not allowed.',
            null,
            ['X-Rate-Limit' => '5']
        ));
        $payload = $response->getData(true);

        $this->assertSame('This operation is not allowed.', $payload['errors'][0]['message']);
        $this->assertSame('5', $response->headers->get('X-Rate-Limit'));
    }
}
