<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AdminUserAccessAuditController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AvatarController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\EmailChangeController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\EventFavoriteController;
use App\Http\Controllers\Api\V1\EventImageController;
use App\Http\Controllers\Api\V1\EventSubmissionController;
use App\Http\Controllers\Api\V1\OrganizerRequestController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Api\V1\TicketTypeController;
use App\Http\Controllers\Api\V1\UserVerificationController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {

    // Public routes
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('register');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login');

    Route::post('/forgot-password', [AccountController::class, 'requestPasswordResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::post('/reset-password', [AccountController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('password.update');

    Route::get('/email/verify/{id}/{hash}', [
        UserVerificationController::class,
        'verifyEmail',
    ])->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::get('/email/change/verify/{user}/{hash}', [
        EmailChangeController::class,
        'confirm',
    ])->middleware(['signed', 'throttle:6,1'])
        ->name('email-change.verify');

    // Public Events
    Route::get('/events', [EventController::class, 'index'])
        ->middleware(EnsureUserIsActive::class)
        ->name('events.index');

    Route::get('/events/{event}', [EventController::class, 'show'])
        ->middleware(EnsureUserIsActive::class)
        ->name('events.show');

    // Public Categories
    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware(EnsureUserIsActive::class)
        ->name('categories.index');

    Route::get('/categories/{category}', [CategoryController::class, 'show'])
        ->middleware(EnsureUserIsActive::class)
        ->name('categories.show');

    // Public Ticket Types
    Route::get(
        'events/{event}/ticket-types',
        [TicketTypeController::class, 'index']
    )->middleware(EnsureUserIsActive::class)
        ->name('events.ticket-types.index');

    Route::get(
        'ticket-types/{ticketType}',
        [TicketTypeController::class, 'show']
    )->middleware(EnsureUserIsActive::class)
        ->name('ticket-types.show');

    // Suspended users must still be able to close their accounts.
    Route::delete('/me', [AccountController::class, 'deleteAccount'])
        ->middleware('auth:sanctum')
        ->name('me.delete');

    // Protected routes
    Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {

        Route::post('/logout', [AuthController::class, 'logout'])
            ->name('logout');

        Route::get('/me', [AccountController::class, 'me'])
            ->name('me');

        Route::patch('/me', [AccountController::class, 'updateProfile'])
            ->name('me.update');

        Route::post('/me/email-change', [EmailChangeController::class, 'request'])
            ->middleware('throttle:3,1')
            ->name('me.email-change.request');

        Route::put('/me/password', [AccountController::class, 'changePassword'])
            ->middleware('throttle:5,1')
            ->name('me.password.update');

        Route::post('/me/avatar', [AvatarController::class, 'store'])
            ->name('me.avatar.store');

        Route::delete('/me/avatar', [AvatarController::class, 'destroy'])
            ->name('me.avatar.destroy');

        Route::post('/email/verification-notification', [
            UserVerificationController::class,
            'resendEmailVerification',
        ])->middleware('throttle:6,1')
            ->name('verification.send');

        Route::post('/me/phone-verification', [
            UserVerificationController::class,
            'requestPhoneVerification',
        ])->middleware('throttle:3,1')
            ->name('phone-verification.request');

        Route::post('/me/phone-verification/verify', [
            UserVerificationController::class,
            'verifyPhoneNumber',
        ])->middleware('throttle:6,1')
            ->name('phone-verification.verify');

        Route::post('/organizer-requests', [
            OrganizerRequestController::class,
            'store',
        ])->name('organizer-requests.store');

        Route::get('/organizer-requests', [
            OrganizerRequestController::class,
            'index',
        ])->name('organizer-requests.index');

        Route::get('/organizer-requests/{organizerRequest}', [
            OrganizerRequestController::class,
            'show',
        ])->name('organizer-requests.show');

        Route::patch('/organizer-requests/{organizerRequest}/approve', [
            OrganizerRequestController::class,
            'approve',
        ])->name('organizer-requests.approve');

        Route::patch('/organizer-requests/{organizerRequest}/reject', [
            OrganizerRequestController::class,
            'reject',
        ])->name('organizer-requests.reject');

        Route::delete('/organizer-requests/{organizerRequest}', [
            OrganizerRequestController::class,
            'destroy',
        ])->name('organizer-requests.destroy');

        // Create Event
        Route::post('/events', [EventController::class, 'store'])
            ->name('events.store');

        Route::post('/events/{event}/images', [EventImageController::class, 'store'])
            ->name('events.images.store');

        Route::get('/event-images/{eventImage}', [EventImageController::class, 'show'])
            ->name('event-images.show');

        Route::put('/events/{event}/images/order', [EventImageController::class, 'reorder'])
            ->name('events.images.reorder');

        Route::delete('/events/{event}/images/{eventImage}', [
            EventImageController::class,
            'destroy',
        ])->name('events.images.destroy');

        // Ticket bookings
        Route::post('/events/{event}/bookings', [BookingController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('events.bookings.store');

        Route::get('/events/{event}/bookings', [BookingController::class, 'eventBookings'])
            ->name('events.bookings.index');

        Route::get('/my-bookings', [BookingController::class, 'myBookings'])
            ->name('my-bookings.index');

        Route::get('/bookings/{booking}', [BookingController::class, 'show'])
            ->name('bookings.show');

        Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])
            ->name('bookings.cancel');

        Route::post('/bookings/{booking}/payments', [PaymentController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('bookings.payments.store');

        Route::patch('/bookings/{booking}/payments/{payment}/simulate', [PaymentController::class, 'simulate'])
            ->middleware('throttle:10,1')
            ->name('bookings.payments.simulate');

        // Issued tickets
        Route::get('/my-tickets', [TicketController::class, 'myTickets'])
            ->name('my-tickets.index');

        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])
            ->name('tickets.show');

        // Replace Event
        Route::put('/events/{event}', [EventController::class, 'replace'])
            ->name('events.replace');

        // Update Event
        Route::patch('/events/{event}', [EventController::class, 'update'])
            ->name('events.update');

        // Delete Event
        Route::delete('/events/{event}', [EventController::class, 'destroy'])
            ->name('events.destroy');

        // Event submissions
        Route::get('/my-event-submissions', [
            EventSubmissionController::class,
            'mySubmissions',
        ])->name('event-submissions.mine');

        Route::get('/admin/event-submissions', [
            EventSubmissionController::class,
            'adminIndex',
        ])->name('admin.event-submissions.index');

        Route::get('/event-submissions/{eventSubmission}', [
            EventSubmissionController::class,
            'show',
        ])->name('event-submissions.show');

        Route::patch('/admin/event-submissions/{eventSubmission}/approve', [
            EventSubmissionController::class,
            'approve',
        ])->name('admin.event-submissions.approve');

        Route::patch('/admin/event-submissions/{eventSubmission}/reject', [
            EventSubmissionController::class,
            'reject',
        ])->name('admin.event-submissions.reject');

        // My Events - Organizer and Admin
        Route::get('/my-events', [EventController::class, 'myEvents'])
            ->name('my-events.index');

        // Event Favorites
        Route::get('/my-favorites', [EventFavoriteController::class, 'index'])
            ->name('my-favorites.index');

        Route::post('/events/{event}/favorite', [EventFavoriteController::class, 'store'])
            ->name('events.favorite.store');

        Route::delete('/events/{event}/favorite', [EventFavoriteController::class, 'destroy'])
            ->name('events.favorite.destroy');

        // Admin Events - Admin only
        Route::get('/admin/events', [EventController::class, 'adminIndex'])
            ->name('admin.events.index');

        // Admin User Management
        Route::get('/admin/users', [AdminUserController::class, 'index'])
            ->name('admin.users.index');

        Route::get('/admin/users/{user}', [AdminUserController::class, 'show'])
            ->name('admin.users.show');

        Route::patch('/admin/users/{user}', [AdminUserController::class, 'update'])
            ->name('admin.users.update');

        // Read-only audit history for administrator account access changes
        Route::get('/admin/user-access-audits', [
            AdminUserAccessAuditController::class,
            'index',
        ])->name('admin.user-access-audits.index');

        Route::get('/admin/user-access-audits/{userAccessAudit}', [
            AdminUserAccessAuditController::class,
            'show',
        ])->name('admin.user-access-audits.show');

        // Admin Category Management
        Route::post('/categories', [CategoryController::class, 'store'])
            ->name('categories.store');

        Route::patch('/categories/{category}', [CategoryController::class, 'update'])
            ->name('categories.update');

        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
            ->name('categories.destroy');

        // Protected Ticket Types

        Route::post(
            'events/{event}/ticket-types',
            [TicketTypeController::class, 'store']
        )->name('events.ticket-types.store');

        Route::patch(
            'ticket-types/{ticketType}',
            [TicketTypeController::class, 'update']
        )->name('ticket-types.update');

        Route::delete(
            'ticket-types/{ticketType}',
            [TicketTypeController::class, 'destroy']
        )->name('ticket-types.destroy');
    });
});
