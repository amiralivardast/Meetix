<div class="meetix-docs-page meetix-docs-home">
    <section class="meetix-docs-home-intro">
        <p class="meetix-docs-home-eyebrow">مستندات API</p>
        <h2 class="meetix-docs-home-title">به مستندات Meetix خوش آمدید</h2>
        <p class="meetix-docs-home-description">
            Meetix یک سامانهٔ مدیریت رویداد و رزرو بلیت است. این API قابلیت‌های حساب کاربری، انتشار و بررسی رویدادها، رزرو، پرداخت آزمایشی و صدور بلیت را فراهم می‌کند.
        </p>
        <a href="{{ \App\Filament\Pages\RoutesDashboard::getUrl() }}" class="meetix-docs-home-link">
            مشاهدهٔ روت‌های API
            <span aria-hidden="true">←</span>
        </a>
    </section>

    <section class="meetix-docs-section-card meetix-docs-home-api-card">
        <header class="meetix-docs-home-api-header">
            <h3 class="meetix-docs-section-title">اطلاعات اتصال API</h3>
            <span class="meetix-docs-home-api-badge">{{ $apiVersion }}</span>
        </header>

        <div class="meetix-docs-home-api-grid">
            <div class="meetix-docs-home-api-item">
                <span class="meetix-docs-home-api-label">آدرس پایه</span>
                <code dir="ltr" class="meetix-docs-home-value">{{ $apiBaseUrl }}</code>
                <p class="meetix-docs-muted">مسیرهای نسخهٔ {{ $apiVersion }} با این پیشوند شروع می‌شوند.</p>
            </div>

            <div class="meetix-docs-home-api-item">
                <span class="meetix-docs-home-api-label">قالب رایج درخواست</span>
                <code dir="ltr" class="meetix-docs-home-value">application/json</code>
                <p class="meetix-docs-muted">برای آپلود تصویر از multipart/form-data استفاده می‌شود.</p>
            </div>

            <div class="meetix-docs-home-api-item">
                <span class="meetix-docs-home-api-label">احراز هویت</span>
                <code dir="ltr" class="meetix-docs-home-value">Bearer Token</code>
                <p class="meetix-docs-muted">روت‌های محافظت‌شده به توکن معتبر نیاز دارند.</p>
            </div>
        </div>
    </section>

    <section class="meetix-docs-section-card meetix-docs-home-overview">
        <h3 class="meetix-docs-section-title">قابلیت‌های اصلی</h3>
        <div class="meetix-docs-home-features">
            <div class="meetix-docs-home-feature">
                <span class="meetix-docs-home-feature-mark" aria-hidden="true">01</span>
                <span>مدیریت حساب‌ها و سطح دسترسی کاربران</span>
            </div>
            <div class="meetix-docs-home-feature">
                <span class="meetix-docs-home-feature-mark" aria-hidden="true">02</span>
                <span>ساخت، انتشار و بررسی رویدادها</span>
            </div>
            <div class="meetix-docs-home-feature">
                <span class="meetix-docs-home-feature-mark" aria-hidden="true">03</span>
                <span>مدیریت انواع بلیت و ظرفیت رویداد</span>
            </div>
            <div class="meetix-docs-home-feature">
                <span class="meetix-docs-home-feature-mark" aria-hidden="true">04</span>
                <span>رزرو بلیت، پرداخت آزمایشی و صدور بلیت</span>
            </div>
        </div>
    </section>
</div>
