export const SEARCH_GROUP_LABELS = {
    workspace: 'Utama',
    operational: 'Operasional',
    master: 'Master Data',
    report: 'Laporan',
    system: 'Sistem',
    audit: 'Audit Log',
    configuration: 'Pengaturan',
    personal: 'Akun',
};

export function searchGroupLabel(group) {
    return SEARCH_GROUP_LABELS[group] ?? 'Lainnya';
}

// Autocomplete markup and interaction from Vuexy assets/js/main.js.
// Menu data comes from the authorized Blade navigation instead of the template's example JSON.
export function initializeTemplateSearch() {
    const entries = [...document.getElementById('admin-search-data').content.querySelectorAll('a')];
    const navigation = {};
    entries.forEach((element) => {
        const category = searchGroupLabel(element.dataset.searchGroup);
        (navigation[category] ??= []).push({
            name: element.textContent.trim(),
            url: element.href,
            icon: [...element.querySelector('i').classList].find((name) =>
                name.startsWith('tabler-'),
            ),
        });
    });
    const data = { navigation, suggestions: navigation };
    let wasOpen = false,
        previousOverflow = '',
        previousPadding = '';
    const SearchConfig = {
        container: '#autocomplete',
        placeholder: 'Cari menu [CTRL + K]',
        classNames: {
            detachedContainer: 'd-flex flex-column',
            detachedFormContainer:
                'd-flex align-items-center justify-content-between border-bottom',
            form: 'd-flex align-items-center',
            input: 'search-control border-none',
            detachedCancelButton: 'btn-search-close',
            panel: 'flex-grow content-wrapper overflow-hidden position-relative',
            panelLayout: 'h-100',
            clearButton: 'd-none',
            item: 'd-block',
        },
    };

    function initializeAutocomplete() {
        const searchElement = document.getElementById('autocomplete');
        if (!searchElement) return;

        return autocomplete({
            ...SearchConfig,
            translations: {
                submitButtonTitle: 'Cari',
                clearButtonTitle: 'Hapus pencarian',
                detachedCancelButtonText: 'Tutup',
                detachedSearchButtonTitle: 'Cari menu',
            },
            openOnFocus: true,
            onStateChange({ state, setQuery }) {
                // When autocomplete is opened
                if (state.isOpen) {
                    if (!wasOpen) {
                        document.dispatchEvent(new Event('drivehub:search-opening'));
                        previousOverflow = document.body.style.overflow;
                        previousPadding = document.body.style.paddingRight;
                    }
                    wasOpen = true;
                    document.body.classList.add('admin-search-open');
                    // Hide body scroll and add padding to prevent layout shift
                    document.body.style.overflow = 'hidden';
                    document.body.style.paddingRight = 'var(--bs-scrollbar-width)';
                    // Replace "Cancel" text with icon
                    const cancelIcon = document.querySelector('.aa-DetachedCancelButton');
                    if (cancelIcon) {
                        cancelIcon.innerHTML =
                            '<span class="text-body-secondary">[esc]</span> <span class="icon-base icon-md ti tabler-x text-heading"></span>';
                    }

                    // Perfect Scrollbar
                    if (!window.autoCompletePS) {
                        const panel = document.querySelector('.aa-Panel');
                        if (panel) {
                            window.autoCompletePS = new PerfectScrollbar(panel);
                        }
                    }
                } else {
                    // When autocomplete is closed
                    if (state.status === 'idle' && state.query) {
                        setQuery('');
                    }

                    // Restore body scroll and padding when autocomplete is closed
                    if (wasOpen) {
                        document.body.classList.remove('admin-search-open');
                        document.body.style.overflow = previousOverflow;
                        document.body.style.paddingRight = previousPadding;
                        window.autoCompletePS?.destroy();
                        delete window.autoCompletePS;
                        wasOpen = false;
                    }
                }
            },
            render(args, root) {
                const { render, html, children, state } = args;

                // Initial Suggestions
                if (!state.query) {
                    const initialSuggestions = html`
                        <div class="p-5 p-lg-12">
                            <div class="row g-4">
                                ${Object.entries(data.suggestions || {}).map(
                                    ([section, items]) => html`
                                        <div class="col-md-6 suggestion-section">
                                            <p class="search-headings mb-2">${section}</p>
                                            <div class="suggestion-items">
                                                ${items.map(
                                                    (item) => html`
                                                        <a
                                                            href="${item.url}"
                                                            class="suggestion-item d-flex align-items-center"
                                                        >
                                                            <i
                                                                class="icon-base ti ${item.icon}"
                                                            ></i>
                                                            <span>${item.name}</span>
                                                        </a>
                                                    `,
                                                )}
                                            </div>
                                        </div>
                                    `,
                                )}
                            </div>
                        </div>
                    `;

                    render(initialSuggestions, root);
                    return;
                }

                // No items
                if (!args.sections.length) {
                    render(
                        html`
                            <div class="search-no-results-wrapper">
                                <div class="d-flex justify-content-center align-items-center h-100">
                                    <div class="text-center text-heading">
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            width="64"
                                            height="64"
                                            viewBox="0 0 24 24"
                                        >
                                            <g
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="0.6"
                                            >
                                                <path d="M14 3v4a1 1 0 0 0 1 1h4" />
                                                <path
                                                    d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2m-5-4h.01M12 11v3"
                                                />
                                            </g>
                                        </svg>
                                        <h5 class="mt-2">Menu tidak ditemukan</h5>
                                    </div>
                                </div>
                            </div>
                        `,
                        root,
                    );
                    return;
                }

                render(children, root);
                window.autoCompletePS?.update();
            },
            getSources() {
                const sources = [];

                // Add navigation sources if available
                if (data.navigation) {
                    // Add other navigation sources first
                    const navigationSources = Object.keys(data.navigation)
                        .filter((section) => section !== 'files' && section !== 'members')
                        .map((section) => ({
                            sourceId: `nav-${section}`,
                            getItems({ query }) {
                                const items = data.navigation[section];
                                if (!query) return items;
                                const term = query.toLowerCase();
                                if (section.toLowerCase().includes(term)) return items;
                                return items.filter((item) =>
                                    item.name.toLowerCase().includes(term),
                                );
                            },
                            getItemUrl({ item }) {
                                return item.url;
                            },
                            templates: {
                                header({ items, html }) {
                                    if (items.length === 0) return null;
                                    return html`<span class="search-headings">${section}</span>`;
                                },
                                item({ item, html }) {
                                    return html`
                                        <a
                                            href="${item.url}"
                                            class="d-flex justify-content-between align-items-center"
                                        >
                                            <span class="item-wrapper"
                                                ><i class="icon-base ti ${item.icon}"></i
                                                >${item.name}</span
                                            >
                                            <svg
                                                xmlns="http://www.w3.org/2000/svg"
                                                width="20px"
                                                height="20px"
                                                viewBox="0 0 24 24"
                                            >
                                                <g
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    stroke-width="1.8"
                                                    color="currentColor"
                                                >
                                                    <path d="M11 6h4.5a4.5 4.5 0 1 1 0 9H4" />
                                                    <path d="M7 12s-3 2.21-3 3s3 3 3 3" />
                                                </g>
                                            </svg>
                                        </a>
                                    `;
                                },
                            },
                        }));
                    sources.push(...navigationSources);
                }

                return sources;
            },
        });
    }

    const search = initializeAutocomplete();
    const button = document.querySelector('.aa-DetachedSearchButton');
    button.setAttribute('aria-label', 'Cari menu');
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            if (document.body.classList.contains('modal-open')) return;
            event.preventDefault();
            button.click();
        }
    });
    return search;
}
