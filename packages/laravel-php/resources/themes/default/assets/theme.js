/**
 * Pagekit Studio — Default (Bricknet) Theme Runtime
 * Zero external dependencies; loaded with CSP nonce in layouts/page.liquid.
 */
(() => {
    const initHeader = () => {
        const header = document.querySelector('[data-bn-header]');
        if (header instanceof HTMLElement && header.dataset.sticky === 'true') {
            const onScroll = () => {
                header.classList.toggle('is-scrolled', window.scrollY > 120);
            };
            onScroll();
            window.addEventListener('scroll', onScroll, { passive: true });
        }

        const drawer = document.querySelector('[data-bn-drawer]');
        const openBtn = document.querySelector('[data-bn-drawer-open]');
        const closeBtns = document.querySelectorAll('[data-bn-drawer-close]');
        if (!(drawer instanceof HTMLElement) || !(openBtn instanceof HTMLElement)) {
            return;
        }

        const setOpen = (open) => {
            drawer.classList.toggle('is-open', open);
            drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.body.style.overflow = open ? 'hidden' : '';
            if (!open) openBtn.focus();
        };

        openBtn.addEventListener('click', () => setOpen(true));
        closeBtns.forEach((btn) => btn.addEventListener('click', () => setOpen(false)));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && drawer.classList.contains('is-open')) {
                setOpen(false);
            }
        });
    };

    const initCarousels = () => {
        document.querySelectorAll('[data-bn-carousel]').forEach((root) => {
            if (!(root instanceof HTMLElement)) return;
            const mode = root.dataset.mode || 'fade';
            const autoplayMs = Number(root.dataset.autoplay || '0');
            const track = root.querySelector('[data-bn-track]');
            const slides = track instanceof HTMLElement ? Array.from(track.children) : [];
            if (slides.length === 0) return;
            slides.forEach((slide) => slide.classList.add('bn-carousel__slide'));

            let index = 0;
            let timer = null;

            const prevBtn = root.querySelector('[data-bn-prev]');
            const nextBtn = root.querySelector('[data-bn-next]');
            const indicators = Array.from(root.querySelectorAll('[data-bn-indicator]'));

            const maxIndex = () => {
                if (mode === 'slides' && window.innerWidth > 1024) {
                    return Math.max(0, slides.length - 2);
                }
                return Math.max(0, slides.length - 1);
            };

            const render = () => {
                index = Math.max(0, Math.min(index, maxIndex()));
                if (mode === 'fade') {
                    slides.forEach((slide, i) => slide.classList.toggle('is-active', i === index));
                } else if (track instanceof HTMLElement) {
                    const first = slides[0];
                    const step = first instanceof HTMLElement ? first.getBoundingClientRect().width + 32 : 0;
                    track.style.transform = `translate3d(-${index * step}px, 0, 0)`;
                }
                indicators.forEach((btn, i) => {
                    btn.classList.toggle('is-active', i === index);
                    btn.setAttribute('aria-current', i === index ? 'true' : 'false');
                });
            };

            const goTo = (next) => {
                const limit = maxIndex();
                index = next < 0 ? limit : next > limit ? 0 : next;
                render();
            };

            prevBtn?.addEventListener('click', () => goTo(index - 1));
            nextBtn?.addEventListener('click', () => goTo(index + 1));
            indicators.forEach((btn, i) => btn.addEventListener('click', () => goTo(i)));
            window.addEventListener('resize', render, { passive: true });

            if (autoplayMs > 0 && slides.length > 1) {
                const start = () => {
                    timer = window.setInterval(() => goTo(index + 1), autoplayMs);
                };
                const stop = () => {
                    if (timer !== null) {
                        window.clearInterval(timer);
                        timer = null;
                    }
                };
                start();
                root.addEventListener('mouseenter', stop);
                root.addEventListener('mouseleave', start);
            }

            render();
        });
    };

    const initPortfolios = () => {
        document.querySelectorAll('[data-bn-portfolio]').forEach((root) => {
            if (!(root instanceof HTMLElement)) return;
            const tabs = Array.from(root.querySelectorAll('[data-bn-filter-tab]'));
            const items = Array.from(root.querySelectorAll('[data-bn-portfolio-item]'));
            const searchInput = root.querySelector('[data-bn-search]');
            const clearBtn = root.querySelector('[data-bn-search-clear]');

            let activeGroup = 'all';

            const applyFilter = () => {
                const query = searchInput instanceof HTMLInputElement ? searchInput.value.trim().toLowerCase() : '';
                items.forEach((item) => {
                    if (!(item instanceof HTMLElement)) return;
                    const groups = (item.dataset.groups || 'all')
                        .split(',')
                        .map((g) => g.trim().toLowerCase());
                    const title = (item.dataset.title || item.textContent || '').toLowerCase();
                    const matchesGroup = activeGroup === 'all' || groups.includes(activeGroup);
                    const matchesQuery = query === '' || title.includes(query);
                    item.hidden = !(matchesGroup && matchesQuery);
                });
            };

            tabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    if (!(tab instanceof HTMLElement)) return;
                    activeGroup = (tab.dataset.group || 'all').toLowerCase();
                    tabs.forEach((t) => t.classList.toggle('is-active', t === tab));
                    applyFilter();
                });
            });

            if (searchInput instanceof HTMLInputElement) {
                searchInput.addEventListener('input', applyFilter);
            }

            if (clearBtn instanceof HTMLElement && searchInput instanceof HTMLInputElement) {
                clearBtn.addEventListener('click', () => {
                    searchInput.value = '';
                    applyFilter();
                    searchInput.focus();
                });
            }
        });
    };

    const initForms = () => {
        document.querySelectorAll('[data-bn-form]').forEach((form) => {
            if (!(form instanceof HTMLFormElement)) return;
            form.addEventListener('submit', async (event) => {
                const action = form.getAttribute('action') || '';
                if (!action || action === '#') {
                    event.preventDefault();
                    const status = form.querySelector('[data-bn-form-status]');
                    if (status instanceof HTMLElement) {
                        status.textContent = form.dataset.successMessage || 'Thank you! Your message has been received.';
                        status.hidden = false;
                    }
                    form.reset();
                }
            });
        });
    };

    const initModals = () => {
        document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
            trigger.addEventListener('click', () => {
                const id = trigger.getAttribute('data-modal-open');
                if (!id) return;
                const dialog = document.getElementById(id);
                if (dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function') {
                    dialog.showModal();
                }
            });
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        initHeader();
        initCarousels();
        initPortfolios();
        initForms();
        initModals();
    });
})();
