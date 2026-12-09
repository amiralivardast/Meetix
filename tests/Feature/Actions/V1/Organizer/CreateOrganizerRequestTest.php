<?php

namespace Tests\Feature\Actions\V1\Organizer;

use App\Actions\V1\Organizer\CreateOrganizerRequest;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest as OrganizerRequestModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\OrganizerRequest\OrganizerRequestTestCase;

class CreateOrganizerRequestTest extends OrganizerRequestTestCase
{
    public function test_it_creates_a_pending_request_for_a_customer(): void
    {
        $customer = $this->makeUserWithVerifiedPhone();

        $request = $this->app->make(CreateOrganizerRequest::class)->execute(
            $customer,
            ['message' => $this->validMessage()]
        );

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->status);
        $this->assertSame($customer->id, $request->user_id);
        $this->assertSame($this->validMessage(), $request->message);
        $this->assertDatabaseCount('organizer_requests', 1);
    }

    public function test_it_rejects_a_second_pending_request_without_creating_another(): void
    {
        $customer = $this->makeUserWithVerifiedPhone();
        $existing = $this->makeOrganizerRequest($customer);

        try {
            $this->app->make(CreateOrganizerRequest::class)->execute(
                $customer,
                ['message' => $this->validMessage()]
            );
            $this->fail('A second pending organizer request was created.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'You already have a pending organizer request.',
                $exception->errors()['request'][0]
            );
        }

        $this->assertSame(OrganizerRequestStatus::PENDING, $existing->fresh()->status);
        $this->assertDatabaseCount('organizer_requests', 1);
    }

    public static function terminalRequestStatusesAllowResubmission(): array
    {
        return [
            'rejected' => [OrganizerRequestStatus::REJECTED],
            'cancelled' => [OrganizerRequestStatus::CANCELLED],
        ];
    }

    #[DataProvider('terminalRequestStatusesAllowResubmission')]
    public function test_it_creates_a_new_request_after_a_rejected_or_cancelled_request(
        OrganizerRequestStatus $status
    ): void {
        $customer = $this->makeUserWithVerifiedPhone();
        $previous = $this->makeOrganizerRequest($customer, $status);

        $created = $this->app->make(CreateOrganizerRequest::class)->execute(
            $customer,
            ['message' => $this->validMessage()]
        );

        $this->assertNotSame($previous->id, $created->id);
        $this->assertSame(OrganizerRequestStatus::PENDING, $created->status);
        $this->assertSame($status, $previous->fresh()->status);
        $this->assertSame(2, OrganizerRequestModel::query()->count());
    }

    public function test_it_rechecks_the_locked_users_role_before_creating_a_request(): void
    {
        $customer = $this->makeUser();

        DB::table('users')
            ->where('id', $customer->id)
            ->update(['role' => UserRole::ORGANIZER->value]);

        try {
            $this->app->make(CreateOrganizerRequest::class)->execute(
                $customer,
                ['message' => $this->validMessage()]
            );
            $this->fail('A user who is no longer a customer created a request.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Only customers can request organizer access.',
                $exception->errors()['role'][0]
            );
        }

        $this->assertDatabaseCount('organizer_requests', 0);
    }
}
