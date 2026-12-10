<?php

namespace App\Support\Api;

use RuntimeException;

class ApiErrorException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly ApiErrorCode $errorCode,
        ?string $message = null,
        public readonly array $details = []
    ) {
        parent::__construct($message ?? $errorCode->defaultMessage());
    }

    public static function forField(
        ApiErrorCode $errorCode,
        string $field,
        ?string $fieldMessage = null,
        ?string $message = null
    ): self {
        $fieldMessage ??= $errorCode->defaultMessage();

        return new self(
            $errorCode,
            $message,
            ['fields' => [$field => [$fieldMessage]]]
        );
    }
}
