<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_update_requires_authentication(): void
    {
        $this->patchJson('/api/v1/me', ['name' => 'Updated Name'])
            ->assertUnauthorized();
    }

    public function test_avatar_upload_requires_authentication(): void
    {
        $this->withHeaders(['Accept' => 'application/json'])
            ->post('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('avatar.png'),
            ])->assertUnauthorized();
    }

    public function test_authenticated_user_can_update_their_name(): void
    {
        $user = User::factory()->create([
            'name' => 'Original Name',
            'email' => 'profile-update@example.test',
        ]);
        $token = $user->createToken('profile-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', ['name' => 'Updated Name'])
            ->assertOk()
            ->assertJsonPath('message', 'Profile updated successfully.')
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.email', 'profile-update@example.test');

        $this->assertSame('Updated Name', $user->fresh()->name);
    }

    public function test_authenticated_user_can_update_name_and_phone_without_changing_email(): void
    {
        $user = User::factory()->create([
            'email' => 'old-profile@example.test',
            'phone' => '09111111111',
        ]);
        $token = $user->createToken('contact-profile-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', [
                'name' => 'Updated Name',
                'phone' => '09222222222',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.email', 'old-profile@example.test')
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.phone', '09222222222')
            ->assertJsonPath('data.phone_verified', false);

        $user->refresh();
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('old-profile@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('09222222222', $user->phone);
        $this->assertNull($user->phone_verified_at);
    }

    public static function acceptedIranianPhoneFormats(): array
    {
        return [
            'local digits' => ['09123456789'],
            'Persian digits' => ['۰۹۱۲۳۴۵۶۷۸۹'],
            'Arabic digits' => ['٠٩١٢٣٤٥٦٧٨٩'],
            'spaced local digits' => ['09 123 456 789'],
            'hyphenated local digits' => ['09-123-456-789'],
            'international plus prefix' => ['+98 912 345 6789'],
            'international zero prefix' => ['0098-912-345-6789'],
            'Persian digits with separators' => ['۰۹۱۲-۳۴۵ ۶۷۸۹'],
        ];
    }

    #[DataProvider('acceptedIranianPhoneFormats')]
    public function test_profile_update_normalizes_supported_iranian_phone_formats(
        string $phone
    ): void {
        $user = User::factory()->create(['phone' => null]);
        $token = $user->createToken('normalized-phone-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', ['phone' => $phone])
            ->assertOk()
            ->assertJsonPath('data.phone', '09123456789');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '09123456789',
        ]);
    }

    public function test_clearing_phone_is_allowed_and_resets_phone_verification(): void
    {
        $user = User::factory()->create([
            'phone' => '09111111111',
            'phone_verified_at' => now(),
        ]);
        $token = $user->createToken('clear-phone')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', ['phone' => null])
            ->assertOk()
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.phone_verified', false);

        $this->assertNull($user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_profile_endpoint_rejects_email_changes_without_modifying_the_account(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'old-email@example.test',
            'phone' => '09111111111',
            'phone_verified_at' => now(),
        ]);
        $token = $user->createToken('email-only-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', ['email' => 'new-email@example.test'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.email.0', 'The email field is prohibited.');

        $user->refresh();
        $this->assertSame('old-email@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->phone_verified_at);
        Notification::assertNothingSent();
    }

    public function test_changing_only_phone_keeps_email_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'phone' => '09111111111',
            'phone_verified_at' => now(),
        ]);
        $token = $user->createToken('phone-only-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', ['phone' => '09222222222'])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.phone_verified', false);

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->phone_verified_at);
        Notification::assertNothingSent();
    }

    public function test_submitting_unchanged_contact_information_preserves_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'same-profile@example.test',
            'phone' => '09111111111',
            'phone_verified_at' => now(),
        ]);
        $token = $user->createToken('unchanged-contact')->plainTextToken;
        $emailVerifiedAt = $user->email_verified_at;
        $phoneVerifiedAt = $user->phone_verified_at;

        $this->withToken($token)
            ->patchJson('/api/v1/me', [
                'phone' => '+98 911-111-1111',
            ])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.phone_verified', true);

        $user->refresh();
        $this->assertSame($emailVerifiedAt->toISOString(), $user->email_verified_at->toISOString());
        $this->assertSame($phoneVerifiedAt->toISOString(), $user->phone_verified_at->toISOString());
        Notification::assertNothingSent();
    }

    public static function invalidProfileContactFields(): array
    {
        return [
            'phone missing Iranian 09 prefix' => [['phone' => '9123456789'], 'phone', 'The phone field format is invalid.'],
            'phone too short' => [['phone' => '0912345678'], 'phone', 'The phone field format is invalid.'],
            'phone too long' => [['phone' => '091234567890'], 'phone', 'The phone field format is invalid.'],
            'phone contains non-digits' => [['phone' => '09abcdefgh1'], 'phone', 'The phone field format is invalid.'],
            'phone already used in international format' => [['phone' => '+98 922-222-2222'], 'phone', 'The phone has already been taken.'],
        ];
    }

    #[DataProvider('invalidProfileContactFields')]
    public function test_invalid_or_duplicate_contact_details_are_rejected_without_profile_changes(
        array $payload,
        string $field,
        string $message
    ): void {
        Notification::fake();
        $user = User::factory()->create([
            'name' => 'Original Name',
            'email' => 'original-profile@example.test',
            'phone' => '09111111111',
            'phone_verified_at' => now(),
        ]);
        User::factory()->create([
            'email' => 'taken@example.test',
            'phone' => '09222222222',
        ]);
        $token = $user->createToken('invalid-contact-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', [
                'name' => 'Changed Name',
                ...$payload,
            ])
            ->assertUnprocessable()
            ->assertApiValidationErrors($field)
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $user->refresh();
        $this->assertSame('Original Name', $user->name);
        $this->assertSame('original-profile@example.test', $user->email);
        $this->assertSame('09111111111', $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        Notification::assertNothingSent();
    }

    public static function protectedProfileAttributes(): array
    {
        return [
            'role' => ['role', UserRole::ADMIN->value, 'The role field is prohibited.'],
            'status' => ['status', UserStatus::SUSPENDED->value, 'The status field is prohibited.'],
            'email verification timestamp' => ['email_verified_at', now()->toISOString(), 'The email verified at field is prohibited.'],
            'phone verification timestamp' => ['phone_verified_at', now()->toISOString(), 'The phone verified at field is prohibited.'],
        ];
    }

    #[DataProvider('protectedProfileAttributes')]
    public function test_profile_update_rejects_protected_attributes(
        string $field,
        string $value,
        string $message
    ): void {
        $user = User::factory()->create([
            'name' => 'Original Name',
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);
        $token = $user->createToken('protected-profile-field')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', [
                'name' => 'Attempted Change',
                $field => $value,
            ])
            ->assertUnprocessable()
            ->assertApiValidationErrors($field)
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $user->refresh();
        $this->assertSame('Original Name', $user->name);
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertSame(UserStatus::ACTIVE, $user->status);
        $this->assertNull($user->avatar_path);
    }

    public function test_user_can_upload_a_profile_image_with_a_unique_stored_name(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $token = $user->createToken('avatar-upload')->plainTextToken;

        $response = $this->withToken($token)
            ->post('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('same-name.png'),
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Profile image updated successfully.');

        $avatarPath = $user->fresh()->avatar_path;

        $this->assertNotNull($avatarPath);
        $this->assertStringStartsWith('avatars/'.$user->getKey().'/', $avatarPath);
        $this->assertMatchesRegularExpression(
            '/^avatars\/'.$user->getKey().'\/[0-9a-f-]{36}\.png$/',
            $avatarPath
        );
        Storage::disk('public')->assertExists($avatarPath);
        $this->assertSame(
            Storage::disk('public')->url($avatarPath),
            $response->json('data.avatar_url')
        );
    }

    public function test_user_without_verified_email_or_phone_can_upload_a_profile_image(): void
    {
        Storage::fake('public');
        $user = User::factory()->unverified()->create(['phone' => null]);
        $token = $user->createToken('unverified-avatar-owner')->plainTextToken;

        $this->withToken($token)
            ->post('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('avatar.png'),
            ])
            ->assertOk();

        $this->assertIsString($user->fresh()->avatar_path);
    }

    public function test_avatar_files_with_the_same_client_filename_remain_separate_between_users(): void
    {
        Storage::fake('public');
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $firstToken = $firstUser->createToken('first-avatar-owner')->plainTextToken;
        $secondToken = $secondUser->createToken('second-avatar-owner')->plainTextToken;

        $this->withToken($firstToken)->post('/api/v1/me/avatar', [
            'avatar' => UploadedFile::fake()->image('same-name.png'),
        ])->assertOk();
        Auth::forgetGuards();
        $this->flushHeaders();
        $this->withToken($secondToken)->post('/api/v1/me/avatar', [
            'avatar' => UploadedFile::fake()->image('same-name.png'),
        ])->assertOk();

        $firstPath = $firstUser->fresh()->avatar_path;
        $secondPath = $secondUser->fresh()->avatar_path;
        $this->assertIsString($firstPath);
        $this->assertIsString($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertStringStartsWith('avatars/'.$firstUser->getKey().'/', $firstPath);
        $this->assertStringStartsWith('avatars/'.$secondUser->getKey().'/', $secondPath);
        Storage::disk('public')->assertExists($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }

    public function test_replacing_a_profile_image_uses_a_new_name_and_removes_the_previous_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $token = $user->createToken('avatar-replacement')->plainTextToken;

        $this->withToken($token)->post('/api/v1/me/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.png'),
        ])->assertOk();
        $previousPath = $user->fresh()->avatar_path;

        $this->withToken($token)->post('/api/v1/me/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.png'),
        ])->assertOk();
        $currentPath = $user->fresh()->avatar_path;

        $this->assertNotSame($previousPath, $currentPath);
        Storage::disk('public')->assertMissing($previousPath);
        Storage::disk('public')->assertExists($currentPath);
    }

    public function test_user_can_remove_their_profile_image(): void
    {
        Storage::fake('public');
        $avatarPath = 'avatars/1/old-avatar.png';
        Storage::disk('public')->put($avatarPath, 'image');
        $user = User::factory()->create(['avatar_path' => $avatarPath]);
        $token = $user->createToken('avatar-removal')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me/avatar')
            ->assertOk()
            ->assertJsonPath('message', 'Profile image removed successfully.')
            ->assertJsonPath('data.avatar_url', null);

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($avatarPath);
    }

    public function test_non_image_files_are_rejected_without_changing_the_profile_image(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_path' => null]);
        $token = $user->createToken('invalid-avatar')->plainTextToken;

        $this->withToken($token)
            ->post('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->create('document.txt', 10, 'text/plain'),
            ])
            ->assertUnprocessable()
            ->assertApiValidationErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertDirectoryEmpty('avatars/'.$user->getKey());
    }

    public function test_avatar_upload_rejects_files_over_two_megabytes_without_replacing_current_image(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $oldPath = 'avatars/'.$user->getKey().'/old-avatar.png';
        Storage::disk('public')->put($oldPath, 'old-avatar');
        $user->forceFill(['avatar_path' => $oldPath])->save();
        $token = $user->createToken('oversized-avatar')->plainTextToken;

        $this->withToken($token)
            ->post('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('large.png')->size(2049),
            ])
            ->assertUnprocessable()
            ->assertApiValidationErrors('avatar');

        $this->assertSame($oldPath, $user->fresh()->avatar_path);
        Storage::disk('public')->assertExists($oldPath);
        $this->assertSame(
            [$oldPath],
            Storage::disk('public')->allFiles('avatars/'.$user->getKey())
        );
    }

    public function test_avatar_at_the_two_megabyte_limit_is_accepted(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $token = $user->createToken('maximum-size-avatar')->plainTextToken;

        $this->withToken($token)
            ->post('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('maximum.png')->size(2048),
            ])
            ->assertOk();

        $avatarPath = $user->fresh()->avatar_path;
        $this->assertIsString($avatarPath);
        Storage::disk('public')->assertExists($avatarPath);
    }

    public function test_avatar_upload_requires_a_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $token = $user->createToken('missing-avatar')->plainTextToken;

        $this->withToken($token)
            ->post('/api/v1/me/avatar')
            ->assertUnprocessable()
            ->assertApiValidationErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertDirectoryEmpty('avatars/'.$user->getKey());
    }

    public function test_removing_an_avatar_when_none_exists_is_idempotent(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_path' => null]);
        $token = $user->createToken('remove-missing-avatar')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me/avatar')
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null);

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertDirectoryEmpty('avatars/'.$user->getKey());
    }

    public static function invalidNames(): array
    {
        return [
            'no profile fields' => [
                [],
                'profile',
                'Provide at least one profile field to update.',
            ],
            'not a string' => [
                ['name' => 42],
                'name',
                'The name field must be a string.',
            ],
            'too short' => [
                ['name' => 'A'],
                'name',
                'The name field must be at least 2 characters.',
            ],
            'too long' => [
                ['name' => str_repeat('A', 256)],
                'name',
                'The name field must not be greater than 255 characters.',
            ],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_name_is_rejected_without_changing_the_profile(
        array $payload,
        string $field,
        string $message
    ): void {
        $user = User::factory()->create(['name' => 'Original Name']);
        $token = $user->createToken('invalid-profile-update')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/me', $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors($field)
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $this->assertSame('Original Name', $user->fresh()->name);
    }
}
