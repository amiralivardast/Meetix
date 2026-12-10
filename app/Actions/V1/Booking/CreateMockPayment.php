<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateMockPayment
{
    public function execute(Booking $booking): Payment
    {
        return DB::transaction(function () use ($booking): Payment {
            $booking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->with('user')
                ->firstOrFail();

            if (! $booking->user?->hasVerifiedContact()) {
                throw ApiErrorException::forField(ApiErrorCode::CONTACT_NOT_VERIFIED, 'contact');
            }

            if ($booking->status !== BookingStatus::PENDING || $booking->expires_at?->lessThanOrEqualTo(now())) {
                throw new ApiErrorException(ApiErrorCode::BOOKING_NOT_PAYABLE);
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
