<?php

namespace Tests\Unit\Models;

use App\Models\User;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public static function contactVerificationStates(): array
    {
        return [
            'neither contact is verified' => [null, null, false],
            'email only is verified' => [Carbon::parse('2026-12-09 00:00:00'), null, true],
            'phone only is verified' => [null, Carbon::parse('2026-12-09 00:00:00'), true],
            'both contacts are verified' => [
                Carbon::parse('2026-12-09 00:00:00'),
                Carbon::parse('2026-12-09 00:00:00'),
                true,
            ],
        ];
    }

    #[DataProvider('contactVerificationStates')]
    public function test_contact_is_verified_if_email_or_phone_is_verified(
        ?Carbon $emailVerifiedAt,
        ?Carbon $phoneVerifiedAt,
        bool $expected
    ): void {
        $user = new User;
        $user->setRawAttributes([
            'email_verified_at' => $emailVerifiedAt,
            'phone_verified_at' => $phoneVerifiedAt,
        ]);

        $this->assertSame($expected, $user->hasVerifiedContact());
    }
}
