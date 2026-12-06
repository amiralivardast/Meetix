# چک‌لیست تست روت‌های API

روت‌ها بر اساس بخش‌های پروژه گروه‌بندی شده‌اند. روت‌های تیک‌خورده تست فیچر مستقل دارند و در اجرای تست‌ها بررسی شده‌اند.

## احراز هویت

- [x] `POST /api/v1/register` — [RegisterTest.php](Feature/Api/V1/Auth/RegisterTest.php)
  - ثبت‌نام موفق، نقش و وضعیت اولیه، هش رمز و ساخت توکن
  - نام، ایمیل و رمز عبور: ورودی غایب یا نامعتبر، محدودیت طول و تأیید رمز
  - ایمیل تکراری و اطمینان از نساختن کاربر یا توکن برای ورودی نامعتبر
- [x] `POST /api/v1/login` — [LoginTest.php](Feature/Api/V1/Auth/LoginTest.php)
  - ورود موفق و استفاده از توکن دریافتی
  - ایمیل یا رمز غایب و ایمیل نامعتبر
  - ایمیل ناشناخته، رمز اشتباه و حساب تعلیق‌شده
- [x] `GET /api/v1/me` — [MeTest.php](Feature/Api/V1/Auth/MeTest.php)
  - نبودن، نامعتبر بودن، باطل‌شدن و منقضی‌شدن توکن
  - پروفایل متناظر با توکن برای نقش‌های مختلف و مخفی‌ماندن فیلدهای حساس
  - منع دسترسی حساب تعلیق‌شده
- [x] `POST /api/v1/logout` — [LogoutTest.php](Feature/Api/V1/Auth/LogoutTest.php)
  - نیاز به توکن معتبر و باطل‌شدن توکن جاری
  - باقی‌ماندن توکن‌های دیگر همان کاربر

## درخواست برگزارکنندگی

- [x] `POST /api/v1/organizer-requests` — [StoreOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/StoreOrganizerRequestTest.php)
  - دسترسی مشتری و منع مهمان، برگزارکننده و ادمین
  - اعتبارسنجی پیام، جلوگیری از درخواست تکراری در انتظار و امکان ارسال دوباره پس از رد یا لغو
  - ثبت وضعیت اولیه و بازگرداندن اطلاعات مالک
- [x] `GET /api/v1/organizer-requests` — [IndexOrganizerRequestsTest.php](Feature/Api/V1/OrganizerRequest/IndexOrganizerRequestsTest.php)
  - مشاهده‌ی درخواست‌های خود توسط مشتری و برگزارکننده، و مشاهده‌ی همه‌ی درخواست‌ها توسط ادمین
  - اولویت وضعیت در انتظار، قراردادن لغوشده‌ها در انتها و صفحه‌بندی
  - بازگرداندن اطلاعات مالک و بازبین
- [x] `GET /api/v1/organizer-requests/{organizerRequest}` — [ShowOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/ShowOrganizerRequestTest.php)
  - مشاهده‌ی درخواست خود و دسترسی ادمین به درخواست دیگران
  - منع مشاهده‌ی درخواست دیگران و یکسان‌بودن پاسخ درخواست غیرمجاز و ناموجود برای غیرادمین
  - نمایش اطلاعات مالک و بازبین
- [x] `PATCH /api/v1/organizer-requests/{organizerRequest}/approve` — [ApproveOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/ApproveOrganizerRequestTest.php)
  - فقط ادمین و فقط درخواست در انتظار
  - ثبت بازبین و زمان بررسی، ارتقای نقش صاحب درخواست و منع بررسی دوباره
- [x] `PATCH /api/v1/organizer-requests/{organizerRequest}/reject` — [RejectOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/RejectOrganizerRequestTest.php)
  - فقط ادمین و فقط درخواست در انتظار
  - بررسی متن خطای اختصاصی برای غیرادمین، حتی هنگام ورودی نامعتبر
  - اعتبارسنجی دلیل رد، ثبت بازبین و دلیل، و ثابت‌ماندن نقش صاحب درخواست
- [x] `DELETE /api/v1/organizer-requests/{organizerRequest}` — [CancelOrganizerRequestTest.php](Feature/Api/V1/OrganizerRequest/CancelOrganizerRequestTest.php)
  - مشتری فقط درخواست در انتظار خودش را لغو می‌کند؛ رکورد حذف نمی‌شود
  - درخواست غیرمنتظر با خطای `422` و پیام مشخص رد می‌شود
  - نقش‌های دیگر و درخواست‌های متعلق به دیگران یا ناموجود دسترسی ندارند

## رویدادها

