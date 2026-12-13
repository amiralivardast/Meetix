<?php

namespace App\Support\Documentation;

use App\Support\Api\ApiErrorCode;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

class ApiRouteCatalog
{
    private const API_CONTROLLER_NAMESPACE = 'App\\Http\\Controllers\\Api\\V1\\';

    /** @var array<string, string> */
    private const CONTROLLER_SECTIONS = [
        'AccountController' => 'account',
        'AuthController' => 'account',
        'AvatarController' => 'account',
        'EmailChangeController' => 'account',
        'UserVerificationController' => 'account',
        'AdminUserAccessAuditController' => 'users',
        'AdminUserController' => 'users',
        'CategoryController' => 'categories',
        'EventController' => 'events',
        'EventFavoriteController' => 'events',
        'EventImageController' => 'events',
        'EventSubmissionController' => 'events',
        'OrganizerRequestController' => 'organizers',
        'BookingController' => 'booking',
        'PaymentController' => 'booking',
        'TicketController' => 'booking',
        'TicketTypeController' => 'booking',
    ];

    /** @var array<string, int> */
    private const OPERATION_ORDER = [
        'api.v1.me' => 10,
        'api.v1.me.update' => 20,
        'api.v1.login' => 30,
        'api.v1.register' => 40,
        'api.v1.logout' => 50,
        'api.v1.me.avatar.store' => 60,
        'api.v1.me.avatar.destroy' => 70,
        'api.v1.me.email-change.request' => 80,
        'api.v1.email-change.verify' => 90,
        'api.v1.verification.send' => 100,
        'api.v1.verification.verify' => 110,
        'api.v1.phone-verification.request' => 120,
        'api.v1.phone-verification.verify' => 130,
        'api.v1.me.password.update' => 140,
        'api.v1.password.email' => 150,
        'api.v1.password.update' => 160,
        'api.v1.me.delete' => 170,
        'api.v1.admin.users.index' => 10,
        'api.v1.admin.users.show' => 20,
        'api.v1.admin.users.update' => 30,
        'api.v1.admin.user-access-audits.index' => 40,
        'api.v1.admin.user-access-audits.show' => 50,
        'api.v1.categories.index' => 10,
        'api.v1.categories.show' => 20,
        'api.v1.categories.store' => 30,
        'api.v1.categories.update' => 40,
        'api.v1.categories.destroy' => 50,
        'api.v1.events.index' => 10,
        'api.v1.events.show' => 20,
        'api.v1.my-favorites.index' => 30,
        'api.v1.events.favorite.store' => 40,
        'api.v1.events.favorite.destroy' => 50,
        'api.v1.my-events.index' => 60,
        'api.v1.events.store' => 70,
        'api.v1.events.update' => 80,
        'api.v1.events.replace' => 90,
        'api.v1.events.destroy' => 100,
        'api.v1.event-images.show' => 110,
        'api.v1.events.images.store' => 120,
        'api.v1.events.images.reorder' => 130,
        'api.v1.events.images.destroy' => 140,
        'api.v1.event-submissions.mine' => 150,
        'api.v1.event-submissions.show' => 160,
        'api.v1.admin.event-submissions.index' => 170,
        'api.v1.admin.event-submissions.approve' => 180,
        'api.v1.admin.event-submissions.reject' => 190,
        'api.v1.admin.events.index' => 200,
        'api.v1.organizer-requests.store' => 10,
        'api.v1.organizer-requests.index' => 20,
        'api.v1.organizer-requests.show' => 30,
        'api.v1.organizer-requests.destroy' => 40,
        'api.v1.organizer-requests.approve' => 50,
        'api.v1.organizer-requests.reject' => 60,
        'api.v1.events.ticket-types.index' => 10,
        'api.v1.ticket-types.show' => 20,
        'api.v1.events.bookings.store' => 30,
        'api.v1.my-bookings.index' => 40,
        'api.v1.bookings.show' => 50,
        'api.v1.bookings.cancel' => 60,
        'api.v1.bookings.payments.store' => 70,
        'api.v1.bookings.payments.simulate' => 80,
        'api.v1.my-tickets.index' => 90,
        'api.v1.tickets.show' => 100,
        'api.v1.events.bookings.index' => 110,
        'api.v1.events.ticket-types.store' => 120,
        'api.v1.ticket-types.update' => 130,
        'api.v1.ticket-types.destroy' => 140,
    ];

    /** @var array<string, string> */
    private const SECTION_TITLES = [
        'account' => 'حساب و ورود',
        'users' => 'مدیریت کاربران',
        'categories' => 'دسته‌بندی‌ها',
        'events' => 'رویدادها',
        'organizers' => 'درخواست‌های برگزارکنندگی',
        'booking' => 'رزرو، پرداخت و بلیت',
        'other' => 'سایر روت‌ها',
    ];

    /** @var array<string, list<int>> */
    private const SUCCESS_STATUSES = [
        'api.v1.register' => [201],
        'api.v1.events.store' => [201],
        'api.v1.categories.store' => [201],
        'api.v1.organizer-requests.store' => [201],
        'api.v1.events.bookings.store' => [201],
        'api.v1.bookings.payments.store' => [201],
        'api.v1.events.ticket-types.store' => [201],
        'api.v1.password.email' => [202],
        'api.v1.me.email-change.request' => [202],
        'api.v1.phone-verification.request' => [202],
        'api.v1.events.images.store' => [200, 202],
        'api.v1.events.images.destroy' => [200, 202],
        'api.v1.events.images.reorder' => [200, 202],
        'api.v1.events.favorite.store' => [200, 201],
        'api.v1.verification.send' => [200, 202],
    ];

