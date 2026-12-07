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

شناسه‌ی مسیر هر درخواست ULID است؛ `id` عددی در پاسخ حفظ شده و `ulid` هم برای ساخت URL برگردانده می‌شود.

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

پارامتر `{event}` در روت‌های دارای رویداد با `slug` شناسایی می‌شود؛ `id` همچنان در روابط داخلی و پاسخ‌ها استفاده می‌شود.

- [x] `GET /api/v1/events` — [IndexEventsTest.php](Feature/Api/V1/Event/IndexEventsTest.php)
  - عمومی برای مهمان و همه‌ی نقش‌ها؛ فقط رویداد منتشرشده با حداقل یک نوع بلیت فعال، فیلترها و صفحه‌بندی

- [x] `GET /api/v1/events/{event}` — [ShowEventTest.php](Feature/Api/V1/Event/ShowEventTest.php)
  - مشاهده‌ی عمومی رویداد منتشرشده و بلیت‌های فعال؛ مالک و ادمین رویدادهای غیرعمومی و بلیت‌های غیرفعال را می‌بینند؛ رویداد غیرقابل‌دسترسی و ناموجود هر دو `404`

- [x] `POST /api/v1/events` — [StoreEventTest.php](Feature/Api/V1/Event/StoreEventTest.php)
  - برگزارکننده رویداد و snapshot درخواست بررسی در وضعیت انتظار می‌سازد؛ ادمین رویداد را مستقیم منتشر و انواع بلیت را ذخیره می‌کند؛ مشتری و مهمان منع می‌شوند؛ اعتبارسنجی دسته‌بندی، زمان‌ها و انواع بلیت

- [x] `PUT /api/v1/events/{event}` — [ReplaceEventTest.php](Feature/Api/V1/Event/ReplaceEventTest.php)
  - ادمین رویداد و فهرست انواع بلیت را جایگزین می‌کند؛ برگزارکننده‌ی مالک تغییر را برای بررسی می‌فرستد؛ مالکیت نوع بلیت و ظرفیت رزروشده بررسی می‌شوند

- [x] `PATCH /api/v1/events/{event}` — [UpdateEventTest.php](Feature/Api/V1/Event/UpdateEventTest.php)
  - ادمین مستقیم ویرایش می‌کند؛ برگزارکننده‌ی مالک برای رویداد منتشرشده درخواست بررسی ثبت می‌کند و پیش‌نویس در انتظار را به‌روزرسانی می‌کند؛ هیچ نقشی رویداد لغوشده یا تکمیل‌شده را ویرایش نمی‌کند

- [x] `DELETE /api/v1/events/{event}` — [DeleteEventTest.php](Feature/Api/V1/Event/DeleteEventTest.php)
  - این روت رویداد را حذف نمی‌کند و فقط وضعیتش را `cancelled` می‌کند؛ درخواست‌های بررسیِ در انتظار نیز `cancelled` می‌شوند؛ رزروها، سابقه‌ی بررسی و انواع بلیت باقی می‌مانند؛ رویداد تکمیل‌شده لغو نمی‌شود

- [x] `GET /api/v1/my-events` — [MyEventsTest.php](Feature/Api/V1/Event/MyEventsTest.php)
  - برگزارکننده و ادمین فقط رویدادهای متعلق به خودشان را می‌بینند؛ فیلتر وضعیت؛ مشتری `403` و مهمان `401`

- [x] `GET /api/v1/admin/events` — [AdminIndexEventsTest.php](Feature/Api/V1/Event/AdminIndexEventsTest.php)
  - فقط ادمین؛ فهرست همه‌ی وضعیت‌ها، فیلتر و صفحه‌بندی؛ نمایش اطلاعات فعلی رویداد و snapshot درخواستِ در انتظار در بخش جداگانه، بدون واردکردن درخواست‌های لغوشده به‌عنوان درخواست باز

## درخواست‌های رویداد

شناسه‌ی مسیر هر درخواست بررسی ULID است؛ `id` عددی در پاسخ حفظ شده و `ulid` هم برای ساخت URL برگردانده می‌شود.

- [x] `GET /api/v1/my-event-submissions` — [MyEventSubmissionsTest.php](Feature/Api/V1/EventSubmission/MyEventSubmissionsTest.php)
  - برای همه‌ی نقش‌های واردشده فقط درخواست‌های خودشان؛ اطلاعات بازبین، وضعیت‌های نهایی، زمان لغو و صفحه‌بندی؛ مشتری در جریان عادی پروژه درخواستی ندارد و فهرستش خالی است

