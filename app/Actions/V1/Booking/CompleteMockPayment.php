<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class CompleteMockPayment
{
    public function __construct(
        private readonly IssueTicketsForConfirmedBooking $issueTickets,
        private readonly ReleaseBookingInventory $releaseInventory
    ) {}

    public function execute(Booking $booking, Payment $payment, bool $succeeds): Payment
    {
        return DB::transaction(function () use ($booking, $payment, $succeeds): Payment {
            $booking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->with('user')
                ->firstOrFail();
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->booking_id !== $booking->id || $payment->status !== PaymentStatus::PENDING) {
                throw new ApiErrorException(ApiErrorCode::PAYMENT_NOT_COMPLETABLE);
            }
            if ($booking->status !== BookingStatus::PENDING || $booking->expires_at?->lessThanOrEqualTo(now())) {
                throw new ApiErrorException(ApiErrorCode::BOOKING_NOT_PAYABLE);
            }
            if ($succeeds && ! $booking->user?->hasVerifiedContact()) {
                throw ApiErrorException::forField(ApiErrorCode::CONTACT_NOT_VERIFIED, 'contact');
            }

            if (! $succeeds) {
                $payment->update(['status' => PaymentStatus::FAILED, 'failure_reason' => 'Mock payment was declined.']);
                $this->releaseInventory->execute($booking);
                $booking->update([
                    'status' => BookingStatus::CANCELLED,
                    'cancelled_at' => now(),
                ]);

                return $payment->refresh();
            }

            $payment->update([
                'status' => PaymentStatus::SUCCESSFUL,
                'paid_at' => now(),
                'failure_reason' => null,
            ]);
            $booking->update(['status' => BookingStatus::CONFIRMED, 'confirmed_at' => now()]);
            $this->issueTickets->execute($booking->refresh());

            return $payment->refresh();
        }, 3);
    }
}
