<?php

namespace Tests\Unit\Actions\V1\Event;

use App\Actions\V1\Event\EnsureEventGalleryLimit;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use PHPUnit\Framework\TestCase;

class EnsureEventGalleryLimitTest extends TestCase
{
    public function test_it_allows_a_gallery_to_reach_the_five_image_limit(): void
    {
        $result = (new EnsureEventGalleryLimit)->execute(3, 2);

        $this->assertNull($result);
    }

    public function test_it_rejects_a_gallery_that_would_exceed_the_five_image_limit(): void
    {
        try {
            (new EnsureEventGalleryLimit)->execute(5, 1);
            $this->fail('The gallery limit should have been enforced.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::EVENT_IMAGE_LIMIT_EXCEEDED, $exception->errorCode);
        }
    }
}
