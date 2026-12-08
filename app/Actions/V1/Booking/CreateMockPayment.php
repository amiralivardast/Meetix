<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CreateMockPayment
{
    public function execute(Booking $booking): Payment
    {
        return DB::transaction(function () use ($booking): Payment {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($booking->status !== BookingStatus::PENDING || $booking->expires_at?->lessThanOrEqualTo(now())) {
                throw new ConflictHttpException('This booking is no longer payable.');
            }

            return $booking->payments()->where('status', PaymentStatus::PENDING)->lockForUpdate()->first()
                ?? $booking->payments()->create([
                    'amount' => $booking->total_amount,
                    'method' => PaymentMethod::MOCK,
                    'status' => PaymentStatus::PENDING,
                    'transaction_id' => 'MOCK-'.Str::upper((string) Str::ulid()),
                ]);
        }, 3);
    }
}
