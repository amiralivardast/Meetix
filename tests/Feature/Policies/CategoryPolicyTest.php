<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Models\Category;
use Illuminate\Support\Facades\Gate;

class CategoryPolicyTest extends PolicyTestCase
{
    public function test_only_admin_can_view_inactive_categories(): void
    {
        $category = new Category(['is_active' => false]);

        foreach (UserRole::cases() as $role) {
            $this->assertSame(
                $role === UserRole::ADMIN,
                $this->makePolicyUser($role)->can('view', $category),
                "Unexpected inactive-category visibility for {$role->value}."
            );
        }

        $this->assertFalse(Gate::forUser(null)->allows('viewAnyInactive', Category::class));

        foreach (UserRole::cases() as $role) {
            $this->assertSame(
                $role === UserRole::ADMIN,
                $this->makePolicyUser($role)->can('viewAnyInactive', Category::class)
            );
        }
    }

    public function test_only_admin_can_update_or_delete_categories(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = $this->makePolicyUser($role);
            $expected = $role === UserRole::ADMIN;

            $this->assertSame($expected, $user->can('updateAny', Category::class));
            $this->assertSame($expected, $user->can('deleteAny', Category::class));
        }
    }
}
