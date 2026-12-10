<?php

namespace Tests\Feature\Api\V1;

use App\Models\Category;
use App\Models\Event;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiErrorHandlingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/api/v1/testing/errors/{code}', function (string $code): never {
            throw new ApiErrorException(ApiErrorCode::from($code));
        });

        Route::get('/api/v1/testing/field-error', function (): never {
            throw ApiErrorException::forField(
                ApiErrorCode::TICKET_TYPES_UNAVAILABLE,
                'items',
                'The selected ticket types are unavailable.',
                'The booking cannot be created.'
            );
        });

        Route::get('/api/v1/testing/validation-error', function (): never {
            throw ValidationException::withMessages([
                'email' => ['The email field is invalid.'],
            ]);
        });

        Route::get('/api/v1/testing/authentication-error', function (): never {
            throw new AuthenticationException;
        });

        Route::get('/api/v1/testing/authorization-error', function (): never {
            throw new AuthorizationException('This operation is not allowed.');
        });

        Route::get('/api/v1/testing/model-not-found/{model}', function (string $model): never {
            $exception = new ModelNotFoundException;
            $exception->setModel($model === 'event' ? Event::class : Category::class);

            throw $exception;
        });

        Route::get('/api/v1/email/change/verify/testing-signature', function (): never {
            throw new InvalidSignatureException;
        });

        Route::get('/api/v1/testing/unexpected-error', function (): never {
            throw new \RuntimeException('Do not expose this internal detail.');
        });
    }

    public static function errorCodes(): array
    {
        $codes = [];

        foreach (ApiErrorCode::cases() as $code) {
            $codes[$code->value] = [$code];
        }

        return $codes;
    }

    #[DataProvider('errorCodes')]
    public function test_api_exception_handler_renders_every_error_code_with_its_status_and_message(
        ApiErrorCode $code
    ): void {
        $this->getJson('/api/v1/testing/errors/'.$code->value)
            ->assertStatus($code->httpStatus())
            ->assertExactJson([
                'errors' => [[
                    'code' => $code->value,
                    'message' => $code->defaultMessage(),
                    'details' => [],
                ]],
            ]);
    }

    public function test_api_exception_handler_preserves_custom_message_and_field_details(): void
    {
        $this->getJson('/api/v1/testing/field-error')
            ->assertConflict()
            ->assertExactJson([
                'errors' => [[
                    'code' => ApiErrorCode::TICKET_TYPES_UNAVAILABLE->value,
                    'message' => 'The booking cannot be created.',
                    'details' => [
                        'fields' => [
                            'items' => ['The selected ticket types are unavailable.'],
                        ],
                    ],
                ]],
            ]);
    }

    public function test_validation_exception_uses_the_shared_validation_error_envelope(): void
    {
        $this->getJson('/api/v1/testing/validation-error')
            ->assertUnprocessable()
            ->assertExactJson([
                'errors' => [[
                    'code' => ApiErrorCode::VALIDATION_FAILED->value,
                    'message' => ApiErrorCode::VALIDATION_FAILED->defaultMessage(),
                    'details' => [
                        'fields' => [
                            'email' => ['The email field is invalid.'],
                        ],
                    ],
                ]],
            ]);
    }

    public function test_authentication_and_authorization_exceptions_use_api_error_codes(): void
    {
        $this->getJson('/api/v1/testing/authentication-error')
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');

        $this->getJson('/api/v1/testing/authorization-error')
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'FORBIDDEN')
            ->assertJsonPath('errors.0.message', 'This operation is not allowed.');
    }

    public function test_model_not_found_and_signed_link_exceptions_use_specific_error_codes(): void
    {
        $this->getJson('/api/v1/testing/model-not-found/event')
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'NOT_FOUND');

        $this->getJson('/api/v1/testing/model-not-found/category')
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'NOT_FOUND');

        $this->getJson('/api/v1/email/change/verify/testing-signature')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'EMAIL_CHANGE_LINK_INVALID');
    }

    public function test_unexpected_api_exception_does_not_expose_internal_details(): void
    {
        $this->getJson('/api/v1/testing/unexpected-error')
            ->assertInternalServerError()
            ->assertExactJson([
                'errors' => [[
                    'code' => 'INTERNAL_SERVER_ERROR',
                    'message' => 'An unexpected error occurred.',
                    'details' => [],
                ]],
            ])
            ->assertDontSee('Do not expose this internal detail.');
    }
}
