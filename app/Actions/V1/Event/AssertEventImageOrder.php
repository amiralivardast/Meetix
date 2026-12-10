<?php

namespace App\Actions\V1\Event;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class AssertEventImageOrder
{
    /**
     * @param  array<string>  $currentImageUlids
     * @param  array<string>  $requestedImageUlids
     */
    public function execute(array $currentImageUlids, array $requestedImageUlids): void
    {
        if (
            count($currentImageUlids) !== count($requestedImageUlids)
            || count(array_unique($requestedImageUlids)) !== count($requestedImageUlids)
            || array_diff($currentImageUlids, $requestedImageUlids) !== []
            || array_diff($requestedImageUlids, $currentImageUlids) !== []
        ) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_IMAGE_ORDER_INVALID, 'image_ulids');
        }
    }
}
