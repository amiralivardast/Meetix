<?php

namespace Tests\Feature\Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_one_active_platform_owner_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $owner = User::query()->where('email', 'platform-owner@meetix.test')->firstOrFail();

        $this->assertSame('Platform Owner', $owner->name);
        $this->assertSame(UserRole::PLATFORM_OWNER, $owner->role);
        $this->assertSame(UserStatus::ACTIVE, $owner->status);
        $this->assertTrue(Hash::check('password', $owner->password));
        $this->assertDatabaseCount('users', 1);
    }
}
