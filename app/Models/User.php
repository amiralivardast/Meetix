<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Notifications\QueuedPasswordReset;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $pending_email
 * @property string|null $phone
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $phone_verified_at
 * @property string|null $avatar_path
 * @property UserRole $role
 * @property UserStatus $status
 * @property Carbon|null $created_at
 */
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    use HasApiTokens, HasFactory, MustVerifyEmailTrait, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->role->hasAdminAccess()
            && $this->status === UserStatus::ACTIVE;
    }

    public function organizerRequests(): HasMany
    {
        return $this->hasMany(OrganizerRequest::class);
    }

    public function reviewedOrganizerRequests(): HasMany
    {
        return $this->hasMany(
            OrganizerRequest::class,
            'reviewed_by'
        );
    }

    public function organizedEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'organizer_id');
    }

    public function approvedEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'approved_by');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function favoriteEvents(): BelongsToMany
    {
        return $this->belongsToMany(
            Event::class,
            'event_favorites',
            'user_id',
            'event_id'
        )->withPivot('created_at');
    }

    public function submittedEventSubmissions(): HasMany
    {
        return $this->hasMany(EventSubmission::class, 'submitted_by');
    }

    public function reviewedEventSubmissions(): HasMany
    {
        return $this->hasMany(EventSubmission::class, 'reviewed_by');
    }

    public function accessAudits(): HasMany
    {
        return $this->hasMany(UserAccessAudit::class, 'subject_id');
    }

    public function recordedAccessAudits(): HasMany
    {
        return $this->hasMany(UserAccessAudit::class, 'actor_id');
    }

    public function phoneVerificationCodes(): HasMany
    {
        return $this->hasMany(PhoneVerificationCode::class);
    }

    public function hasVerifiedContact(): bool
    {
        return $this->hasVerifiedEmail() || $this->phone_verified_at !== null;
    }

    /**
     * Queue the password reset email so mail provider failures cannot affect the API response.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedPasswordReset($token));
    }
}
