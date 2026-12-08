<?php

namespace Tests\Feature\Api\V1\Ticket;

use App\Enums\UserRole;

class MyTicketsTest extends TicketTestCase
{
    public function test_customer_only_sees_tickets_for_their_own_bookings(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $otherCustomer = $this->makeUser(UserRole::CUSTOMER);
        $own = $this->makeIssuedTicket($customer)['ticket'];
        $other = $this->makeIssuedTicket($otherCustomer)['ticket'];

        $this->actingAs($customer)
            ->getJson('/api/v1/my-tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ticket_code', $own->ticket_code)
            ->assertJsonMissingPath('data.1')
            ->assertJsonMissing(['ticket_code' => $other->ticket_code]);
    }

    public function test_empty_ticket_list_returns_an_empty_data_array(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->getJson('/api/v1/my-tickets')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_ticket_list_is_paginated_and_does_not_expose_internal_ticket_ids(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        for ($index = 0; $index < 16; $index++) {
            $this->makeIssuedTicket($customer);
        }

        $response = $this->actingAs($customer)
            ->getJson('/api/v1/my-tickets')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15);

        foreach (array_slice($response->json('data'), 0, 1) as $ticketData) {
            $this->assertArrayNotHasKey('id', $ticketData);
            $this->assertArrayHasKey('ticket_code', $ticketData);
        }
    }

    public function test_guest_cannot_list_tickets(): void
    {
        $this->getJson('/api/v1/my-tickets')->assertUnauthorized();
    }
}
