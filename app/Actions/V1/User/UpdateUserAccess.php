<?php

namespace App\Actions\V1\User;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserAccessAudit;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class UpdateUserAccess
{
    public function __construct(
        private readonly RecordUserAccessAudit $recordAudit,
        private readonly RejectPendingOrganizerRequestsAfterRoleChange $rejectOrganizerRequests
    ) {}

    public function execute(
        User $actor,
        User $target,
        array $attributes,
        string $auditEventType = UserAccessAudit::EVENT_ACCESS_UPDATED
    ): User {
        return DB::transaction(function () use ($actor, $target, $attributes, $auditEventType) {
            $actor = User::query()->findOrFail($actor->id);

            if (
                ! $actor->role->hasAdminAccess()
                || $actor->status !== UserStatus::ACTIVE
                || $actor->is($target)
            ) {
                throw ApiErrorException::forField(ApiErrorCode::USER_ACCESS_CHANGE_NOT_ALLOWED, 'user');
            }

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($target->id);

            if (
                ($user->role === UserRole::PLATFORM_OWNER && $actor->role !== UserRole::PLATFORM_OWNER)
                || ($user->role === UserRole::ADMIN && $actor->role !== UserRole::PLATFORM_OWNER)
            ) {
                throw ApiErrorException::forField(ApiErrorCode::ADMIN_ACCOUNT_PROTECTED, 'user');
            }

            $role = array_key_exists('role', $attributes)
                ? UserRole::from($attributes['role'])
                : $user->role;
            if (
                $actor->role !== UserRole::PLATFORM_OWNER &&
                in_array($role, [UserRole::ADMIN, UserRole::PLATFORM_OWNER], true)
            ) {
                throw ApiErrorException::forField(ApiErrorCode::PLATFORM_OWNER_REQUIRED, 'role');
            }
            $status = array_key_exists('status', $attributes)
                ? UserStatus::from($attributes['status'])
                : $user->status;

            if (
                in_array($role, [UserRole::ADMIN, UserRole::PLATFORM_OWNER], true)
                && $status === UserStatus::SUSPENDED
            ) {
                throw ApiErrorException::forField(ApiErrorCode::ADMIN_MUST_REMAIN_ACTIVE, 'status');
            }

            $roleChanged = $role !== $user->role;
            $statusChanged = $status !== $user->status;
            $changes = [];

            if ($roleChanged) {
                $changes['role'] = [
                    'from' => $user->role->value,
                    'to' => $role->value,
                ];
            }

            if ($statusChanged) {
                $changes['status'] = [
                    'from' => $user->status->value,
                    'to' => $status->value,
                ];
            }

            if ($changes !== []) {
                $user->role = $role;
                $user->status = $status;
                $user->save();
            }

            if ($roleChanged || $status === UserStatus::SUSPENDED) {
                $user->tokens()->delete();
            }

            if ($roleChanged) {
                $this->rejectOrganizerRequests->execute($user, $actor);
            }

            if ($changes !== []) {
                $this->recordAudit->execute($actor, $user, $changes, $auditEventType);
            }

            return $user->refresh();
        });
    }
}
