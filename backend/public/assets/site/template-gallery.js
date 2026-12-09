(() => {
    'use strict';
    const root = document.querySelector('[data-template-gallery]');
    if (!root) return;
    const filter = root.querySelector('[data-template-theme]');
    const url = new URL(location.href);
    const cards = [...root.querySelectorAll('[data-template-card]')];
    const applyStyle = (card, updateUrl) => {
        const select = card.querySelector('[data-template-style]');
        const option = select.selectedOptions[0];
        const image = card.querySelector('[data-template-image]');
        image.src = option.dataset.preview;
        image.alt = `${card.querySelector('h2').textContent} - ${option.dataset.name}`;
        card.querySelectorAll('[data-template-demo]').forEach(link => { link.href = option.dataset.demo; });
        card.querySelector('[data-template-use]').href = option.dataset.use;
        if (updateUrl) {
            url.searchParams.set(`${card.dataset.templateCard}_style`, select.value);
            history.replaceState(null, '', url);
        }
    };
    const applyFilter = (updateUrl) => {
        let count = 0;
        let styles = 0;
        cards.forEach(card => {
            card.hidden = Boolean(filter.value && card.dataset.templateCard !== filter.value);
            if (!card.hidden) { count += 1; styles += card.querySelector('[data-template-style]').options.length; }
        });
        root.querySelector('[data-template-results]').textContent = `Тематик: ${count} · Стилей: ${styles}`;
        if (updateUrl) {
            if (filter.value) url.searchParams.set('theme', filter.value); else url.searchParams.delete('theme');
            history.replaceState(null, '', url);
        }
    };
    cards.forEach(card => {
        const select = card.querySelector('[data-template-style]');
        const desired = url.searchParams.get(`${card.dataset.templateCard}_style`);
        if ([...select.options].some(option => option.value === desired)) select.value = desired;
        applyStyle(card, false);
        select.addEventListener('change', () => applyStyle(card, true));
    });
    if ([...filter.options].some(option => option.value === url.searchParams.get('theme'))) filter.value = url.searchParams.get('theme');
    applyFilter(false);
    filter.addEventListener('change', () => applyFilter(true));
})();
