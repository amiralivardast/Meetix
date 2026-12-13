<div
    class="meetix-docs-page meetix-docs-error-page"
    x-data="{
        activeErrorSection: null,
        errorSearch: '',
        hasSearchResults: true,
        observer: null,
        filterErrorCodes() {
            this.hasSearchResults = window.MeetixDocumentationSearch.filter(this.errorSearch) > 0;
        },
        init() {
            this.observer = new IntersectionObserver((entries) => {
                const visibleSections = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((first, second) => first.boundingClientRect.top - second.boundingClientRect.top);

                if (visibleSections.length) {
                    this.setActiveErrorSection(visibleSections[0].target.id);
                }
            }, { rootMargin: '-15% 0px -70% 0px' });

            document.querySelectorAll('[data-error-section-id]').forEach((section) => {
                this.observer.observe(section);
            });
        },
        setActiveErrorSection(sectionId) {
            this.activeErrorSection = sectionId;

            document.querySelectorAll('.fi-sidebar-item[data-error-section]').forEach((item) => {
                const isActive = item.dataset.errorSection === sectionId;
                const link = item.querySelector('a');

                item.classList.toggle('is-current', isActive);

                if (isActive) {
                    link?.setAttribute('aria-current', 'location');
                } else if (link?.getAttribute('aria-current') === 'location') {
                    link.removeAttribute('aria-current');
                }
            });
        },
    }"
>
    <div class="meetix-docs-toolbar">
        <label class="meetix-docs-search-label" for="meetix-error-code-search">جست‌وجوی کد خطا</label>
        <input
            id="meetix-error-code-search"
            type="search"
            x-model="errorSearch"
            x-on:input="filterErrorCodes()"
            placeholder="جست‌وجو بر اساس کد، پیام یا توضیح"
            class="meetix-docs-search-input"
        >
    </div>

    <p x-cloak x-show="errorSearch.trim() !== '' && ! hasSearchResults" class="meetix-docs-no-search-results">
        کدی با این عبارت پیدا نشد.
    </p>

    @foreach ($errorGroups as $group)
        <section
            id="{{ $group['id'] }}"
            data-doc-search-group
            data-error-section-id
            class="meetix-docs-error-group"
        >
            <header class="meetix-docs-controller-header meetix-docs-error-group-header">
                <h2 class="meetix-docs-controller-title">{{ $group['title'] }}</h2>
                <span class="meetix-docs-controller-count"><span data-doc-search-count>{{ $group['count'] }}</span> کد</span>
            </header>

            <div class="meetix-docs-error-grid">
                @foreach ($group['codes'] as $errorCode)
                    <article
                        data-doc-search-item
                        data-doc-search-text="{{ $errorCode['code'] }} HTTP {{ $errorCode['status'] }} {{ $errorCode['meaning'] }} {{ $errorCode['message'] }}"
                        class="meetix-docs-error-card"
                    >
                        <header class="meetix-docs-error-card-header">
                            <code dir="ltr" class="meetix-docs-error-name">{{ $errorCode['code'] }}</code>
                            <span
                                dir="ltr"
                                class="meetix-docs-error-status {{ $errorCode['status'] >= 500 ? 'is-server-error' : 'is-error' }}"
                            >
                                HTTP {{ $errorCode['status'] }}
                            </span>
                        </header>

                        <p class="meetix-docs-error-meaning">{{ $errorCode['meaning'] }}</p>
                        <span class="meetix-docs-error-message-label">پیام پیش‌فرض API</span>
                        <p dir="ltr" class="meetix-docs-error-message">{{ $errorCode['message'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
