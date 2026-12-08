# چک‌لیست تست روت‌های API

## Platform Owner و مدیریت دسترسی کاربران

- [x] `PATCH /api/v1/admin/users/{user}` — [UpdateAdminUserTest.php](Feature/Api/V1/AdminUser/UpdateAdminUserTest.php)
  - ادمین عادی نمی‌تواند نقش ادمین یا Platform Owner بدهد یا حساب‌های مدیریتی را تغییر دهد.
  - Platform Owner می‌تواند کاربر را ادمین کند و Platform Owner دیگری را مدیریت کند؛ تغییر حساب خودش ممنوع است.
  - تغییر نقش، ابطال توکن‌ها، ثبت تاریخچه و رد درخواست برگزارکنندگیِ ناسازگار بررسی می‌شوند.
- [x] دسترسی Platform Owner در Policyها — [تست‌های Policy](Feature/Policies)
  - Platform Owner در دسترسی‌های ادمین مجاز است؛ دسترسی‌های ویژه‌ی مشتری/برگزارکننده همچنان بر اساس نقش خودشان کنترل می‌شوند.
- [x] ایجاد حساب اولیه — [DatabaseSeederTest.php](Feature/Database/Seeders/DatabaseSeederTest.php)
  - Seeder حساب فعال Platform Owner را با اجرای تکراری فقط یک‌بار ایجاد می‌کند.

این فایل روت‌های API را بر اساس حوزه‌ی کاربرد مرتب می‌کند. موارد تیک‌خورده تست دارند و طبق گزارش اخیر، تست‌ها با موفقیت اجرا شده‌اند.

## فهرست

