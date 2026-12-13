<?php

namespace App\Support\Documentation;

use App\Support\Api\ApiErrorCode;

class ApiErrorCodeCatalog
{
    /**
     * @var array<string, array{title: string, codes: array<string, string>}>
     */
    private const GROUPS = [
        'general' => [
            'title' => 'خطاهای عمومی درخواست',
            'codes' => [
                'BAD_REQUEST' => 'ساختار یا پارامترهای درخواست معتبر نیست.',
                'VALIDATION_FAILED' => 'یک یا چند مقدار ارسالی اعتبارسنجی نشده است.',
                'UNAUTHENTICATED' => 'برای دسترسی به این بخش باید وارد حساب کاربری شوید.',
                'FORBIDDEN' => 'اجازهٔ انجام این عملیات را ندارید.',
                'NOT_FOUND' => 'منبع درخواستی پیدا نشد.',
                'EVENT_NOT_FOUND' => 'رویداد پیدا نشد.',
                'METHOD_NOT_ALLOWED' => 'این روش HTTP برای مسیر درخواستی پشتیبانی نمی‌شود.',
                'CONFLICT' => 'درخواست با وضعیت فعلی منبع در تضاد است.',
                'GONE' => 'منبع درخواستی دیگر در دسترس نیست.',
                'BUSINESS_RULE_VIOLATION' => 'این عملیات با قوانین فعلی سامانه قابل انجام نیست.',
                'TOO_MANY_REQUESTS' => 'تعداد درخواست‌ها بیش از حد مجاز است.',
                'INTERNAL_SERVER_ERROR' => 'خطای پیش‌بینی‌نشده‌ای در سرور رخ داده است.',
                'SERVICE_UNAVAILABLE' => 'سرویس موقتاً در دسترس نیست.',
            ],
        ],
        'account' => [
            'title' => 'حساب کاربری و تأیید اطلاعات تماس',
            'codes' => [
                'INVALID_CREDENTIALS' => 'ایمیل یا رمز عبور واردشده صحیح نیست.',
                'ACCOUNT_INACTIVE' => 'حساب کاربری فعال نیست.',
                'CURRENT_PASSWORD_INVALID' => 'رمز عبور فعلی صحیح نیست.',
                'PASSWORD_RESET_LINK_INVALID' => 'لینک بازنشانی رمز نامعتبر یا منقضی شده است.',
                'EMAIL_VERIFICATION_LINK_INVALID' => 'لینک تأیید ایمیل معتبر نیست.',
                'EMAIL_CHANGE_LINK_INVALID' => 'لینک تغییر ایمیل نامعتبر یا منقضی شده است.',
                'PHONE_VERIFICATION_CODE_INVALID' => 'کد تأیید نامعتبر، منقضی یا دارای سقف تلاش است.',
                'EMAIL_UNCHANGED' => 'ایمیل جدید باید با ایمیل فعلی متفاوت باشد.',
                'EMAIL_ALREADY_IN_USE' => 'این ایمیل قبلاً استفاده شده است.',
                'EMAIL_NO_LONGER_AVAILABLE' => 'این ایمیل دیگر قابل استفاده نیست.',
                'PHONE_REQUIRED' => 'برای درخواست تأیید، ابتدا شمارهٔ تلفن ثبت کنید.',
                'PHONE_ALREADY_VERIFIED' => 'این شمارهٔ تلفن قبلاً تأیید شده است.',
                'PHONE_NOT_VERIFIABLE' => 'امکان تأیید این شمارهٔ تلفن وجود ندارد.',
                'CONTACT_NOT_VERIFIED' => 'برای خرید بلیت، ایمیل یا شمارهٔ تلفن را تأیید کنید.',
            ],
        ],
        'events' => [
            'title' => 'رویدادها',
            'codes' => [
                'EVENT_NOT_BOOKABLE' => 'این رویداد برای رزرو در دسترس نیست.',
                'EVENT_NOT_EDITABLE' => 'رویداد با وضعیت فعلی قابل ویرایش نیست.',
                'EVENT_NOT_CANCELLABLE' => 'رویداد با وضعیت فعلی قابل لغو نیست.',
                'EVENT_ALREADY_HAS_PENDING_SUBMISSION' => 'این رویداد درخواست بررسیِ در انتظار دارد.',
                'PENDING_EVENT_SUBMISSION_NOT_FOUND' => 'برای این رویداد درخواست بررسیِ در انتظار پیدا نشد.',
                'EVENT_CATEGORY_INACTIVE' => 'دسته‌بندی انتخاب‌شدهٔ رویداد غیرفعال است.',
                'EVENT_SUBMISSION_NOT_ACTIONABLE' => 'این درخواست رویداد دیگر قابل بررسی نیست.',
                'EVENT_SELF_APPROVAL_FORBIDDEN' => 'نمی‌توانید درخواست رویداد خودتان را تأیید کنید.',
            ],
        ],
        'event-images' => [
            'title' => 'تصاویر و درخواست‌های رویداد',
            'codes' => [
                'EVENT_IMAGE_NOT_FOUND' => 'تصویر درخواستی رویداد پیدا نشد.',
                'EVENT_IMAGE_LIMIT_EXCEEDED' => 'محدودیت تعداد تصاویر رویداد پر شده است.',
                'EVENT_IMAGE_ORDER_INVALID' => 'ترتیب درخواستی تصاویر معتبر نیست.',
                'PENDING_SUBMISSION_MUST_BE_RESOLVED' => 'ابتدا باید درخواست بررسیِ در انتظار تعیین تکلیف شود.',
                'DUPLICATE_SUBMISSION_IMAGES' => 'یک تصویر را نمی‌توان بیش از یک بار در درخواست قرار داد.',
                'SUBMISSION_IMAGES_UNAVAILABLE' => 'یک یا چند تصویر ارسالی در دسترس نیستند.',
            ],
        ],
        'bookings' => [
            'title' => 'رزرو، پرداخت و صدور بلیت',
            'codes' => [
                'PENDING_BOOKING_EXISTS' => 'برای این رویداد از قبل یک رزروِ در انتظار دارید.',
                'TICKET_TYPES_UNAVAILABLE' => 'یک یا چند نوع بلیت برای این رویداد در دسترس نیست.',
                'TICKET_TYPE_NOT_ON_SALE' => 'فروش این نوع بلیت در حال حاضر فعال نیست.',
                'INSUFFICIENT_TICKET_INVENTORY' => 'تعداد بلیت موجود برای این درخواست کافی نیست.',
                'BOOKING_AMOUNT_LIMIT_EXCEEDED' => 'مبلغ کل رزرو از سقف قابل پشتیبانی بیشتر است.',
                'BOOKING_NOT_PAYABLE' => 'این رزرو دیگر قابل پرداخت نیست.',
                'BOOKING_NOT_CANCELLABLE' => 'رزرو با وضعیت فعلی قابل لغو نیست.',
                'PAYMENT_NOT_COMPLETABLE' => 'این پرداخت قابل تکمیل نیست.',
                'BOOKING_NOT_CONFIRMED' => 'صدور بلیت فقط برای رزرو تأییدشده امکان‌پذیر است.',
                'EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE' => 'برای رویداد ناموجود یا پایان‌یافته بلیت صادر نمی‌شود.',
            ],
        ],
        'ticket-types' => [
            'title' => 'نوع بلیت و دسته‌بندی',
            'codes' => [
                'TICKET_TYPE_CHANGES_NOT_ALLOWED' => 'نوع بلیت رویداد لغوشده یا تکمیل‌شده قابل تغییر نیست.',
                'TICKET_CAPACITY_BELOW_RESERVED' => 'ظرفیت نمی‌تواند از تعداد بلیت‌های رزروشده کمتر باشد.',
                'TICKET_TYPE_HAS_BOOKINGS' => 'نوع بلیتی که رزرو دارد قابل حذف نیست.',
                'CATEGORY_IN_USE' => 'دسته‌بندی دارای رویداد قابل حذف نیست.',
            ],
        ],
        'organizer-requests' => [
            'title' => 'درخواست‌های برگزارکنندگی',
            'codes' => [
                'ORGANIZER_REQUEST_ALREADY_PENDING' => 'از قبل یک درخواست برگزارکنندگیِ در انتظار دارید.',
                'ORGANIZER_REQUEST_NOT_CANCELLABLE' => 'این درخواست برگزارکنندگی قابل لغو نیست.',
                'ORGANIZER_REQUEST_ALREADY_REVIEWED' => 'این درخواست برگزارکنندگی قبلاً بررسی شده است.',
                'ORGANIZER_USER_NOT_ELIGIBLE' => 'این کاربر دیگر شرایط دسترسی برگزارکننده را ندارد.',
                'ORGANIZER_REQUEST_CUSTOMER_ONLY' => 'فقط مشتریان می‌توانند درخواست برگزارکنندگی ثبت کنند.',
                'ORGANIZER_PHONE_NOT_VERIFIED' => 'پیش از درخواست برگزارکنندگی، شمارهٔ تلفن را تأیید کنید.',
            ],
        ],
        'user-access' => [
            'title' => 'مدیریت دسترسی کاربران',
            'codes' => [
                'USER_ACCESS_CHANGE_NOT_ALLOWED' => 'اجازهٔ تغییر این حساب کاربری را ندارید.',
                'ADMIN_ACCOUNT_PROTECTED' => 'حساب ادمین یا مالک پلتفرم از مسیر مدیریت کاربران قابل تغییر نیست.',
                'PLATFORM_OWNER_REQUIRED' => 'فقط مالک پلتفرم می‌تواند دسترسی ادمین بدهد.',
                'ADMIN_MUST_REMAIN_ACTIVE' => 'حساب ادمین باید فعال باقی بماند.',
            ],
        ],
    ];

    /**
     * @return array<int, array{id: string, title: string, count: int, codes: array<int, array{code: string, status: int, meaning: string, message: string}>}>
     */
    public function groups(): array
    {
        return collect(self::GROUPS)
            ->map(function (array $group, string $id): array {
                $codes = collect($group['codes'])
                    ->map(function (string $meaning, string $code): array {
                        $errorCode = ApiErrorCode::from($code);

                        return [
                            'code' => $errorCode->value,
                            'status' => $errorCode->httpStatus(),
                            'meaning' => $meaning,
                            'message' => $errorCode->defaultMessage(),
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'id' => 'error-codes-'.$id,
                    'title' => $group['title'],
                    'count' => count($codes),
                    'codes' => $codes,
                ];
            })
            ->values()
            ->all();
    }
}