- [ ] `GET /api/v1/events`
- [ ] `GET /api/v1/events/{event}`
- [ ] `POST /api/v1/events`
- [ ] `PUT /api/v1/events/{event}`
- [ ] `PATCH /api/v1/events/{event}`
- [ ] `DELETE /api/v1/events/{event}`
- [ ] `GET /api/v1/my-events`
- [ ] `GET /api/v1/admin/events`

## درخواست‌های رویداد

- [ ] `GET /api/v1/my-event-submissions`
- [ ] `GET /api/v1/admin/event-submissions`
- [ ] `GET /api/v1/event-submissions/{eventSubmission}`
- [ ] `PATCH /api/v1/admin/event-submissions/{eventSubmission}/approve`
- [ ] `PATCH /api/v1/admin/event-submissions/{eventSubmission}/reject`

## دسته‌بندی‌ها

- [x] `GET /api/v1/categories` — [IndexCategoriesTest.php](Feature/Api/V1/Category/IndexCategoriesTest.php)
  - دسترسی مهمان و نقش‌ها، نمایش دسته‌بندی فعال، فیلتر و صفحه‌بندی
- [x] `GET /api/v1/categories/{category}` — [ShowCategoryTest.php](Feature/Api/V1/Category/ShowCategoryTest.php)
  - نمایش دسته‌بندی فعال برای همه و دسته‌بندی غیرفعال فقط برای ادمین؛ شناسه‌ی ناموجود پاسخ `404` می‌دهد
- [x] `POST /api/v1/categories` — [StoreCategoryTest.php](Feature/Api/V1/Category/StoreCategoryTest.php)
  - فقط ادمین با پیام اختصاصی منع دسترسی، اعتبارسنجی نام و فیلدهای اختیاری، یکتایی و تولید شناسه‌ی متنی امن
- [x] `PATCH /api/v1/categories/{category}` — [UpdateCategoryTest.php](Feature/Api/V1/Category/UpdateCategoryTest.php)
  - فقط ادمین با پیام اختصاصی منع دسترسی، ویرایش جزئی، یکتایی و اعتبارسنجی پیام‌ها
  - جلوگیری از غیرفعال‌کردن دسته‌بندی دارای رویداد برای مقدارهای `false`، `0` و `"0"`
- [x] `DELETE /api/v1/categories/{category}` — [DeleteCategoryTest.php](Feature/Api/V1/Category/DeleteCategoryTest.php)
  - فقط ادمین؛ حذف موفق برای دسته‌بندی بدون رویداد و جلوگیری از حذف دسته‌بندی مرتبط با رویداد

## انواع بلیت

- [x] `GET /api/v1/events/{event}/ticket-types` — [IndexTicketTypesTest.php](Feature/Api/V1/TicketType/IndexTicketTypesTest.php)
  - دسترسی عمومی به رویداد منتشرشده، پنهان‌بودن رویداد منتشرنشده با `404` و پیام یکسان با رویداد ناموجود، پنهان‌بودن بلیت غیرفعال از کاربران عادی، دسترسی مالک و ادمین و صفحه‌بندی
- [x] `GET /api/v1/ticket-types/{ticketType}` — [ShowTicketTypeTest.php](Feature/Api/V1/TicketType/ShowTicketTypeTest.php)
  - دسترسی نقش‌ها، پنهان‌بودن بلیت رویداد منتشرنشده با `404` و پیام یکسان با بلیت ناموجود، بلیت غیرفعال، پاسخ منابع و محاسبه‌ی ظرفیت قابل فروش و وضعیت تکمیل
- [x] `POST /api/v1/events/{event}/ticket-types` — [StoreTicketTypeTest.php](Feature/Api/V1/TicketType/StoreTicketTypeTest.php)
  - فقط ادمین با پیام اختصاصی منع دسترسی، اعتبارسنجی فیلدهای ضروری و اختیاری، تاریخ فروش، یکتایی نام در محدوده‌ی رویداد، جلوگیری از تغییر رویداد از ورودی و رویداد ناموجود
- [x] `PATCH /api/v1/ticket-types/{ticketType}` — [UpdateTicketTypeTest.php](Feature/Api/V1/TicketType/UpdateTicketTypeTest.php)
  - فقط ادمین با پیام اختصاصی منع دسترسی، ویرایش جزئی، اعتبارسنجی تاریخ‌های نامعتبر و مقایسه‌ی بازه‌ی فروش، یکتایی نام، ظرفیت رزروشده و جلوگیری از تغییر رویداد از ورودی
- [x] `DELETE /api/v1/ticket-types/{ticketType}` — [DeleteTicketTypeTest.php](Feature/Api/V1/TicketType/DeleteTicketTypeTest.php)
  - فقط ادمین، جلوگیری از حذف بلیت دارای رزرو و پاسخ حذف موفق
