<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Event;
use App\Models\Payment;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class BookingTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    protected function makeEvent(
        ?User $organizer = null,
        EventStatus $status = EventStatus::PUBLISHED,
        array $attributes = []
    ): Event {
        $key = strtolower((string) Str::ulid());
        $organizer ??= $this->makeUser(UserRole::ORGANIZER);
        $category = Category::query()->create([
            'name' => "Booking Category {$key}",
            'slug' => "booking-category-{$key}",
        ]);

        return Event::query()->create([
            'organizer_id' => $organizer->id,
            'category_id' => $category->id,
            'title' => "Booking Event {$key}",
            'slug' => "booking-event-{$key}",
            'description' => 'Event used by booking feature tests.',
            'location' => 'Test venue',
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(3),
            'status' => $status,
            ...$attributes,
        ]);
    }

    protected function makeTicketType(Event $event, array $attributes = []): TicketType
    {
        $reservedQuantity = $attributes['reserved_quantity'] ?? null;
        unset($attributes['reserved_quantity']);

        $ticketType = $event->ticketTypes()->create([
            'name' => 'General admission',
            'description' => 'Standard ticket.',
            'price' => 2500,
            'capacity' => 20,
            'sales_start_at' => now()->subHour(),
            'sales_end_at' => now()->addHours(12),
            'is_active' => true,
            ...$attributes,
        ]);

        if ($reservedQuantity !== null) {
            $ticketType->forceFill(['reserved_quantity' => $reservedQuantity])->save();
        }

        return $ticketType->refresh();
    }

    protected function validPayload(TicketType ...$ticketTypes): array
    {
        return [
            'items' => array_map(fn (TicketType $ticketType) => [
                'ticket_type_ulid' => $ticketType->ulid,
                'quantity' => 2,
            ], $ticketTypes),
        ];
    }

    protected function makeBooking(
        User $customer,
        Event $event,
        array $lines,
        BookingStatus $status = BookingStatus::PENDING,
        mixed $expiresAt = null
    ): Booking {
        $total = collect($lines)->sum(
            fn (array $line) => $line['ticket_type']->price * $line['quantity']
        );

        $booking = Booking::query()->create([
            'user_id' => $customer->id,
            'event_id' => $event->id,
            'booking_number' => strtoupper((string) Str::ulid()),
            'total_amount' => $total,
            'status' => $status,
            'expires_at' => $expiresAt ?? now()->addMinutes(15),
        ]);

        foreach ($lines as $line) {
            $booking->items()->create([
                'ticket_type_id' => $line['ticket_type']->id,
                'quantity' => $line['quantity'],
                'unit_price' => $line['ticket_type']->price,
                'subtotal' => $line['ticket_type']->price * $line['quantity'],
            ]);
            if (in_array($status, [BookingStatus::PENDING, BookingStatus::CONFIRMED], true)) {
                $line['ticket_type']->increment('reserved_quantity', $line['quantity']);
            }
        }

        return $booking->refresh();
    }

    protected function makePendingPayment(Booking $booking): Payment
    {
        return $booking->payments()->create([
            'amount' => $booking->total_amount,
            'method' => PaymentMethod::MOCK,
            'status' => PaymentStatus::PENDING,
            'transaction_id' => 'MOCK-'.Str::upper((string) Str::ulid()),
        ]);
    }
}