- [احراز هویت](#احراز-هویت)
- [درخواست برگزارکنندگی](#درخواست-برگزارکنندگی)
- [رویدادها](#رویدادها)
- [درخواست‌های بررسی رویداد](#درخواستهای-بررسی-رویداد)
- [دسته‌بندی‌ها](#دستهبندیها)
- [انواع بلیت](#انواع-بلیت)
- [علاقه‌مندی‌ها](#علاقهمندیها)
- [رزروها](#رزروها)
- [مدیریت کاربران](#مدیریت-کاربران)
- [تاریخچه‌ی دسترسی کاربران](#تاریخچهی-دسترسی-کاربران)
- [کارهای زمان‌بندی‌شده و تست‌های اجزا](#کارهای-زمانبندیشده-و-تستهای-اجزا)

## احراز هویت

- [x] `POST /api/v1/register` — [RegisterTest.php](Feature/Api/V1/Auth/RegisterTest.php)
  - ثبت‌نام، نقش و وضعیت اولیه، هش رمز و ساخت توکن
  - اعتبارسنجی نام، ایمیل، رمز عبور و تأیید رمز
  - ایمیل تکراری و اطمینان از نساختن کاربر یا توکن برای ورودی نامعتبر

- [x] `POST /api/v1/login` — [LoginTest.php](Feature/Api/V1/Auth/LoginTest.php)
  - ورود موفق و استفاده از توکن دریافتی
  - ورودی غایب یا نامعتبر، ایمیل ناشناخته، رمز اشتباه و حساب تعلیق‌شده

- [x] `GET /api/v1/me` — [MeTest.php](Feature/Api/V1/Auth/MeTest.php)
  - توکن نامعتبر، باطل‌شده یا منقضی‌شده و درخواست بدون توکن
  - اطلاعات متناسب با نقش و مخفی‌ماندن فیلدهای حساس
  - جلوگیری از دسترسی حساب تعلیق‌شده و باطل‌کردن توکن‌های آن

- [x] `POST /api/v1/logout` — [LogoutTest.php](Feature/Api/V1/Auth/LogoutTest.php)
  - نیاز به توکن معتبر و باطل‌شدن توکن جاری
  - باقی‌ماندن توکن‌های دیگر همان کاربر

- [x] روت‌های عمومی با توکن حساب تعلیق‌شده — [SuspendedTokenPublicRoutesTest.php](Feature/Api/V1/Auth/SuspendedTokenPublicRoutesTest.php)
  - رد توکن حساب تعلیق‌شده و حفظ رفتار درخواست مهمان و توکن فعال

## درخواست برگزارکنندگی

شناسه‌ی عمومی درخواست در URL از نوع ULID است.

- [x] `POST /api/v1/organizer-requests` — [StoreOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/StoreOrganizerRequestTest.php)
  - دسترسی مشتری و منع مهمان، برگزارکننده و ادمین
  - اعتبارسنجی پیام، جلوگیری از درخواست تکراری در انتظار و ارسال دوباره پس از رد یا لغو

- [x] `GET /api/v1/organizer-requests` — [IndexOrganizerRequestsTest.php](Feature/Api/V1/OrganizerRequest/IndexOrganizerRequestsTest.php)
  - فهرست شخصی مشتری و برگزارکننده و فهرست کامل ادمین
  - اولویت درخواست‌های در انتظار، صفحه‌بندی و اطلاعات مالک و بازبین

- [x] `GET /api/v1/organizer-requests/{organizerRequest}` — [ShowOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/ShowOrganizerRequestTest.php)
  - مشاهده‌ی درخواست خود و دسترسی ادمین به درخواست دیگران
  - منع دسترسی به درخواست دیگران و پاسخ یکسان درخواست ناموجود و غیرمجاز برای غیرادمین

- [x] `PATCH /api/v1/organizer-requests/{organizerRequest}/approve` — [ApproveOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/ApproveOrganizerRequestTest.php)
  - فقط ادمین و فقط درخواست در انتظار؛ ثبت بازبین و زمان بررسی
  - ارتقای نقش صاحب درخواست و جلوگیری از بررسی دوباره یا تغییر حساب غیرمجاز

- [x] `PATCH /api/v1/organizer-requests/{organizerRequest}/reject` — [RejectOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/RejectOrganizerRequestTest.php)
  - مجوز ادمین، اعتبارسنجی دلیل رد و پیام منع دسترسی
  - ثبت بازبین و دلیل رد و ثابت‌ماندن نقش صاحب درخواست

- [x] `DELETE /api/v1/organizer-requests/{organizerRequest}` — [CancelOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/CancelOrganizerRequestTest.php)
  - لغو درخواست در انتظار توسط صاحب آن؛ رکورد حذف نمی‌شود
  - منع لغو درخواست نهایی، متعلق به دیگری یا ناموجود

## رویدادها

پارامتر `{event}` با `slug` شناسایی می‌شود.

- [x] `GET /api/v1/events` — [IndexEventsTest.php](Feature/Api/V1/Event/IndexEventsTest.php)
  - دسترسی عمومی؛ نمایش رویداد منتشرشده با نوع بلیت فعال، فیلترها و صفحه‌بندی

- [x] `GET /api/v1/events/{event}` — [ShowEventTest.php](Feature/Api/V1/Event/ShowEventTest.php)
  - نمایش عمومی رویداد منتشرشده و دسترسی مالک و ادمین به رویداد غیرعمومی
  - پنهان‌بودن رویداد غیرقابل‌دسترسی با `404` و نمایش انواع بلیت متناسب با مجوز

- [x] `POST /api/v1/events` — [StoreEventTest.php](Feature/Api/V1/Event/StoreEventTest.php)
  - ساخت مستقیم رویداد توسط ادمین و ثبت درخواست بررسی توسط برگزارکننده
  - مجوزها و اعتبارسنجی دسته‌بندی، زمان‌ها و انواع بلیت

- [x] `PUT /api/v1/events/{event}` — [ReplaceEventTest.php](Feature/Api/V1/Event/ReplaceEventTest.php)
  - جایگزینی رویداد و انواع بلیت توسط ادمین؛ ارسال تغییرات مالک برای بررسی
  - اعتبارسنجی مالکیت نوع بلیت و ظرفیت رزروشده

- [x] `PATCH /api/v1/events/{event}` — [UpdateEventTest.php](Feature/Api/V1/Event/UpdateEventTest.php)
  - ویرایش مستقیم ادمین و ثبت یا به‌روزرسانی درخواست برگزارکننده‌ی مالک
  - جلوگیری از ویرایش رویداد لغوشده یا تکمیل‌شده

- [x] `DELETE /api/v1/events/{event}` — [DeleteEventTest.php](Feature/Api/V1/Event/DeleteEventTest.php)
  - لغو وضعیت رویداد به‌جای حذف رکورد
  - لغو درخواست‌های بررسی و رزروهای در انتظار، آزادشدن ظرفیت و جلوگیری از لغو پس از شروع یا پس از تکمیل

- [x] `GET /api/v1/my-events` — [MyEventsTest.php](Feature/Api/V1/Event/MyEventsTest.php)
  - فهرست رویدادهای خود برگزارکننده یا ادمین، فیلتر وضعیت و مجوز نقش‌ها

- [x] `GET /api/v1/admin/events` — [AdminIndexEventsTest.php](Feature/Api/V1/Event/AdminIndexEventsTest.php)
  - دسترسی ادمین، فیلتر و صفحه‌بندی وضعیت‌های رویداد
  - نمایش اطلاعات جاری رویداد و snapshot درخواست بررسیِ در انتظار

## درخواست‌های بررسی رویداد

شناسه‌ی عمومی درخواست در URL از نوع ULID است.

- [x] `GET /api/v1/my-event-submissions` — [MyEventSubmissionsTest.php](Feature/Api/V1/EventSubmission/MyEventSubmissionsTest.php)
  - فهرست شخصی، وضعیت‌ها، زمان لغو، اطلاعات بازبین و صفحه‌بندی

- [x] `GET /api/v1/admin/event-submissions` — [AdminIndexEventSubmissionsTest.php](Feature/Api/V1/EventSubmission/AdminIndexEventSubmissionsTest.php)
  - فقط ادمین؛ فیلتر وضعیت و نوع، جست‌وجو در شناسه و اطلاعات رویداد و ارسال‌کننده
  - اولویت درخواست‌های در انتظار و صفحه‌بندی

- [x] `GET /api/v1/event-submissions/{eventSubmission}` — [ShowEventSubmissionTest.php](Feature/Api/V1/EventSubmission/ShowEventSubmissionTest.php)
  - ادمین همه‌ی درخواست‌ها و کاربر فقط درخواست خودش را می‌بیند
  - درخواست غیرخودی و ناموجود برای غیرادمین هر دو `404` می‌دهند

- [x] `PATCH /api/v1/admin/event-submissions/{eventSubmission}/approve` — [ApproveEventSubmissionTest.php](Feature/Api/V1/EventSubmission/ApproveEventSubmissionTest.php)
  - اعمال snapshot ساخت یا ویرایش و ثبت بازبین و زمان بررسی
  - جلوگیری از تأیید درخواست خود ادمین، تأیید پس از `start_at`، تأیید دوباره و کاهش ظرفیت از مقدار رزروشده

- [x] `PATCH /api/v1/admin/event-submissions/{eventSubmission}/reject` — [RejectEventSubmissionTest.php](Feature/Api/V1/EventSubmission/RejectEventSubmissionTest.php)
  - مجوز ادمین، اعتبارسنجی دلیل رد و ثبت بازبین
  - رد درخواست ساخت یا ویرایش، جلوگیری از رد دوباره و رد درخواست لغوشده

## دسته‌بندی‌ها

پارامتر `{category}` با `slug` شناسایی می‌شود.

- [x] `GET /api/v1/categories` — [IndexCategoriesTest.php](Feature/Api/V1/Category/IndexCategoriesTest.php)
  - دسترسی عمومی، نمایش دسته‌بندی فعال، فیلتر و صفحه‌بندی

- [x] `GET /api/v1/categories/{category}` — [ShowCategoryTest.php](Feature/Api/V1/Category/ShowCategoryTest.php)
  - نمایش دسته‌بندی فعال برای همه و غیرفعال فقط برای ادمین؛ مورد ناموجود `404`

- [x] `POST /api/v1/categories` — [StoreCategoryTest.php](Feature/Api/V1/Category/StoreCategoryTest.php)
  - فقط ادمین؛ اعتبارسنجی فیلدها، یکتایی و تولید slug

- [x] `PATCH /api/v1/categories/{category}` — [UpdateCategoryTest.php](Feature/Api/V1/Category/UpdateCategoryTest.php)
  - فقط ادمین؛ ویرایش جزئی، یکتایی و اعتبارسنجی ورودی
  - جلوگیری از غیرفعال‌کردن دسته‌بندی دارای رویداد برای `false`، `0` و `"0"`

- [x] `DELETE /api/v1/categories/{category}` — [DeleteCategoryTest.php](Feature/Api/V1/Category/DeleteCategoryTest.php)
  - حذف دسته‌بندی بدون رویداد و جلوگیری از حذف دسته‌بندی مرتبط با رویداد

## انواع بلیت

`{event}` با `slug` و `{ticketType}` با ULID شناسایی می‌شوند.

- [x] `GET /api/v1/events/{event}/ticket-types` — [IndexTicketTypesTest.php](Feature/Api/V1/TicketType/IndexTicketTypesTest.php)
  - دسترسی عمومی و نقش مالک یا ادمین؛ پنهان‌بودن رویداد منتشرنشده و بلیت غیرفعال
  - صفحه‌بندی

- [x] `GET /api/v1/ticket-types/{ticketType}` — [ShowTicketTypeTest.php](Feature/Api/V1/TicketType/ShowTicketTypeTest.php)
  - مجوز نقش‌ها، پنهان‌بودن رویداد غیرعمومی و بلیت غیرفعال
  - ظرفیت قابل‌فروش، وضعیت تکمیل و پاسخ ریسورس

- [x] `POST /api/v1/events/{event}/ticket-types` — [StoreTicketTypeTest.php](Feature/Api/V1/TicketType/StoreTicketTypeTest.php)
  - فقط ادمین؛ اعتبارسنجی فیلدها، بازه‌ی فروش و یکتایی نام در رویداد
  - جلوگیری از تغییر رویداد از ورودی و رسیدگی به رویداد ناموجود

- [x] `PATCH /api/v1/ticket-types/{ticketType}` — [UpdateTicketTypeTest.php](Feature/Api/V1/TicketType/UpdateTicketTypeTest.php)
  - فقط ادمین؛ اعتبارسنجی تاریخ، بازه‌ی فروش، یکتایی نام و ظرفیت رزروشده
  - جلوگیری از تغییر رویداد از ورودی

- [x] `DELETE /api/v1/ticket-types/{ticketType}` — [DeleteTicketTypeTest.php](Feature/Api/V1/TicketType/DeleteTicketTypeTest.php)
  - فقط ادمین؛ جلوگیری از حذف نوع بلیت رزروشده و حذف موفق نوع بدون رزرو

## علاقه‌مندی‌ها

- [x] `GET /api/v1/my-favorites` — [ManageEventFavoritesTest.php](Feature/Api/V1/Favorite/ManageEventFavoritesTest.php)
  - نمایش علاقه‌مندی‌های همان کاربر، صفحه‌بندی و پنهان‌ماندن رویدادهای غیرعمومی

- [x] `POST /api/v1/events/{event}/favorite` — [ManageEventFavoritesTest.php](Feature/Api/V1/Favorite/ManageEventFavoritesTest.php)
  - نیاز به ورود، نقش‌های مجاز، رویداد عمومی با نوع بلیت فعال و افزودن تکراری به‌شکل idempotent

- [x] `DELETE /api/v1/events/{event}/favorite` — [ManageEventFavoritesTest.php](Feature/Api/V1/Favorite/ManageEventFavoritesTest.php)
  - حذف علاقه‌مندی خود کاربر، منع حذف علاقه‌مندی دیگران و امکان حذف پس از لغو رویداد

## رزروها

شناسه‌ی عمومی رزرو `booking_number` است؛ پاسخ روت رزرو شناسه‌ی عددی اصلی رزرو را برنمی‌گرداند.

- [x] `POST /api/v1/events/{event}/bookings` — [StoreBookingTest.php](Feature/Api/V1/Booking/StoreBookingTest.php)
  - فقط مشتری؛ بازه‌ی فروش، وضعیت رویداد، ظرفیت، نوع بلیت و ورودی نامعتبر
  - حداکثر یک رزرو `pending` برای هر مشتری در هر رویداد؛ رزرو در رویدادهای دیگر و چند رزرو `confirmed` مجازند
  - رزرو لغوشده یا منقضی‌شده مانع رزرو تازه نیست؛ انقضای رسیده پیش از رزرو جدید اعمال می‌شود
  - ریت‌لیمیت ۱۰ درخواست در دقیقه برای هر مشتری و جلوگیری از ثبت رزرو تکراری یا oversell

- [x] `GET /api/v1/events/{event}/bookings` — [EventBookingsTest.php](Feature/Api/V1/Booking/EventBookingsTest.php)
  - دسترسی مالک رویداد و ادمین؛ اطلاعات مشتری، منع مشتری و برگزارکننده‌ی نامرتبط، مهمان `401`

- [x] `GET /api/v1/my-bookings` — [MyBookingsTest.php](Feature/Api/V1/Booking/MyBookingsTest.php)
  - فهرست صفحه‌بندی‌شده‌ی رزروهای خود مشتری، فهرست خالی و انقضای رزروهای گذشته

- [x] `GET /api/v1/bookings/{booking}` — [ShowBookingTest.php](Feature/Api/V1/Booking/ShowBookingTest.php)
  - دسترسی مشتریِ مالک، برگزارکننده‌ی مالک رویداد و ادمین
  - منع مشتری یا برگزارکننده‌ی دیگر، پاسخ `404` برای شماره‌ی ناموجود و اعمال انقضا

- [x] `PATCH /api/v1/bookings/{booking}/cancel` — [CancelBookingTest.php](Feature/Api/V1/Booking/CancelBookingTest.php)
  - لغو توسط مشتریِ مالک یا ادمین؛ آزادشدن ظرفیت
  - خطای `409` برای رزرو منقضی، لغوشده یا غیرقابل‌لغو؛ منع نقش‌های دیگر و مهمان

- [x] لغو رویداد و رزروهای در انتظار — [CancelEventWithBookingsTest.php](Feature/Api/V1/Booking/CancelEventWithBookingsTest.php)
  - لغو رویداد پیش از شروع، آزادشدن ظرفیت و منع لغو در زمان شروع یا پس از آن

- [x] انقضای رزرو — [ExpirePendingBookingsTest.php](Feature/Api/V1/Booking/ExpirePendingBookingsTest.php)
  - انقضای رزرو در پایان مهلت و لغو رزروهای در انتظار رویداد پایان‌یافته
  - آزادشدن ظرفیت، دست‌نخوردن رزرو تأییدشده و عدم لغو صرفاً به‌دلیل پایان فروش نوع بلیت

## مدیریت کاربران

- [x] `GET /api/v1/admin/users` — [IndexAdminUsersTest.php](Feature/Api/V1/AdminUser/IndexAdminUsersTest.php)
  - فقط ادمین فعال؛ جست‌وجو، فیلتر نقش و وضعیت، صفحه‌بندی و عدم نمایش soft-deleted

- [x] `GET /api/v1/admin/users/{user}` — [ShowAdminUserTest.php](Feature/Api/V1/AdminUser/ShowAdminUserTest.php)
  - فقط ادمین فعال؛ نمایش حساب فعال یا تعلیق‌شده بدون داده‌ی حساس
  - پاسخ `404` برای کاربر ناموجود یا soft-deleted

- [x] `PATCH /api/v1/admin/users/{user}` — [UpdateAdminUserTest.php](Feature/Api/V1/AdminUser/UpdateAdminUserTest.php)
  - تغییر نقش و وضعیت، باطل‌کردن توکن‌ها و ثبت اثر روی درخواست برگزارکنندگی
  - جلوگیری از تغییر حساب ادمین، تغییر حساب خود ادمین و ارتقای حساب تعلیق‌شده بدون فعال‌سازی
  - اعتبارسنجی ورودی و نبود روت حذف کاربر

## تاریخچه‌ی دسترسی کاربران

- [x] `GET /api/v1/admin/user-access-audits` — [IndexUserAccessAuditsTest.php](Feature/Api/V1/UserAccessAudit/IndexUserAccessAuditsTest.php)
  - فقط ادمین فعال؛ ترتیب زمانی، فیلترهای actor و subject و بازه‌ی تاریخ
  - صفحه‌بندی، عدم افشای فیلدهای حساس و ماندگاری تاریخچه پس از soft-delete

- [x] `GET /api/v1/admin/user-access-audits/{userAccessAudit}` — [ShowUserAccessAuditTest.php](Feature/Api/V1/UserAccessAudit/ShowUserAccessAuditTest.php)
  - فقط ادمین فعال؛ نمایش جزئیات، مورد ناموجود و نبود روت نوشتن یا تغییر تاریخچه

## کارهای زمان‌بندی‌شده و تست‌های اجزا

این موارد روت HTTP نیستند؛ برای ثبت پوشش منطق زمان‌بندی‌شده و اجزای استخراج‌شده اینجا آمده‌اند.

- [x] تکمیل یا لغو خودکار رویدادهای پایان‌یافته — [FinalizeEndedEventsTest.php](Feature/Actions/V1/Event/FinalizeEndedEventsTest.php)
  - لغو رویداد منتشرنشده و درخواست‌های در انتظار در `end_at`
  - تکمیل رویداد منتشرشده، لغو درخواست ویرایش معلق و رزروهای `pending`
  - آزادشدن ظرفیت، حفظ رزروهای `confirmed`، عدم تغییر رویداد آینده و اجرای idempotent

- [x] تولید slug یکتا برای دسته‌بندی و رویداد

  [تست دسته‌بندی](Feature/Actions/V1/Category/GenerateUniqueCategorySlugTest.php) · [تست رویداد](Feature/Actions/V1/Event/GenerateUniqueEventSlugTest.php)

- [x] ساخت و به‌روزرسانی درخواست بررسی رویداد

  [تست ساخت](Feature/Actions/V1/Event/CreateEventSubmissionTest.php) · [تست به‌روزرسانی](Feature/Actions/V1/Event/UpdateEventSubmissionTest.php)

- [x] همگام‌سازی انواع بلیت هنگام تغییر یا تأیید رویداد

  [SyncEventTicketTypesTest.php](Feature/Actions/V1/Event/SyncEventTicketTypesTest.php)

- [x] تست‌های پالیسی دسته‌بندی، رویداد، درخواست رویداد، درخواست برگزارکنندگی، نوع بلیت، رزرو و کاربر

  [فایل تست‌های پالیسی](Feature/Policies)

- [x] کوئری جزئیات رویداد و نمایش انواع بلیت

  [GetEventDetailsTest.php](Feature/Queries/Api/V1/Event/GetEventDetailsTest.php)

- [x] جریان‌های یکپارچه‌ی اصلی پروژه

  [CoreFlowsTest.php](Feature/Api/V1/CoreFlowsTest.php)
