<div
    class="meetix-docs-page"
    x-data="{
        activeResponseKey: null,
        routeSearch: '',
        hasSearchResults: true,
        copiedRouteAddress: null,
        filterRoutes() {
            this.hasSearchResults = window.MeetixDocumentationSearch.filter(this.routeSearch) > 0;
            this.updateActiveController();
        },
        async copyRouteAddress(event) {
            const routeAddress = event.currentTarget.dataset.routeAddress;

            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(routeAddress);
                } else {
                    this.copyRouteAddressFallback(routeAddress);
                }

                this.copiedRouteAddress = routeAddress;
                window.setTimeout(() => {
                    if (this.copiedRouteAddress === routeAddress) {
                        this.copiedRouteAddress = null;
                    }
                }, 1400);
            } catch {
                this.copyRouteAddressFallback(routeAddress);
                this.copiedRouteAddress = routeAddress;
                window.setTimeout(() => {
                    if (this.copiedRouteAddress === routeAddress) {
                        this.copiedRouteAddress = null;
                    }
                }, 1400);
            }
        },
        copyRouteAddressFallback(routeAddress) {
            const input = document.createElement('textarea');

            input.value = routeAddress;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            input.remove();
        },
        findControllerScrollContainer(element) {
            let scrollContainer = element.parentElement;

            while (scrollContainer && scrollContainer !== document.body) {
                const overflowY = window.getComputedStyle(scrollContainer).overflowY;

                if (
                    ['auto', 'scroll', 'overlay'].includes(overflowY) &&
                    scrollContainer.scrollHeight > scrollContainer.clientHeight
                ) {
                    return scrollContainer;
                }

                scrollContainer = scrollContainer.parentElement;
            }

            return document.scrollingElement;
        },
        setActiveController(controllerId) {
            document.querySelectorAll('.fi-sidebar-item[data-route-section]').forEach((item) => {
                const isActive = item.dataset.routeSection === controllerId;
                const link = item.querySelector('a');

                item.classList.toggle('is-current', isActive);

                if (isActive) {
                    link?.setAttribute('aria-current', 'location');
                } else if (link?.getAttribute('aria-current') === 'location') {
                    link.removeAttribute('aria-current');
                }
            });
        },
        updateActiveController() {
            const sections = Array.from(document.getElementsByClassName('meetix-docs-controller-card'))
                .filter((section) => section.id.startsWith('routes-') && ! section.classList.contains('is-search-hidden'));

            if (! sections.length) {
                this.setActiveController(null);

                return;
            }

            const scrollContainer = this.findControllerScrollContainer(sections[0]);
            const isDocumentScroll = scrollContainer === document.scrollingElement;
            const scrollViewportTop = isDocumentScroll ? 0 : scrollContainer.getBoundingClientRect().top;
            const topbarBottom = document.querySelector('.fi-topbar-ctn')?.getBoundingClientRect().bottom ?? 0;
            const activationLine = Math.max(scrollViewportTop, topbarBottom) + 24;
            const isAtBottom = scrollContainer.scrollTop + scrollContainer.clientHeight >= scrollContainer.scrollHeight - 2;
            let activeSectionId = sections[0].id;

            if (isAtBottom) {
                activeSectionId = sections[sections.length - 1].id;
            } else {
                sections.forEach((section) => {
                    if (section.getBoundingClientRect().top <= activationLine) {
                        activeSectionId = section.id;
                    }
                });
            }

            this.setActiveController(activeSectionId);
        },
        observeControllerSections() {
            const sections = Array.from(document.getElementsByClassName('meetix-docs-controller-card'))
                .filter((section) => section.id.startsWith('routes-'));

            if (! sections.length) {
                return;
            }

            const scrollContainer = this.findControllerScrollContainer(sections[0]);
            const scrollTarget = scrollContainer === document.scrollingElement ? window : scrollContainer;
            const update = () => this.updateActiveController();

            scrollTarget.addEventListener('scroll', update, { passive: true });
            window.addEventListener('resize', update, { passive: true });
            update();
        },
        scrollToController(event) {
            const link = event.target.closest('a');

            if (! link) {
                return;
            }

            const destination = new URL(link.href, window.location.href);
            const controllerId = destination.hash.slice(1);

            if (
                destination.origin !== window.location.origin ||
                destination.pathname !== window.location.pathname ||
                ! controllerId.startsWith('routes-')
            ) {
                return;
            }

            const target = document.getElementById(controllerId);

            if (! target) {
                return;
            }

            event.preventDefault();
            this.setActiveController(target.id);

            if (window.meetixRouteScrollAnimation) {
                cancelAnimationFrame(window.meetixRouteScrollAnimation.frame);
                window.meetixRouteScrollAnimation.container.style.scrollBehavior = window.meetixRouteScrollAnimation.previousBehavior;
                window.meetixRouteScrollAnimation = null;
            }

            history.pushState(null, '', `${destination.pathname}${destination.search}${destination.hash}`);

            const scrollContainer = this.findControllerScrollContainer(target);
            const isDocumentScroll = scrollContainer === document.scrollingElement;

            const scrollViewportTop = isDocumentScroll ? 0 : scrollContainer.getBoundingClientRect().top;
            const topbarBottom = document.querySelector('.fi-topbar-ctn')?.getBoundingClientRect().bottom ?? 0;
            const visibleTopOffset = Math.max(0, topbarBottom - scrollViewportTop) + 16;
            const startScroll = scrollContainer.scrollTop;
            const maximumScroll = scrollContainer.scrollHeight - scrollContainer.clientHeight;
            const targetScroll = Math.min(
                maximumScroll,
                Math.max(0, startScroll + target.getBoundingClientRect().top - scrollViewportTop - visibleTopOffset)
            );
            const distance = targetScroll - startScroll;

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                scrollContainer.scrollTop = targetScroll;
                return;
            }

            const duration = Math.min(900, Math.max(550, Math.abs(distance) * 0.35));
            const startedAt = performance.now();
            const previousBehavior = scrollContainer.style.scrollBehavior;
            const animation = { frame: null, container: scrollContainer, previousBehavior };

            scrollContainer.style.scrollBehavior = 'auto';
            window.meetixRouteScrollAnimation = animation;

            const animate = (currentTime) => {
                const progress = Math.min((currentTime - startedAt) / duration, 1);
                const easeOut = 1 - Math.pow(1 - progress, 3);

                scrollContainer.scrollTop = startScroll + (distance * easeOut);

                if (progress < 1) {
                    animation.frame = requestAnimationFrame(animate);

                    return;
                }

                scrollContainer.style.scrollBehavior = previousBehavior;
                window.meetixRouteScrollAnimation = null;
            };

            animation.frame = requestAnimationFrame(animate);
        },
    }"
    x-init="observeControllerSections(); filterRoutes()"
    x-on:click.window="scrollToController($event)"
    x-on:keydown.escape.window="activeResponseKey = null"
