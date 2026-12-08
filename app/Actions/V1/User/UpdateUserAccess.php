<?php

namespace App\Actions\V1\User;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserAccessAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
                throw ValidationException::withMessages([
                    'user' => ['You are not allowed to change this account.'],
                ]);
            }

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($target->id);

            if (
                ($user->role === UserRole::PLATFORM_OWNER && $actor->role !== UserRole::PLATFORM_OWNER)
                || ($user->role === UserRole::ADMIN && $actor->role !== UserRole::PLATFORM_OWNER)
            ) {
                throw ValidationException::withMessages([
                    'user' => ['Administrator accounts cannot be changed through user management.'],
                ]);
            }

            $role = array_key_exists('role', $attributes)
                ? UserRole::from($attributes['role'])
                : $user->role;
            if (
                $actor->role !== UserRole::PLATFORM_OWNER &&
                in_array($role, [UserRole::ADMIN, UserRole::PLATFORM_OWNER], true)
            ) {
                throw ValidationException::withMessages([
                    'role' => ['Only a platform owner can assign administrator access.'],
                ]);
            }
            $status = array_key_exists('status', $attributes)
                ? UserStatus::from($attributes['status'])
                : $user->status;

            if (
                in_array($role, [UserRole::ADMIN, UserRole::PLATFORM_OWNER], true)
                && $status === UserStatus::SUSPENDED
            ) {
                throw ValidationException::withMessages([
                    'status' => ['An administrator account must remain active.'],
                ]);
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
