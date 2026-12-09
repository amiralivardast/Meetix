<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserAccessAudit;
use App\Policies\CategoryPolicy;
use App\Policies\TicketPolicy;
use App\Policies\UserAccessAuditPolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPasswordNotification::createUrlUsing(function (User $user, string $token): string {
            $frontendUrl = rtrim((string) config('services.frontend_url'), '/');
            $query = http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);

            return "{$frontendUrl}/reset-password?{$query}";
        });

        VerifyEmail::createUrlUsing(function (User $user): string {
            return URL::temporarySignedRoute(
                'api.v1.verification.verify',
                now()->addMinutes(config('auth.verification.expire', 60)),
                [
                    'id' => $user->getKey(),
                    'hash' => sha1($user->getEmailForVerification()),
                ]
            );
        });

        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(UserAccessAudit::class, UserAccessAuditPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
    }
}
