(() => {
    const normalize = (value) => String(value ?? '').trim().toLocaleLowerCase();

    window.MeetixDocumentationSearch = {
        filter(query) {
            const normalizedQuery = normalize(query);
            let visibleItemCount = 0;

            document.querySelectorAll('[data-doc-search-item]').forEach((item) => {
                const searchableText = normalize(item.dataset.docSearchText);
                const isMatch = searchableText.includes(normalizedQuery);

                item.classList.toggle('is-search-hidden', ! isMatch);
                visibleItemCount += isMatch ? 1 : 0;
            });

            document.querySelectorAll('[data-doc-search-group]').forEach((group) => {
                const visibleGroupCount = group.querySelectorAll(
                    '[data-doc-search-item]:not(.is-search-hidden)'
                ).length;

                group.classList.toggle('is-search-hidden', visibleGroupCount === 0);

                const countElement = group.querySelector('[data-doc-search-count]');

                if (countElement) {
                    countElement.textContent = visibleGroupCount;
                }
            });

            const navigationItems = Array.from(
                document.querySelectorAll('.fi-sidebar-item[data-doc-search-navigation]')
            );

            navigationItems.forEach((item) => {
                const section = document.getElementById(item.dataset.docSearchNavigation);

                item.classList.toggle(
                    'is-search-hidden',
                    ! section || section.classList.contains('is-search-hidden')
                );
            });

            const visibleNavigationItems = navigationItems.filter(
                (item) => ! item.classList.contains('is-search-hidden')
            );

            visibleNavigationItems.forEach((item, index) => {
                item.classList.toggle('is-search-first', index === 0);
                item.classList.toggle('is-search-last', index === visibleNavigationItems.length - 1);
            });

            return visibleItemCount;
        },
    };
})();