- [x] `GET /api/v1/admin/event-submissions` — [AdminIndexEventSubmissionsTest.php](Feature/Api/V1/EventSubmission/AdminIndexEventSubmissionsTest.php)
  - فقط ادمین؛ فیلتر وضعیت و نوع، جست‌وجو در شناسه، عنوان جاری یا پیشنهادی، مکان، نام و ایمیل ارسال‌کننده؛ همه‌ی وضعیت‌ها با درخواست‌های در انتظار در اولویت و صفحه‌بندی

- [x] `GET /api/v1/event-submissions/{eventSubmission}` — [ShowEventSubmissionTest.php](Feature/Api/V1/EventSubmission/ShowEventSubmissionTest.php)
  - ادمین همه‌ی درخواست‌ها را می‌بیند؛ کاربر عادی فقط درخواست خودش را؛ درخواست ناموجود و متعلق به دیگری برای غیرادمین هر دو `404` یکسان می‌دهند

- [x] `PATCH /api/v1/admin/event-submissions/{eventSubmission}/approve` — [ApproveEventSubmissionTest.php](Feature/Api/V1/EventSubmission/ApproveEventSubmissionTest.php)
  - فقط ادمین و فقط درخواست در انتظار؛ اعمال snapshot ساخت یا ویرایش روی رویداد و انواع بلیت؛ ثبت بازبین و زمان؛ جلوگیری از تأیید ظرفیت کمتر از رزروشده و تأیید دوباره

- [x] `PATCH /api/v1/admin/event-submissions/{eventSubmission}/reject` — [RejectEventSubmissionTest.php](Feature/Api/V1/EventSubmission/RejectEventSubmissionTest.php)
  - فقط ادمین با پیام اختصاصی منع دسترسی و فقط درخواست در انتظار؛ اعتبارسنجی دلیل رد؛ رد درخواست ساخت، بی‌تغییرماندن داده‌ی زنده برای درخواست ویرایش، ثبت بازبین و دلیل و منع رد دوباره یا رد درخواست لغوشده

## دسته‌بندی‌ها

پارامتر `{category}` در روت‌های دارای دسته‌بندی با `slug` شناسایی می‌شود؛ `id` دیتابیس و روابط داخلی بدون تغییر باقی می‌مانند.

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

در روت‌های تو‌در‌توی رویداد و نوع بلیت، پارامتر `{event}` با `slug` شناسایی می‌شود.
پارامتر مستقل `{ticketType}` در مسیرهای نمایش، ویرایش و حذف با ULID شناسایی می‌شود؛ `id` عددی در پاسخ حفظ شده و `ulid` نیز برگردانده می‌شود.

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

## علاقه‌مندی رویدادها

- [ ] `GET /api/v1/my-favorites` — [ManageEventFavoritesTest.php](Feature/Api/V1/Favorite/ManageEventFavoritesTest.php)
  - نمایش علاقه‌مندی‌های همان کاربر، صفحه‌بندی و پنهان‌ماندن رویدادهای غیرعمومی

- [ ] `POST /api/v1/events/{event}/favorite` — [ManageEventFavoritesTest.php](Feature/Api/V1/Favorite/ManageEventFavoritesTest.php)
  - احراز هویت، دسترسی نقش‌ها، فقط رویداد عمومی با نوع بلیت فعال، افزودن تکراری بدون رکورد تکراری

- [ ] `DELETE /api/v1/events/{event}/favorite` — [ManageEventFavoritesTest.php](Feature/Api/V1/Favorite/ManageEventFavoritesTest.php)
  - حذف علاقه‌مندی خود کاربر، منع حذف علاقه‌مندی دیگران و امکان حذف پس از لغو رویداد

## آزمون‌های معماری و اجزای استخراج‌شده

- [x] تولید شناسه‌ی یکتای دسته‌بندی و رویداد

  [تست دسته‌بندی](Feature/Actions/V1/Category/GenerateUniqueCategorySlugTest.php) · [تست رویداد](Feature/Actions/V1/Event/GenerateUniqueEventSlugTest.php)

- [x] ساخت و به‌روزرسانی درخواست بررسی رویداد

  [تست ساخت](Feature/Actions/V1/Event/CreateEventSubmissionTest.php) · [تست به‌روزرسانی](Feature/Actions/V1/Event/UpdateEventSubmissionTest.php)

- [x] همگام‌سازی انواع بلیت هنگام تغییر یا تأیید رویداد

  [SyncEventTicketTypesTest.php](Feature/Actions/V1/Event/SyncEventTicketTypesTest.php)

- [x] سیاست‌های دسترسی دسته‌بندی، رویداد، درخواست رویداد، درخواست برگزارکنندگی، نوع بلیت و کاربر

  [فایل تست‌های پالیسی](Feature/Policies)

- [x] کوئری جزئیات رویداد و رفتار نمایش انواع بلیت

  [GetEventDetailsTest.php](Feature/Queries/Api/V1/Event/GetEventDetailsTest.php)
