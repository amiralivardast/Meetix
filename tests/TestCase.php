<?php

namespace Tests;

use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(Exceptions::class)
            ->shouldRenderJsonWhen(fn () => true);

        TestResponse::macro('assertApiValidationErrors', function (array|string $fields): TestResponse {
            $fieldErrors = $this->json('errors.0.details.fields', []);
            $expectedFields = is_array($fields) ? $fields : [$fields];

            foreach ($expectedFields as $field) {
                Assert::assertArrayHasKey($field, $fieldErrors);
                Assert::assertNotEmpty($fieldErrors[$field]);
            }

            return $this;
        });
    }
}
