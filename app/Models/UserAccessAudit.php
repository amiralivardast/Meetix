<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAccessAudit extends Model
{
    use HasFactory;

    public const EVENT_ACCESS_UPDATED = 'access_updated';

    public const EVENT_ORGANIZER_REQUEST_APPROVED = 'organizer_request_approved';

    public const EVENT_TYPES = [
        self::EVENT_ACCESS_UPDATED,
        self::EVENT_ORGANIZER_REQUEST_APPROVED,
    ];

    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_id',
        'subject_id',
        'event_type',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }
}
