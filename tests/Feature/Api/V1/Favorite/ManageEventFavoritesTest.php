<?php

namespace Tests\Feature\Api\V1\Favorite;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\Event\EventTestCase;

class ManageEventFavoritesTest extends EventTestCase
{
    public function test_guest_cannot_list_add_or_remove_favorites(): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event);

        $this->getJson('/api/v1/my-favorites')->assertUnauthorized();
        $this->postJson("/api/v1/events/{$event->slug}/favorite")->assertUnauthorized();
        $this->deleteJson("/api/v1/events/{$event->slug}/favorite")->assertUnauthorized();
    }

    public static function authenticatedRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('authenticatedRoles')]
    public function test_authenticated_roles_can_add_a_public_event_to_their_favorites(UserRole $role): void
    {
        $user = $this->makeUser($role);
        $event = $this->makeEvent();
        $this->makeTicketType($event);
        $this->actingAs($user);

        $this->postJson("/api/v1/events/{$event->slug}/favorite")
            ->assertCreated()
            ->assertJsonPath('message', 'Event added to favorites.')
            ->assertJsonPath('data.id', $event->id);

        $this->assertDatabaseHas('event_favorites', [
            'user_id' => $user->id,
            'event_id' => $event->id,
        ]);
    }

    public function test_adding_an_event_twice_is_idempotent(): void
    {
        $user = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $this->makeTicketType($event);
        $this->actingAs($user);

        $this->postJson("/api/v1/events/{$event->slug}/favorite")->assertCreated();
        $this->postJson("/api/v1/events/{$event->slug}/favorite")
            ->assertOk()
            ->assertJsonPath('message', 'Event is already in favorites.');

        $this->assertDatabaseCount('event_favorites', 1);
    }

    public static function nonPublicStatuses(): array
    {
        return [
            'pending' => [EventStatus::PENDING],
            'rejected' => [EventStatus::REJECTED],
            'cancelled' => [EventStatus::CANCELLED],
            'completed' => [EventStatus::COMPLETED],
        ];
    }

    #[DataProvider('nonPublicStatuses')]
    public function test_non_public_events_cannot_be_added_to_favorites(EventStatus $status): void
    {
        $event = $this->makeEvent(status: $status);
        $this->makeTicketType($event);
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->postJson("/api/v1/events/{$event->slug}/favorite")
            ->assertNotFound();

        $this->assertDatabaseCount('event_favorites', 0);
    }

    public function test_public_event_without_an_active_ticket_type_cannot_be_favorited(): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event, ['is_active' => false]);
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->postJson("/api/v1/events/{$event->slug}/favorite")
            ->assertNotFound();

        $this->assertDatabaseCount('event_favorites', 0);
    }

    public function test_user_sees_only_their_currently_public_favorites(): void
    {
        $user = $this->makeUser(UserRole::CUSTOMER);
        $otherUser = $this->makeUser(UserRole::CUSTOMER);
        $ownFavorite = $this->makeEvent();
        $this->makeTicketType($ownFavorite);
        $hiddenFavorite = $this->makeEvent(status: EventStatus::CANCELLED);
        $this->makeTicketType($hiddenFavorite);
        $otherUsersFavorite = $this->makeEvent();
        $this->makeTicketType($otherUsersFavorite);
        $user->favoriteEvents()->attach([$ownFavorite->id, $hiddenFavorite->id]);
        $otherUser->favoriteEvents()->attach($otherUsersFavorite->id);
        $this->actingAs($user);

        $this->getJson('/api/v1/my-favorites')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownFavorite->id)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_user_can_remove_a_favorite_even_after_the_event_is_cancelled(): void
    {
        $user = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $this->makeTicketType($event);
        $user->favoriteEvents()->attach($event->id);
        $event->update(['status' => EventStatus::CANCELLED]);
        $this->actingAs($user);

        $this->deleteJson("/api/v1/events/{$event->slug}/favorite")
            ->assertOk()
            ->assertJsonPath('message', 'Event removed from favorites.');

        $this->assertDatabaseMissing('event_favorites', [
            'user_id' => $user->id,
            'event_id' => $event->id,
        ]);
    }

    public function test_user_cannot_remove_another_users_favorite(): void
    {
        $owner = $this->makeUser(UserRole::CUSTOMER);
        $otherUser = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $owner->favoriteEvents()->attach($event->id);
        $this->actingAs($otherUser);

        $this->deleteJson("/api/v1/events/{$event->slug}/favorite")
            ->assertNotFound();

        $this->assertDatabaseHas('event_favorites', [
            'user_id' => $owner->id,
            'event_id' => $event->id,
        ]);
    }
}