    /** @var array<string, string> */
    private const OPERATION_TITLES = [
        'api.v1.admin.event-submissions.index' => 'درخواست‌های رویداد',
        'api.v1.admin.event-submissions.approve' => 'تأیید درخواست',
        'api.v1.admin.event-submissions.reject' => 'رد درخواست',
        'api.v1.admin.events.index' => 'رویدادها',
        'api.v1.admin.user-access-audits.index' => 'تاریخچهٔ دسترسی',
        'api.v1.admin.user-access-audits.show' => 'جزئیات تغییر دسترسی',
        'api.v1.admin.users.index' => 'کاربران',
        'api.v1.admin.users.show' => 'جزئیات کاربر',
        'api.v1.admin.users.update' => 'تغییر دسترسی کاربر',
        'api.v1.bookings.show' => 'نمایش جزئیات رزرو',
        'api.v1.bookings.cancel' => 'لغو رزرو',
        'api.v1.bookings.payments.store' => 'ایجاد پرداخت آزمایشی',
        'api.v1.bookings.payments.simulate' => 'شبیه‌سازی پرداخت',
        'api.v1.categories.index' => 'فهرست دسته‌بندی‌ها',
        'api.v1.categories.store' => 'ساخت دسته‌بندی',
        'api.v1.categories.show' => 'نمایش یک دسته‌بندی',
        'api.v1.categories.update' => 'ویرایش دسته‌بندی',
        'api.v1.categories.destroy' => 'حذف دسته‌بندی',
        'api.v1.email-change.verify' => 'تأیید تغییر ایمیل',
        'api.v1.verification.send' => 'ارسال مجدد ایمیل تأیید',
        'api.v1.verification.verify' => 'تأیید ایمیل',
        'api.v1.event-images.show' => 'نمایش تصویر رویداد',
        'api.v1.event-submissions.show' => 'نمایش یک درخواست رویداد',
        'api.v1.events.index' => 'فهرست رویدادهای منتشرشده',
        'api.v1.events.store' => 'ساخت یا ارسال رویداد',
        'api.v1.events.show' => 'نمایش جزئیات رویداد',
        'api.v1.events.replace' => 'جایگزینی کامل رویداد',
        'api.v1.events.update' => 'ویرایش رویداد',
        'api.v1.events.destroy' => 'لغو رویداد',
        'api.v1.events.bookings.store' => 'ساخت رزرو برای رویداد',
        'api.v1.events.bookings.index' => 'فهرست رزروهای رویداد',
        'api.v1.events.favorite.store' => 'افزودن به علاقه‌مندی‌ها',
        'api.v1.events.favorite.destroy' => 'حذف از علاقه‌مندی‌ها',
        'api.v1.events.images.store' => 'افزودن تصویر به رویداد',
        'api.v1.events.images.reorder' => 'مرتب‌سازی تصاویر رویداد',
        'api.v1.events.images.destroy' => 'حذف تصویر از رویداد',
        'api.v1.events.ticket-types.index' => 'فهرست انواع بلیت رویداد',
        'api.v1.events.ticket-types.store' => 'ایجاد نوع بلیت رویداد',
        'api.v1.password.email' => 'ارسال لینک بازیابی رمز',
        'api.v1.login' => 'ورود',
        'api.v1.logout' => 'خروج از حساب',
        'api.v1.me.delete' => 'حذف حساب کاربری',
        'api.v1.me' => 'پروفایل من',
        'api.v1.me.update' => 'ویرایش پروفایل',
        'api.v1.me.avatar.store' => 'بارگذاری تصویر پروفایل',
        'api.v1.me.avatar.destroy' => 'حذف تصویر پروفایل',
        'api.v1.me.email-change.request' => 'درخواست تغییر ایمیل',
        'api.v1.me.password.update' => 'تغییر رمز عبور',
        'api.v1.phone-verification.request' => 'درخواست کد تأیید تلفن',
        'api.v1.phone-verification.verify' => 'تأیید شماره تلفن',
        'api.v1.my-bookings.index' => 'رزروهای من',
        'api.v1.event-submissions.mine' => 'درخواست‌های رویداد من',
        'api.v1.my-events.index' => 'رویدادهای من',
        'api.v1.my-favorites.index' => 'علاقه‌مندی‌ها',
        'api.v1.my-tickets.index' => 'بلیت‌های من',
        'api.v1.organizer-requests.store' => 'ثبت درخواست',
        'api.v1.organizer-requests.index' => 'فهرست درخواست‌ها',
        'api.v1.organizer-requests.show' => 'جزئیات درخواست',
        'api.v1.organizer-requests.approve' => 'تأیید درخواست',
        'api.v1.organizer-requests.reject' => 'رد درخواست',
        'api.v1.organizer-requests.destroy' => 'لغو درخواست',
        'api.v1.register' => 'ثبت‌نام کاربر',
        'api.v1.password.update' => 'ثبت رمز عبور جدید',
        'api.v1.ticket-types.show' => 'جزئیات نوع بلیت',
        'api.v1.ticket-types.update' => 'ویرایش نوع بلیت',
        'api.v1.ticket-types.destroy' => 'حذف نوع بلیت',
        'api.v1.tickets.show' => 'نمایش یک بلیت صادرشده',
    ];

