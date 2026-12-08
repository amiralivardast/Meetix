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
use Illuminate\Support\Facades\Gate;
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
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(UserAccessAudit::class, UserAccessAuditPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
    }
}
