<?php

namespace App\Actions\V1\Auth;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Password;

class RequestPasswordResetLink
{
    public function execute(string $email): void
    {
        Password::sendResetLink([
            'email' => $email,
            'email_verified_at' => static function (Builder $query): void {
                $query->whereNotNull('email_verified_at');
            },
        ]);
    }
}
