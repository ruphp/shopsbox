(() => {
    'use strict';
    document.querySelectorAll('[data-media-folder-strip]').forEach(strip => {
        const links = strip.querySelector('nav');
        const toggle = strip.querySelector('[data-media-folder-toggle]');
        const active = links.querySelector('[aria-current="page"]');
        if (active && Array.from(links.children).indexOf(active) > 2) links.insertBefore(active, links.children[2]);
        const measure = () => {
            strip.classList.remove('is-collapsible');
            toggle.hidden = true;
            const overflow = links.getBoundingClientRect().height > 36;
            toggle.hidden = !overflow;
            strip.classList.toggle('is-collapsible', overflow);
        };
        toggle.addEventListener('click', () => {
            const expanded = strip.classList.toggle('is-expanded');
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.title = toggle.ariaLabel = expanded ? 'Свернуть папки' : 'Развернуть все папки';
        });
        new ResizeObserver(measure).observe(strip.parentElement);
        measure();
    });
})();
