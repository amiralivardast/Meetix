<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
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
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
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
}