    /** @var array<string, list<string>> */
    private const OPERATION_ERROR_CODES = [
        'api.v1.login' => ['INVALID_CREDENTIALS', 'ACCOUNT_INACTIVE'],
        'api.v1.password.update' => ['PASSWORD_RESET_LINK_INVALID'],
        'api.v1.me.password.update' => ['CURRENT_PASSWORD_INVALID'],
        'api.v1.email-change.verify' => ['EMAIL_CHANGE_LINK_INVALID', 'EMAIL_NO_LONGER_AVAILABLE'],
        'api.v1.me.email-change.request' => ['EMAIL_UNCHANGED', 'EMAIL_ALREADY_IN_USE'],
        'api.v1.verification.verify' => ['EMAIL_VERIFICATION_LINK_INVALID'],
        'api.v1.phone-verification.request' => ['PHONE_REQUIRED', 'PHONE_ALREADY_VERIFIED', 'PHONE_NOT_VERIFIABLE'],
        'api.v1.phone-verification.verify' => ['PHONE_VERIFICATION_CODE_INVALID'],
        'api.v1.events.store' => ['EVENT_CATEGORY_INACTIVE', 'EVENT_IMAGE_LIMIT_EXCEEDED'],
        'api.v1.events.show' => ['EVENT_NOT_FOUND'],
        'api.v1.events.replace' => [
            'EVENT_NOT_EDITABLE',
            'EVENT_ALREADY_HAS_PENDING_SUBMISSION',
            'PENDING_EVENT_SUBMISSION_NOT_FOUND',
            'EVENT_CATEGORY_INACTIVE',
            'TICKET_TYPES_UNAVAILABLE',
            'TICKET_CAPACITY_BELOW_RESERVED',
            'PENDING_SUBMISSION_MUST_BE_RESOLVED',
        ],
        'api.v1.events.update' => [
            'EVENT_NOT_EDITABLE',
            'EVENT_ALREADY_HAS_PENDING_SUBMISSION',
            'PENDING_EVENT_SUBMISSION_NOT_FOUND',
            'EVENT_CATEGORY_INACTIVE',
            'TICKET_TYPES_UNAVAILABLE',
            'TICKET_CAPACITY_BELOW_RESERVED',
            'PENDING_SUBMISSION_MUST_BE_RESOLVED',
        ],
        'api.v1.events.destroy' => ['EVENT_NOT_CANCELLABLE'],
        'api.v1.events.bookings.store' => [
            'CONTACT_NOT_VERIFIED',
            'EVENT_NOT_BOOKABLE',
            'PENDING_BOOKING_EXISTS',
            'TICKET_TYPES_UNAVAILABLE',
            'TICKET_TYPE_NOT_ON_SALE',
            'INSUFFICIENT_TICKET_INVENTORY',
            'BOOKING_AMOUNT_LIMIT_EXCEEDED',
        ],
        'api.v1.events.favorite.store' => ['EVENT_NOT_FOUND', 'VALIDATION_FAILED'],
        'api.v1.events.favorite.destroy' => ['NOT_FOUND'],
        'api.v1.events.images.store' => ['EVENT_IMAGE_LIMIT_EXCEEDED'],
        'api.v1.events.images.reorder' => ['EVENT_IMAGE_ORDER_INVALID'],
        'api.v1.events.images.destroy' => [
            'EVENT_IMAGE_NOT_FOUND',
            'PENDING_SUBMISSION_MUST_BE_RESOLVED',
        ],
        'api.v1.events.ticket-types.index' => ['EVENT_NOT_FOUND'],
        'api.v1.events.ticket-types.store' => ['TICKET_TYPE_CHANGES_NOT_ALLOWED'],
        'api.v1.bookings.cancel' => ['BOOKING_NOT_CANCELLABLE'],
        'api.v1.bookings.payments.store' => ['CONTACT_NOT_VERIFIED', 'BOOKING_NOT_PAYABLE'],
        'api.v1.bookings.payments.simulate' => [
            'PAYMENT_NOT_COMPLETABLE',
            'BOOKING_NOT_PAYABLE',
            'CONTACT_NOT_VERIFIED',
            'EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE',
        ],
        'api.v1.categories.update' => ['CATEGORY_IN_USE'],
        'api.v1.categories.destroy' => ['CATEGORY_IN_USE'],
        'api.v1.organizer-requests.store' => [
            'ORGANIZER_REQUEST_CUSTOMER_ONLY',
            'ORGANIZER_PHONE_NOT_VERIFIED',
            'ORGANIZER_REQUEST_ALREADY_PENDING',
        ],
        'api.v1.organizer-requests.approve' => [
            'ORGANIZER_REQUEST_ALREADY_REVIEWED',
            'ORGANIZER_USER_NOT_ELIGIBLE',
        ],
        'api.v1.organizer-requests.reject' => ['ORGANIZER_REQUEST_ALREADY_REVIEWED'],
        'api.v1.organizer-requests.destroy' => ['ORGANIZER_REQUEST_NOT_CANCELLABLE'],
        'api.v1.admin.users.update' => [
            'USER_ACCESS_CHANGE_NOT_ALLOWED',
            'ADMIN_ACCOUNT_PROTECTED',
            'PLATFORM_OWNER_REQUIRED',
            'ADMIN_MUST_REMAIN_ACTIVE',
        ],
        'api.v1.admin.event-submissions.approve' => [
            'EVENT_SUBMISSION_NOT_ACTIONABLE',
            'EVENT_SELF_APPROVAL_FORBIDDEN',
            'EVENT_CATEGORY_INACTIVE',
            'TICKET_TYPES_UNAVAILABLE',
            'TICKET_CAPACITY_BELOW_RESERVED',
            'DUPLICATE_SUBMISSION_IMAGES',
            'SUBMISSION_IMAGES_UNAVAILABLE',
        ],
        'api.v1.admin.event-submissions.reject' => ['EVENT_SUBMISSION_NOT_ACTIONABLE'],
        'api.v1.ticket-types.update' => [
            'TICKET_TYPE_CHANGES_NOT_ALLOWED',
            'TICKET_CAPACITY_BELOW_RESERVED',
        ],
        'api.v1.ticket-types.destroy' => [
            'TICKET_TYPE_CHANGES_NOT_ALLOWED',
            'TICKET_TYPE_HAS_BOOKINGS',
        ],
    ];