>
    <div class="meetix-docs-toolbar">
        <label class="meetix-docs-search-label" for="meetix-route-search">جست‌وجوی روت</label>
        <input
            id="meetix-route-search"
            type="search"
            x-model="routeSearch"
            x-on:input="filterRoutes()"
            placeholder="جست‌وجو بر اساس نام، مسیر یا متد"
            class="meetix-docs-search-input"
        >
    </div>

    <p x-cloak x-show="routeSearch.trim() !== '' && ! hasSearchResults" class="meetix-docs-no-search-results">
        روتی با این عبارت پیدا نشد.
    </p>

    @foreach ($controllerGroups as $controllerGroup)
        <section id="{{ $controllerGroup['id'] }}" data-doc-search-group class="meetix-docs-controller-card">
            <header class="meetix-docs-controller-header">
                <h2 class="meetix-docs-controller-title">{{ $controllerGroup['title'] }}</h2>
                <span class="meetix-docs-muted meetix-docs-controller-count"><span data-route-count data-doc-search-count>{{ count($controllerGroup['operations']) }}</span> روت</span>
            </header>

            <div class="meetix-docs-operations">
                @foreach ($controllerGroup['operations'] as $operation)
                    <article
                        data-route-title="{{ $operation['title'] }}"
                        data-route-address="{{ $operation['address'] }}"
                        data-route-method="{{ $operation['method'] }}"
                        data-doc-search-item
                        data-doc-search-text="{{ $operation['title'] }} {{ $operation['address'] }} {{ $operation['method'] }} {{ $operation['response_search_text'] }}"
                        class="meetix-docs-route-card"
                    >
                        <header class="meetix-docs-route-header">
                            <div class="meetix-docs-route-heading">
                                <h3 title="{{ $operation['title'] }}" class="meetix-docs-route-title {{ $operation['has_compact_title'] ? 'is-compact' : '' }}">{{ $operation['title'] }}</h3>
                            </div>
                            <div dir="ltr" class="meetix-docs-route-meta">
                                <span dir="ltr" class="meetix-docs-method meetix-docs-method--{{ strtolower($operation['method']) }}">{{ $operation['method'] }}</span>
                                <code
                                    dir="ltr"
                                    @if ($operation['has_truncated_address']) title="{{ $operation['address'] }}" @endif
                                    class="meetix-docs-route-address {{ $operation['has_truncated_address'] ? 'is-truncated' : '' }}"
                                >{{ $operation['display_address'] }}</code>
                                <button
                                    type="button"
                                    data-route-address="{{ $operation['address'] }}"
                                    x-on:click.stop="copyRouteAddress($event)"
                                    x-bind:class="copiedRouteAddress === $el.dataset.routeAddress ? 'is-copied' : ''"
                                    x-bind:aria-label="copiedRouteAddress === $el.dataset.routeAddress ? 'مسیر کپی شد' : 'کپی مسیر روت'"
                                    title="کپی مسیر روت"
                                    class="meetix-docs-copy-route"
                                >
                                    <span x-show="copiedRouteAddress !== $el.parentElement.dataset.routeAddress" aria-hidden="true">⧉</span>
                                    <span x-cloak x-show="copiedRouteAddress === $el.parentElement.dataset.routeAddress" aria-hidden="true">✓</span>
                                </button>
                            </div>
                        </header>

                        <div class="meetix-docs-route-content">
                            <section class="meetix-docs-section-card">
                                <div class="meetix-docs-section-heading">
                                    <h4 class="meetix-docs-section-title">بدنهٔ درخواست</h4>
                                    @if ($operation['media_type'])
                                        <code dir="ltr" class="meetix-docs-muted meetix-docs-response-format">{{ $operation['media_type'] }}</code>
                                    @endif
                                </div>

                                @if ($operation['body_parameters'])
                                    <div class="meetix-docs-input-groups">
                                        <div class="meetix-docs-input-card">
                                            <div class="meetix-docs-input-list">
                                                @foreach ($operation['body_parameters'] as $parameter)
                                                    <div class="meetix-docs-input-row">
                                                        <code dir="ltr" class="meetix-docs-param-name">{{ $parameter['name'] }}</code>
                                                        <div class="meetix-docs-param-meta">
                                                            <span dir="ltr" class="meetix-docs-param-type">{{ $parameter['type'] }}</span>
                                                            <span class="meetix-docs-required {{ $parameter['required'] === 'اجباری' ? 'is-required' : '' }}">{{ $parameter['required'] }}</span>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @else
                                    <p class="meetix-docs-empty">این روت بدنهٔ درخواست نمی‌گیرد.</p>
                                @endif
                            </section>

                            <div class="meetix-docs-response-buttons">
                                @foreach ($operation['response_groups'] as $responseGroup)
                                    <button
                                        type="button"
                                        x-on:click.stop="activeResponseKey = activeResponseKey === '{{ $responseGroup['key'] }}' ? null : '{{ $responseGroup['key'] }}'"
                                        x-bind:aria-pressed="activeResponseKey === '{{ $responseGroup['key'] }}'"
                                        aria-label="HTTP {{ $responseGroup['status'] }}"
                                        class="meetix-docs-response-button {{ $responseGroup['status'] < 400 ? 'is-success' : 'is-error' }}"
                                    >
                                        <span dir="ltr">{{ $responseGroup['status'] }}</span>
                                    </button>
                                @endforeach
                            </div>

                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    <div
        x-cloak
        x-show="activeResponseKey !== null"
        x-transition.opacity
        x-on:click.self="activeResponseKey = null"
        class="meetix-docs-response-overlay"
    >
        <section
            role="dialog"
            aria-modal="true"
            aria-label="جزئیات پاسخ"
            x-on:click.stop
            class="meetix-docs-response-modal"
        >
            @foreach ($controllerGroups as $controllerGroup)
                @foreach ($controllerGroup['operations'] as $operation)
                    @foreach ($operation['response_groups'] as $responseGroup)
                        <div
                            x-cloak
                            x-show="activeResponseKey === '{{ $responseGroup['key'] }}'"
                            class="meetix-docs-response-modal-content"
                        >
                            <header class="meetix-docs-response-modal-header">
                                <h2 title="{{ $operation['title'] }}" class="meetix-docs-route-title {{ $operation['has_compact_title'] ? 'is-compact' : '' }}">{{ $operation['title'] }}</h2>
                                <div dir="ltr" class="meetix-docs-response-route-meta">
                                    <span dir="ltr" class="meetix-docs-method meetix-docs-method--{{ strtolower($operation['method']) }}">{{ $operation['method'] }}</span>
                                    <code dir="ltr" class="meetix-docs-route-address">{{ $operation['address'] }}</code>
                                </div>
                                <button
                                    type="button"
                                    x-on:click="activeResponseKey = null"
                                    aria-label="بستن جزئیات پاسخ"
                                    class="meetix-docs-response-close"
                                >
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </header>

                            <div class="meetix-docs-response-panel">
                                <div class="meetix-docs-response-group-heading">
                                    <span dir="ltr" class="meetix-docs-response-status">HTTP {{ $responseGroup['status'] }}</span>
                                </div>

                                <div class="meetix-docs-response-cases">
                                    @foreach ($responseGroup['responses'] as $response)
                                        <article class="meetix-docs-response-case">
                                            <div class="meetix-docs-response-meta">
                                                @if ($response['code'])
                                                    <code dir="ltr" class="meetix-docs-response-code">{{ $response['code'] }}</code>
                                                @else
                                                    <span class="meetix-docs-response-code">{{ $response['label'] }}</span>
                                                @endif
                                                <code dir="ltr" class="meetix-docs-response-format">{{ $response['content_type'] }}</code>
                                            </div>

                                            <p dir="ltr" class="meetix-docs-response-message">{{ $response['message'] }}</p>

                                            @if ($response['content_type'] === 'application/json')
                                                <pre dir="ltr" class="meetix-docs-response-content"><code>{{ $response['response'] }}</code></pre>
                                            @else
                                                <p dir="ltr" class="meetix-docs-response-content">{{ $response['response'] }}</p>
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                @endforeach
            @endforeach
        </section>
    </div>
</div>
