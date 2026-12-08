<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class BookingPolicyTest extends PolicyTestCase
{
    public function test_all_authenticated_roles_can_access_their_own_booking_list(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->assertTrue($this->makePolicyUser($role)->can('viewAny', Booking::class));
        }
    }

    public function test_only_customers_can_create_bookings(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->assertSame(
                $role === UserRole::CUSTOMER,
                $this->makePolicyUser($role)->can('create', Booking::class),
                "Unexpected create permission for {$role->value}."
            );
        }
    }

    public function test_booking_visibility_is_limited_to_customer_admin_or_event_owner(): void
    {
        $booking = new Booking(['user_id' => 10]);
        $event = new Event(['organizer_id' => 20]);
        $booking->setRelation('event', $event);

        $this->assertTrue($this->makePolicyUser(UserRole::ADMIN)->can('view', $booking));
        $this->assertTrue($this->makePolicyUser(UserRole::CUSTOMER, 10)->can('view', $booking));
        $this->assertFalse($this->makePolicyUser(UserRole::CUSTOMER, 11)->can('view', $booking));
        $this->assertTrue($this->makePolicyUser(UserRole::ORGANIZER, 20)->can('view', $booking));
        $this->assertFalse($this->makePolicyUser(UserRole::ORGANIZER, 21)->can('view', $booking));
    }

    public function test_event_booking_list_is_limited_to_admin_and_event_owner(): void
    {
        $event = new Event(['organizer_id' => 20]);

        $this->assertTrue($this->makePolicyUser(UserRole::ADMIN)->can('viewBookings', [Booking::class, $event]));
        $this->assertTrue($this->makePolicyUser(UserRole::ORGANIZER, 20)->can('viewBookings', [Booking::class, $event]));
        $this->assertFalse($this->makePolicyUser(UserRole::ORGANIZER, 21)->can('viewBookings', [Booking::class, $event]));
        $this->assertFalse($this->makePolicyUser(UserRole::CUSTOMER)->can('viewBookings', [Booking::class, $event]));
    }

    public function test_only_booking_owner_and_admin_can_cancel(): void
    {
        $booking = new Booking(['user_id' => 10]);

        $this->assertTrue($this->makePolicyUser(UserRole::ADMIN)->can('cancel', $booking));
        $this->assertTrue($this->makePolicyUser(UserRole::CUSTOMER, 10)->can('cancel', $booking));
        $this->assertFalse($this->makePolicyUser(UserRole::CUSTOMER, 11)->can('cancel', $booking));
        $this->assertFalse($this->makePolicyUser(UserRole::ORGANIZER)->can('cancel', $booking));
    }

    public static function organizerAndCustomerCannotCancelAnotherUsersBooking(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('organizerAndCustomerCannotCancelAnotherUsersBooking')]
    public function test_non_admin_roles_do_not_inherit_booking_cancellation_permission(UserRole $role): void
    {
        $booking = new Booking(['user_id' => 10]);

        $this->assertFalse($this->makePolicyUser($role, 11)->can('cancel', $booking));
    }
}