    /** @var array<string, string> */
    private const ERROR_FIELDS = [
        'INVALID_CREDENTIALS' => 'email',
        'CURRENT_PASSWORD_INVALID' => 'current_password',
        'PASSWORD_RESET_LINK_INVALID' => 'token',
        'EMAIL_CHANGE_LINK_INVALID' => 'email',
        'EMAIL_NO_LONGER_AVAILABLE' => 'email',
        'EMAIL_UNCHANGED' => 'email',
        'EMAIL_ALREADY_IN_USE' => 'email',
        'PHONE_REQUIRED' => 'phone',
        'PHONE_ALREADY_VERIFIED' => 'phone',
        'PHONE_NOT_VERIFIABLE' => 'phone',
        'PHONE_VERIFICATION_CODE_INVALID' => 'code',
        'EVENT_NOT_BOOKABLE' => 'event',
        'EVENT_NOT_EDITABLE' => 'event',
        'EVENT_NOT_CANCELLABLE' => 'event',
        'EVENT_ALREADY_HAS_PENDING_SUBMISSION' => 'event',
        'PENDING_EVENT_SUBMISSION_NOT_FOUND' => 'event',
        'EVENT_CATEGORY_INACTIVE' => 'category_id',
        'EVENT_IMAGE_LIMIT_EXCEEDED' => 'images',
        'EVENT_IMAGE_ORDER_INVALID' => 'image_ulids',
        'PENDING_SUBMISSION_MUST_BE_RESOLVED' => 'event',
        'DUPLICATE_SUBMISSION_IMAGES' => 'images',
        'SUBMISSION_IMAGES_UNAVAILABLE' => 'images',
        'CONTACT_NOT_VERIFIED' => 'contact',
        'TICKET_TYPE_NOT_ON_SALE' => 'items',
        'INSUFFICIENT_TICKET_INVENTORY' => 'items',
        'BOOKING_AMOUNT_LIMIT_EXCEEDED' => 'items',
        'TICKET_TYPE_CHANGES_NOT_ALLOWED' => 'event',
        'TICKET_TYPE_HAS_BOOKINGS' => 'ticket_type',
        'CATEGORY_IN_USE' => 'category',
        'ORGANIZER_REQUEST_ALREADY_PENDING' => 'request',
        'ORGANIZER_REQUEST_NOT_CANCELLABLE' => 'organizer_request',
        'ORGANIZER_REQUEST_ALREADY_REVIEWED' => 'request',
        'ORGANIZER_USER_NOT_ELIGIBLE' => 'user',
        'ORGANIZER_REQUEST_CUSTOMER_ONLY' => 'role',
        'ORGANIZER_PHONE_NOT_VERIFIED' => 'phone',
        'USER_ACCESS_CHANGE_NOT_ALLOWED' => 'user',
        'ADMIN_ACCOUNT_PROTECTED' => 'user',
        'PLATFORM_OWNER_REQUIRED' => 'role',
        'ADMIN_MUST_REMAIN_ACTIVE' => 'status',
    ];

