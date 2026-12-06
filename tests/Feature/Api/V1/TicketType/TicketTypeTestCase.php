<?php

namespace Tests\Feature\Api\V1\TicketType;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Category;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class TicketTypeTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    protected function makeEvent(
        UserRole $ownerRole = UserRole::ORGANIZER,
        ?User $owner = null,
        EventStatus $status = EventStatus::PUBLISHED
    ): Event {
        static $sequence = 0;
        $sequence++;
        $owner ??= $this->makeUser($ownerRole);
        $category = Category::create([
            'name' => "Ticket Category {$sequence}",
            'slug' => "ticket-category-{$sequence}",
        ]);

        return Event::create([
            'organizer_id' => $owner->id,
            'category_id' => $category->id,
            'title' => "Ticket Event {$sequence}",
            'slug' => "ticket-event-{$sequence}",
            'description' => 'An event used by ticket type feature tests.',
            'location' => 'Main Hall',
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
            'status' => $status,
        ]);
    }

    protected function makeTicketType(Event $event, array $attributes = []): TicketType
    {
        $reservedQuantity = $attributes['reserved_quantity'] ?? null;
        unset($attributes['reserved_quantity']);

        $ticketType = $event->ticketTypes()->create([
            'name' => 'General',
            'description' => 'Standard admission.',
            'price' => 1000,
            'capacity' => 20,
            'sales_start_at' => now()->subHour(),
            'sales_end_at' => now()->addDays(9),
            ...$attributes,
        ]);

        if ($reservedQuantity !== null) {
            $ticketType->forceFill(['reserved_quantity' => $reservedQuantity])->save();
        }

        return $ticketType->refresh();
    }

    protected function makeBookingItem(TicketType $ticketType): BookingItem
    {
        $booking = new Booking;
        $booking->user_id = $this->makeUser(UserRole::CUSTOMER)->id;
        $booking->event_id = $ticketType->event_id;
        $booking->booking_number = 'TEST-BOOKING-'.$ticketType->id;
        $booking->total_amount = $ticketType->price;
        $booking->save();

        return $booking->items()->create([
            'ticket_type_id' => $ticketType->id,
            'quantity' => 1,
            'unit_price' => $ticketType->price,
            'subtotal' => $ticketType->price,
        ]);
    }
}
