<?php

namespace Tests\Feature\Actions\V1\Organizer;

use App\Actions\V1\Organizer\CreateOrganizerRequest;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest as OrganizerRequestModel;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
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
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::ORGANIZER_REQUEST_ALREADY_PENDING, $exception->errorCode);
            $this->assertSame(409, $exception->errorCode->httpStatus());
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
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::ORGANIZER_REQUEST_CUSTOMER_ONLY, $exception->errorCode);
            $this->assertSame(403, $exception->errorCode->httpStatus());
        }

        $this->assertDatabaseCount('organizer_requests', 0);
    }
}
