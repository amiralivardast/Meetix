<?php

namespace Tests\Feature\Api\V1\UserAccessAudit;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\UserAccessAudit;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexUserAccessAuditsTest extends UserAccessAuditTestCase
{
    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/user-access-audits')->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_list_audit_history(UserRole $role): void
    {
        $this->actingAs($this->makeUser($role));

        $this->getJson('/api/v1/admin/user-access-audits')->assertForbidden();
    }

    public function test_suspended_admin_cannot_list_audit_history(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN, UserStatus::SUSPENDED));

        $this->getJson('/api/v1/admin/user-access-audits')->assertForbidden();
    }

    public function test_admin_lists_audit_entries_newest_first_with_safe_fields(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        $older = $this->makeAudit($actor, $subject, createdAt: '2026-01-01 10:00:00');
        $newer = $this->makeAudit($actor, $subject, createdAt: '2026-01-02 10:00:00');
        $this->actingAs($actor);

        $response = $this->getJson('/api/v1/admin/user-access-audits')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id);

        $this->assertSame([
            'id', 'actor_id', 'subject_id', 'event_type', 'changes', 'created_at',
        ], array_keys($response->json('data.0')));
        $this->assertArrayNotHasKey('password', $response->json('data.0'));
        $this->assertArrayNotHasKey('token', $response->json('data.0'));
    }

    public function test_filters_combine_actor_subject_event_and_date_range(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $otherActor = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        $matching = $this->makeAudit(
            $actor,
            $subject,
            UserAccessAudit::EVENT_ORGANIZER_REQUEST_APPROVED,
            ['role' => ['from' => 'customer', 'to' => 'organizer']],
            '2026-03-15 12:00:00'
        );
        $this->makeAudit($otherActor, $subject, createdAt: '2026-03-15 13:00:00');
        $this->makeAudit($actor, $subject, createdAt: '2026-02-28 13:00:00');
        $this->actingAs($actor);

        $this->getJson('/api/v1/admin/user-access-audits?'.http_build_query([
            'actor_id' => $actor->id,
            'subject_id' => $subject->id,
            'event_type' => UserAccessAudit::EVENT_ORGANIZER_REQUEST_APPROVED,
            'date_from' => '1404-12-10',
            'date_to' => '1405-01-20',
        ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matching->id);
    }

    public function test_date_to_can_be_used_without_date_from(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        $included = $this->makeAudit($actor, $subject, createdAt: '2026-12-10 12:00:00');
        $this->makeAudit($actor, $subject, createdAt: '2026-12-12 12:00:00');
        $this->actingAs($actor);

        $this->getJson('/api/v1/admin/user-access-audits?date_to=1405-09-19')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $included->id);
    }

    public function test_audit_date_range_filters_accept_jalali_dates_with_persian_digits(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        $matching = $this->makeAudit($actor, $subject, createdAt: '2026-12-10 12:00:00');
        $this->makeAudit($actor, $subject, createdAt: '2026-12-11 12:00:00');
        $this->actingAs($actor);

        $this->getJson('/api/v1/admin/user-access-audits?'.http_build_query([
            'date_from' => '۱۴۰۵-۰۹-۱۹',
            'date_to' => '1405-09-19',
        ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matching->id);
    }

    public function test_audit_history_survives_soft_deletion_of_actor_and_subject(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        $audit = $this->makeAudit($actor, $subject);
        $actor->delete();
        $subject->delete();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/admin/user-access-audits')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $audit->id)
            ->assertJsonPath('data.0.actor_id', $actor->id)
            ->assertJsonPath('data.0.subject_id', $subject->id);
    }

    public static function invalidFilters(): array
    {
        return [
            'actor id must be an integer' => [['actor_id' => 'abc'], 'actor_id'],
            'actor id must be positive' => [['actor_id' => 0], 'actor_id'],
            'subject id must be an integer' => [['subject_id' => ['1']], 'subject_id'],
            'unknown event type' => [['event_type' => 'password_changed'], 'event_type'],
            'invalid start date' => [['date_from' => 'not-a-date'], 'date_from'],
            'invalid end date' => [['date_to' => 'not-a-date'], 'date_to'],
            'end date before start date' => [[
                'date_from' => '1405-01-22',
                'date_to' => '1405-01-21',
            ], 'date_to'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_return_validation_errors(array $filters, string $field): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/admin/user-access-audits?'.http_build_query($filters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_index_paginates_audit_entries(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        foreach (range(1, 16) as $_) {
            $this->makeAudit($actor, $subject);
        }
        $this->actingAs($actor);

        $this->getJson('/api/v1/admin/user-access-audits')
            ->assertOk()
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(15, 'data');
    }
}
