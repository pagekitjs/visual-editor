(() => {
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        document
            .querySelectorAll(
                'details[open].yp-menu__dropdown, details[open].yp-menu__drawer',
            )
            .forEach((el) => {
                el.removeAttribute('open');
                const summary = el.querySelector('summary');
                if (summary instanceof HTMLElement) summary.focus();
            });
    });

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Node)) return;
        document
            .querySelectorAll('details[open].yp-menu__dropdown')
            .forEach((el) => {
                if (!el.contains(target)) el.removeAttribute('open');
            });
    });
})();
