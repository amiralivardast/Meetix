<?php

namespace App\Actions\V1\Event;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class EnsureEventGalleryLimit
{
    public function execute(int $currentCount, int $addedCount): void
    {
        if ($currentCount + $addedCount > 5) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_IMAGE_LIMIT_EXCEEDED, 'images');
        }
    }
}
