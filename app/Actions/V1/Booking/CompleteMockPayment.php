<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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
                throw new ConflictHttpException('This payment cannot be completed.');
            }
            if ($booking->status !== BookingStatus::PENDING || $booking->expires_at?->lessThanOrEqualTo(now())) {
                throw new ConflictHttpException('This booking is no longer payable.');
            }
            if ($succeeds && ! $booking->user?->hasVerifiedContact()) {
                throw ValidationException::withMessages([
                    'contact' => ['Verify your email address or phone number before purchasing tickets.'],
                ]);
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