    /** @var array<class-string<FormRequest>, array<string, list<string>>> */
    private const FORM_REQUEST_FIELDS = [
        \App\Http\Requests\Api\V1\Auth\ChangePasswordRequest::class => [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Auth\LoginRequest::class => [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Auth\RegisterRequest::class => [
            'name' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Auth\RequestPasswordResetLinkRequest::class => [
            'email' => ['required', 'email'],
        ],
        \App\Http\Requests\Api\V1\Auth\ResetPasswordRequest::class => [
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Booking\SimulateMockPaymentRequest::class => [
            'succeeds' => ['required', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\Booking\StoreBookingRequest::class => [
            'items' => ['required', 'array'],
            'items.*' => ['required', 'array'],
            'items.*.ticket_type_ulid' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer'],
        ],
        \App\Http\Requests\Api\V1\Booking\StoreMockPaymentRequest::class => [
            'succeeds' => ['sometimes', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\Category\IndexCategoriesRequest::class => [
            'search' => ['sometimes', 'string'],
        ],
        \App\Http\Requests\Api\V1\Category\StoreCategoryRequest::class => [
            'name' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\Category\UpdateCategoryRequest::class => [
            'name' => ['sometimes', 'required', 'string'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\Event\AddEventImagesRequest::class => [
            'images' => ['required', 'array'],
            'images.*' => ['required', 'image', 'file'],
        ],
        \App\Http\Requests\Api\V1\Event\DeleteEventImageRequest::class => [],
        \App\Http\Requests\Api\V1\Event\IndexEventsRequest::class => [
            'search' => ['sometimes', 'string'],
            'category_id' => ['sometimes', 'integer'],
            'location' => ['sometimes', 'string'],
            'start_from' => ['sometimes', 'date'],
            'start_to' => ['sometimes', 'date'],
            'status' => ['sometimes', 'string'],
            'organizer_id' => ['sometimes', 'integer'],
        ],
        \App\Http\Requests\Api\V1\Event\RejectEventRequest::class => [
            'rejection_reason' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Event\ReorderEventImagesRequest::class => [
            'image_ulids' => ['required', 'array'],
            'image_ulids.*' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Event\ReplaceEventRequest::class => [
            'category_id' => ['required', 'integer'],
            'title' => ['required', 'string'],
            'description' => ['required', 'string'],
            'location' => ['required', 'string'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date'],
            'ticket_types' => ['required', 'array'],
            'ticket_types.*.id' => ['sometimes', 'nullable', 'integer'],
            'ticket_types.*.name' => ['required', 'string'],
            'ticket_types.*.description' => ['nullable', 'string'],
            'ticket_types.*.price' => ['required', 'integer'],
            'ticket_types.*.capacity' => ['required', 'integer'],
            'ticket_types.*.sales_start_at' => ['required', 'date'],
            'ticket_types.*.sales_end_at' => ['required', 'date'],
            'ticket_types.*.is_active' => ['sometimes', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\Event\StoreEventRequest::class => [
            'category_id' => ['required', 'integer'],
            'title' => ['required', 'string'],
            'description' => ['required', 'string'],
            'location' => ['required', 'string'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date'],
            'images' => ['sometimes', 'array'],
            'images.*' => ['required', 'image', 'file'],
            'ticket_types' => ['required', 'array'],
            'ticket_types.*.id' => ['prohibited'],
            'ticket_types.*.name' => ['required', 'string'],
            'ticket_types.*.description' => ['nullable', 'string'],
            'ticket_types.*.price' => ['required', 'integer'],
            'ticket_types.*.capacity' => ['required', 'integer'],
            'ticket_types.*.sales_start_at' => ['required', 'date'],
            'ticket_types.*.sales_end_at' => ['required', 'date'],
            'ticket_types.*.is_active' => ['sometimes', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\Event\UpdateEventRequest::class => [
            'category_id' => ['sometimes', 'required', 'integer'],
            'title' => ['sometimes', 'required', 'string'],
            'description' => ['sometimes', 'required', 'string'],
            'location' => ['sometimes', 'required', 'string'],
            'start_at' => ['sometimes', 'required', 'date'],
            'end_at' => ['sometimes', 'required', 'date'],
            'ticket_types' => ['sometimes', 'required', 'array'],
            'ticket_types.*.id' => ['present', 'nullable', 'integer'],
            'ticket_types.*.name' => ['required', 'string'],
            'ticket_types.*.description' => ['nullable', 'string'],
            'ticket_types.*.price' => ['required', 'integer'],
            'ticket_types.*.capacity' => ['required', 'integer'],
            'ticket_types.*.sales_start_at' => ['required', 'date'],
            'ticket_types.*.sales_end_at' => ['required', 'date'],
            'ticket_types.*.is_active' => ['sometimes', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\EventSubmission\IndexEventSubmissionsRequest::class => [
            'status' => ['sometimes', 'string'],
            'type' => ['sometimes', 'string'],
            'search' => ['sometimes', 'string'],
        ],
        \App\Http\Requests\Api\V1\Organizer\RejectOrganizerRequest::class => [
            'rejection_reason' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\Organizer\StoreOrganizerRequest::class => [
            'message' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\TicketType\StoreTicketTypeRequest::class => [
            'name' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'integer'],
            'capacity' => ['required', 'integer'],
            'sales_start_at' => ['required', 'date'],
            'sales_end_at' => ['required', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ],
        \App\Http\Requests\Api\V1\User\DeleteAccountRequest::class => [
            'current_password' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\User\IndexUsersRequest::class => [
            'search' => ['sometimes', 'string'],
            'role' => ['sometimes', 'string'],
            'status' => ['sometimes', 'string'],
        ],
        \App\Http\Requests\Api\V1\User\RequestEmailChangeRequest::class => [
            'email' => ['required', 'string', 'email'],
        ],
        \App\Http\Requests\Api\V1\User\RequestPhoneVerificationRequest::class => [],
        \App\Http\Requests\Api\V1\User\UpdateAvatarRequest::class => [
            'avatar' => ['required', 'image', 'file'],
        ],
        \App\Http\Requests\Api\V1\User\UpdateProfileRequest::class => [
            'name' => ['sometimes', 'required', 'string'],
            'phone' => ['sometimes', 'nullable', 'string'],
        ],
        \App\Http\Requests\Api\V1\User\UpdateUserRequest::class => [
            'role' => ['sometimes', 'required', 'string'],
            'status' => ['sometimes', 'required', 'string'],
        ],
        \App\Http\Requests\Api\V1\User\VerifyPhoneNumberRequest::class => [
            'code' => ['required', 'string'],
        ],
        \App\Http\Requests\Api\V1\UserAccessAudit\IndexUserAccessAuditsRequest::class => [
            'actor_id' => ['sometimes', 'integer'],
            'subject_id' => ['sometimes', 'integer'],
            'event_type' => ['sometimes', 'string'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date'],
        ],
        \App\Http\Requests\Api\V1\TicketType\UpdateTicketTypeRequest::class => [
            'name' => ['sometimes', 'required', 'string'],
            'description' => ['sometimes', 'nullable', 'string'],
            'price' => ['sometimes', 'required', 'integer'],
            'capacity' => ['sometimes', 'required', 'integer'],
            'sales_start_at' => ['sometimes', 'required', 'date'],
            'sales_end_at' => ['sometimes', 'required', 'date'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ],
    ];

    /** @return list<array{id: string, title: string, operations: list<array<string, mixed>>}> */
    public function controllerGroups(): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with(
                (string) $route->getAction('controller'),
                self::API_CONTROLLER_NAMESPACE
            ))
            ->flatMap(fn (Route $route): array => $this->operationsForRoute($route))
            ->groupBy(fn (array $routeOperation): string => self::CONTROLLER_SECTIONS[
                class_basename($routeOperation['controller'])
            ] ?? 'other')
            ->sortBy(fn (Collection $routeOperations, string $section) => array_search(
                $section,
                array_keys(self::SECTION_TITLES),
                true
            ))
            ->map(fn (Collection $routeOperations, string $section): array => [
                'id' => 'routes-'.$section,
                'title' => self::SECTION_TITLES[$section],
                'operations' => $routeOperations
                    ->pluck('operation')
                    ->sortBy(fn (array $operation): int => self::OPERATION_ORDER[
                        $operation['route_name']
                    ] ?? PHP_INT_MAX)
                    ->map(function (array $operation): array {
                        unset($operation['route_name']);

                        return $operation;
                    })
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /** @return list<array{controller: string, operation: array<string, mixed>}> */
    private function operationsForRoute(Route $route): array
    {
        $action = (string) $route->getAction('controller');
        [$controller, $method] = explode('@', $action, 2);
        $formRequestClass = $this->formRequestClass($controller, $method);
        $requestFields = $this->requestFields($formRequestClass);
        $routeName = (string) ($route->getName() ?? "{$controller}@{$method}");
        $operationTitle = self::OPERATION_TITLES[$routeName] ?? Str::headline($method);
        $routeAddress = "/{$route->uri()}";
        $hasTruncatedAddress = Str::length($operationTitle) + strlen($routeAddress) > 48;
        $routeSuffix = Str::after($routeAddress, '/api/v1');
        $displayAddress = $hasTruncatedAddress
            ? '…'.Str::substr($routeSuffix, -28)
            : $routeAddress;
        $hasCompactTitle = Str::length($operationTitle) > 24;
        $pathParameters = $this->pathParameters($route);
        $queryParameters = $this->queryParameters($route, $requestFields);
        $bodyParameters = $this->bodyParameters($route, $requestFields);
        $responses = $this->responsesForRoute(
            $route,
            $controller,
            $method,
            $routeName,
            $formRequestClass,
            $pathParameters,
            [...$queryParameters, ...$bodyParameters]
        );
        $responseGroups = collect($responses)
            ->groupBy('status')
            ->map(fn (Collection $group, int|string $status): array => [
                'status' => (int) $status,
                'responses' => $group->values()->all(),
            ])
            ->values()
            ->all();
        $responseSearchText = collect($responses)
            ->flatMap(fn (array $response): array => array_filter([
                $response['code'],
                (string) $response['status'],
                'HTTP '.$response['status'],
                $response['message'],
            ]))
            ->unique()
            ->values()
            ->implode(' ');

        return collect($route->methods())
            ->reject(fn (string $httpMethod): bool => in_array($httpMethod, ['HEAD', 'OPTIONS'], true))
            ->map(fn (string $httpMethod): array => [
                'controller' => $controller,
                'operation' => [
                    'route_name' => $routeName,
                    'title' => $operationTitle,
                    'action' => class_basename($controller).'::'.$method,
                    'address' => $routeAddress,
                    'display_address' => $displayAddress,
                    'has_truncated_address' => $hasTruncatedAddress,
                    'has_compact_title' => $hasCompactTitle,
                    'method' => $httpMethod,
                    'response_search_text' => $responseSearchText,
                    'body_parameters' => $bodyParameters,
                    'media_type' => $this->requestMediaType($bodyParameters),
                    'response_groups' => collect($responseGroups)
                        ->map(fn (array $group): array => [
                            ...$group,
                            'key' => Str::slug($routeName.'-'.$httpMethod.'-'.$group['status']),
                        ])
                        ->all(),
                ],
            ])
            ->all();
    }

    /** @return class-string<FormRequest>|null */
    private function formRequestClass(string $controller, string $method): ?string
    {
        $reflection = new ReflectionMethod($controller, $method);

        foreach ($reflection->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $class = $type->getName();

            if (is_subclass_of($class, FormRequest::class)) {
                return $class;
            }
        }

        return null;
    }

    /** @return array<string, list<string>> */
    private function requestFields(?string $formRequestClass): array
    {
        if ($formRequestClass === null) {
            return [];
        }

        return self::FORM_REQUEST_FIELDS[$formRequestClass] ?? [];
    }

    /** @return list<array{name: string, type: string, required: string}> */
    private function pathParameters(Route $route): array
    {
        return collect($route->parameterNames())
            ->map(fn (string $name): array => [
                'name' => $name,
                'type' => $this->pathParameterType($name),
                'required' => 'اجباری',
            ])
            ->all();
    }

    /** @param array<string, list<string>> $requestFields
     *  @return list<array{name: string, type: string, required: string}>
     */
    private function queryParameters(Route $route, array $requestFields): array
    {
        if (! in_array('GET', $route->methods(), true)) {
            return [];
        }

        $fields = $this->documentFields($requestFields);

        if ($this->isPaginatedRoute($route)) {
            $fields['page'] = ['sometimes', 'integer'];
        }

        return $this->fieldDocumentation($fields);
    }

    /** @param array<string, list<string>> $requestFields
     *  @return list<array{name: string, type: string, required: string}>
     */
    private function bodyParameters(Route $route, array $requestFields): array
    {
        if (in_array('GET', $route->methods(), true)) {
            return [];
        }

        return $this->fieldDocumentation($this->documentFields($requestFields));
    }

    /** @param array<string, list<string>> $fields
     *  @return array<string, list<string>>
     */
    private function documentFields(array $fields): array
    {
        return collect($fields)
            ->reject(fn (array $rules): bool => in_array('prohibited', $rules, true))
            ->all();
    }

    /** @param array<string, list<string>> $fields
     *  @return list<array{name: string, type: string, required: string}>
     */
    private function fieldDocumentation(array $fields): array
    {
        return collect($fields)
            ->map(fn (array $rules, string $name): array => [
                'name' => $name,
                'type' => $this->fieldType($rules),
                'required' => $this->fieldRequiredness($rules),
            ])
            ->values()
            ->all();
    }

    /** @param list<string> $rules */
    private function fieldType(array $rules): string
    {
        return match (true) {
            in_array('image', $rules, true), in_array('file', $rules, true) => 'file',
            in_array('array', $rules, true) => 'array',
            in_array('boolean', $rules, true) => 'boolean',
            in_array('integer', $rules, true) => 'integer',
            in_array('numeric', $rules, true), in_array('decimal', $rules, true) => 'number',
            in_array('date', $rules, true) => 'datetime',
            in_array('email', $rules, true) => 'email',
            in_array('string', $rules, true) => 'string',
            default => 'string',
        };
    }

    /** @param list<string> $rules */
    private function fieldRequiredness(array $rules): string
    {
        if (in_array('sometimes', $rules, true)) {
            return 'اختیاری';
        }

        if (in_array('required', $rules, true) || in_array('present', $rules, true)) {
            return 'اجباری';
        }

        return 'اختیاری';
    }

    private function pathParameterType(string $name): string
    {
        return match ($name) {
            'event', 'category' => 'slug',
            'eventImage', 'eventSubmission', 'ticketType', 'organizerRequest' => 'ULID',
            'booking' => 'booking_number',
            'payment' => 'transaction_id',
            'ticket' => 'ticket_code',
            'user', 'id' => 'integer',
            'hash' => 'string',
            default => 'string',
        };
    }

    private function isPaginatedRoute(Route $route): bool
    {
        $routeName = (string) $route->getName();

        return Str::endsWith($routeName, ['.index', '.mine']);
    }

    /** @return list<array{code: string, label: string, status: int, message: string, response: string, content_type: string}> */
    private function errorsForRoute(
        Route $route,
        string $controller,
        string $method,
        string $routeName,
        ?string $formRequestClass,
        array $pathParameters,
        array $inputParameters
    ): array {
        $codes = [];
        $middleware = collect($route->gatherMiddleware())->map(
            fn (string $item): string => Str::before($item, ':')
        );

        if (
            $middleware->contains(fn (string $item): bool => $item === Authenticate::class || $item === 'auth')
            || collect($route->gatherMiddleware())->contains(fn (string $item): bool => str_starts_with($item, 'auth:'))
        ) {
            $codes['UNAUTHENTICATED'] = true;
        }

        if ($middleware->contains(\App\Http\Middleware\EnsureUserIsActive::class)) {
            $codes['ACCOUNT_INACTIVE'] = true;
        }

        if (
            $middleware->contains(ThrottleRequests::class)
            || $middleware->contains(ThrottleRequestsWithRedis::class)
            || collect($route->gatherMiddleware())->contains(fn (string $item): bool => str_starts_with($item, 'throttle:'))
        ) {
            $codes['TOO_MANY_REQUESTS'] = true;
        }

        if ($formRequestClass !== null && $inputParameters !== []) {
            $codes['VALIDATION_FAILED'] = true;
        }

        if ($this->methodContainsAuthorization($controller, $method, $formRequestClass)) {
            $codes['FORBIDDEN'] = true;
        }

        if ($pathParameters !== []) {
            $notFoundCode = $this->notFoundCodeForPathParameters($pathParameters, $routeName);

            if ($notFoundCode !== null) {
                $codes[$notFoundCode] = true;
            }
        }

        $codes['INTERNAL_SERVER_ERROR'] = true;

        foreach (self::OPERATION_ERROR_CODES[$routeName] ?? [] as $code) {
            $codes[$code] = true;
        }

        return collect(array_keys($codes))
            ->map(fn (string $code): ApiErrorCode => ApiErrorCode::from($code))
            ->sortBy(fn (ApiErrorCode $code): string => sprintf('%03d:%s', $code->httpStatus(), $code->value))
            ->map(fn (ApiErrorCode $code): array => $this->errorDocumentation(
                $code,
                $routeName,
                $inputParameters
            ))
            ->values()
            ->all();
    }

    /** @return list<array{code: ?string, label: string, status: int, message: string, response: string, content_type: string}> */
    private function responsesForRoute(
        Route $route,
        string $controller,
        string $method,
        string $routeName,
        ?string $formRequestClass,
        array $pathParameters,
        array $inputParameters
    ): array {
        $successes = collect(self::SUCCESS_STATUSES[$routeName] ?? [200])
            ->map(fn (int $status): array => $this->successDocumentation($routeName, $status))
            ->all();

        return [
            ...$successes,
            ...$this->errorsForRoute(
                $route,
                $controller,
                $method,
                $routeName,
                $formRequestClass,
                $pathParameters,
                $inputParameters
            ),
        ];
    }

    /** @return array{code: ?string, label: string, status: int, message: string, response: string, content_type: string} */
    private function successDocumentation(string $routeName, int $status): array
    {
        $contentType = $routeName === 'api.v1.event-images.show'
            ? 'image/*'
            : 'application/json';
        $response = match (true) {
            $contentType !== 'application/json' => 'Binary image response.',
            $this->isPaginatedRouteName($routeName) => json_encode([
                'data' => [],
                'links' => (object) [],
                'meta' => (object) [],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            default => json_encode([
                'message' => 'Request completed successfully.',
                'data' => (object) [],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        };

        return [
            'code' => null,
            'label' => 'پاسخ موفق',
            'status' => $status,
            'message' => $contentType === 'application/json'
                ? 'نمونهٔ پاسخ موفق این عملیات.'
                : 'پاسخ فایل تصویر.',
            'response' => $response ?: '{}',
            'content_type' => $contentType,
        ];
    }

    private function isPaginatedRouteName(string $routeName): bool
    {
        return Str::endsWith($routeName, ['.index', '.mine']);
    }

    private function methodContainsAuthorization(
        string $controller,
        string $method,
        ?string $formRequestClass
    ): bool
    {
        $source = $this->methodSource($controller, $method);

        if (preg_match('/\$this->authorize\s*\(|Gate::(?:forUser\([^)]*\)->)?authorize\s*\(|->can\s*\(/', $source) === 1) {
            return true;
        }

        if ($formRequestClass === null) {
            return false;
        }

        return preg_match('/function\s+authorize\s*\([^)]*\)[^{]*\{[^}]*?(?:->can\s*\(|Gate::(?:forUser\([^)]*\)->)?authorize\s*\(|return\s+false)/s', $this->methodSource($formRequestClass, 'authorize')) === 1;
    }

    private function methodSource(string $class, string $method): string
    {
        try {
            $reflection = new ReflectionMethod($class, $method);
            $fileName = $reflection->getFileName();

            if ($fileName === false) {
                return '';
            }

            $lines = file($fileName);

            if ($lines === false) {
                return '';
            }

            return implode('', array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1
            ));
        } catch (Throwable) {
            return '';
        }
    }

    private function notFoundCodeForPathParameters(array $pathParameters, string $routeName): ?string
    {
        $names = collect($pathParameters)->pluck('name');

        if ($routeName === 'api.v1.organizer-requests.destroy') {
            return null;
        }

        if ($routeName === 'api.v1.events.favorite.destroy') {
            return 'NOT_FOUND';
        }

        if ($names->contains('event')) {
            return 'EVENT_NOT_FOUND';
        }

        if ($names->contains('eventImage')) {
            return 'EVENT_IMAGE_NOT_FOUND';
        }

        return 'NOT_FOUND';
    }

    /** @param list<array{name: string, type: string, required: string}> $inputParameters
     *  @return array{code: string, label: string, status: int, message: string, response: string, content_type: string}
     */
    private function errorDocumentation(
        ApiErrorCode $code,
        string $routeName,
        array $inputParameters
    ): array {
        $field = $this->errorField($code, $routeName);
        $details = [];

        if ($code === ApiErrorCode::VALIDATION_FAILED) {
            $field ??= $inputParameters[0]['name'] ?? 'field';
            $details = ['fields' => [$field => ['The submitted value is invalid.']]];
        } elseif ($field !== null) {
            $details = ['fields' => [$field => [$code->defaultMessage()]]];
        }

        if (
            $routeName === 'api.v1.bookings.cancel'
            && $code === ApiErrorCode::BOOKING_NOT_CANCELLABLE
        ) {
            $details = [
                'data' => [
                    'booking_number' => '01J00000000000000000000000',
                    'status' => 'expired',
                ],
            ];
        }

        $response = json_encode([
            'errors' => [[
                'code' => $code->value,
                'message' => $this->errorMessage($code, $routeName),
                'details' => (object) $details,
            ]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            'code' => $code->value,
            'label' => $code->value,
            'status' => $code->httpStatus(),
            'message' => $this->errorMessage($code, $routeName),
            'response' => $response ?: '{}',
            'content_type' => 'application/json',
        ];
    }

    private function errorMessage(ApiErrorCode $code, string $routeName): string
    {
        if ($code !== ApiErrorCode::FORBIDDEN) {
            return $code->defaultMessage();
        }

        return match ($routeName) {
            'api.v1.organizer-requests.show' => 'You do not have permission to access this organizer request.',
            'api.v1.organizer-requests.destroy' => 'You do not have permission to cancel this organizer request.',
            default => $code->defaultMessage(),
        };
    }

    private function errorField(ApiErrorCode $code, string $routeName): ?string
    {
        return match ([$code, $routeName]) {
            [ApiErrorCode::ACCOUNT_INACTIVE, 'api.v1.login'] => 'email',
            [ApiErrorCode::TICKET_TYPES_UNAVAILABLE, 'api.v1.events.bookings.store'] => 'items',
            [ApiErrorCode::TICKET_TYPES_UNAVAILABLE, 'api.v1.events.replace'],
            [ApiErrorCode::TICKET_TYPES_UNAVAILABLE, 'api.v1.events.update'] => 'ticket_types',
            [ApiErrorCode::TICKET_TYPES_UNAVAILABLE, 'api.v1.admin.event-submissions.approve'] => 'ticket_types',
            [ApiErrorCode::TICKET_CAPACITY_BELOW_RESERVED, 'api.v1.events.replace'],
            [ApiErrorCode::TICKET_CAPACITY_BELOW_RESERVED, 'api.v1.events.update'] => 'ticket_types',
            [ApiErrorCode::TICKET_CAPACITY_BELOW_RESERVED, 'api.v1.admin.event-submissions.approve'] => 'ticket_types',
            [ApiErrorCode::TICKET_CAPACITY_BELOW_RESERVED, 'api.v1.ticket-types.update'] => 'capacity',
            [ApiErrorCode::EVENT_SUBMISSION_NOT_ACTIONABLE, 'api.v1.admin.event-submissions.approve'],
            [ApiErrorCode::EVENT_SUBMISSION_NOT_ACTIONABLE, 'api.v1.admin.event-submissions.reject'] => 'submission',
            default => self::ERROR_FIELDS[$code->value] ?? null,
        };
    }

    /** @param list<array{name: string, type: string, required: string}> $bodyParameters */
    private function requestMediaType(array $bodyParameters): ?string
    {
        if ($bodyParameters === []) {
            return null;
        }

        return collect($bodyParameters)->contains(fn (array $parameter): bool => $parameter['type'] === 'file')
            ? 'multipart/form-data'
            : 'application/json';
    }
}
