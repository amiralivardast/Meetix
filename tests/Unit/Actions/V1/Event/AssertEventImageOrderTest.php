<?php

namespace Tests\Unit\Actions\V1\Event;

use App\Actions\V1\Event\AssertEventImageOrder;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AssertEventImageOrderTest extends TestCase
{
    public function test_it_accepts_any_permutation_of_the_exact_gallery_images(): void
    {
        $result = (new AssertEventImageOrder)->execute(['first', 'second'], ['second', 'first']);

        $this->assertNull($result);
    }

    public static function invalidOrders(): array
    {
        return [
            'missing image' => [['first', 'second'], ['first']],
            'unknown image' => [['first', 'second'], ['first', 'third']],
            'duplicate image' => [['first', 'second'], ['first', 'first']],
        ];
    }

    #[DataProvider('invalidOrders')]
    public function test_it_rejects_an_order_that_is_not_an_exact_permutation(
        array $currentImageUlids,
        array $requestedImageUlids
    ): void {
        try {
            (new AssertEventImageOrder)->execute($currentImageUlids, $requestedImageUlids);
            $this->fail('The invalid image order should have been rejected.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::EVENT_IMAGE_ORDER_INVALID, $exception->errorCode);
        }
    }
}
