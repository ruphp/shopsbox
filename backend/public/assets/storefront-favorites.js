(() => {
    'use strict';
    const link = document.querySelector('[data-favorites-link]:not([aria-disabled])');
    if (!link) return;
    const endpoint = link.href, pending = new Set();
    let ids = null, version = 0, timer;
    const status = document.querySelector('[data-favorites-status]');
    function announce(message) {
        if (!status) return;
        clearTimeout(timer); status.textContent = message;
        const banner = document.querySelector('[data-store-cookie-banner].is-visible');
        status.style.bottom = Math.max(20, banner ? innerHeight - banner.getBoundingClientRect().top + 12 : 20) + 'px';
        timer = setTimeout(() => { status.textContent = ''; }, 4500);
    }
    function render() {
        if (ids) document.querySelectorAll('[data-favorites-count]').forEach(node => { node.textContent = String(ids.size); });
        document.querySelectorAll('[data-favorite-form]').forEach(form => {
            const button = form.querySelector('button');
            button.disabled = pending.size > 0;
            button.setAttribute('aria-busy', String(pending.has(form.dataset.productId)));
            if (!ids) return;
            const selected = ids.has(form.dataset.productId);
            form.elements.action.value = selected ? 'remove' : 'add';
            button.setAttribute('aria-pressed', String(selected));
            button.setAttribute('aria-label', selected ? 'Убрать из избранного' : 'В избранное');
            button.title = button.getAttribute('aria-label');
            button.setAttribute('aria-busy', String(pending.has(form.dataset.productId)));
        });
    }
    async function sync() {
        const generation = version;
        const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(endpoint, {headers: {'X-ShopsBox-Favorites': '1'}, credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal});
            if (!response.ok) return;
            const result = await response.json();
            if (generation !== version || pending.size || !Array.isArray(result.ids)) return;
            ids = new Set(result.ids); render();
        } catch { /* Native forms remain available when the initial refresh fails. */ }
        finally { clearTimeout(timeout); }
    }
    document.addEventListener('submit', async event => {
        const form = event.target.closest('[data-favorite-form]');
        if (!form) return;
        event.preventDefault();
        const id = form.dataset.productId;
        if (pending.size) return;
        pending.add(id); version++; render();
        const button = form.querySelector('button'); button.setAttribute('aria-busy', 'true');
        const action = form.elements.action.value;
        const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form), headers: {'X-ShopsBox-Favorites': '1'}, credentials: 'same-origin', redirect: 'error', signal: controller.signal});
            const result = await response.json();
            if (!response.ok || !Array.isArray(result.ids)) throw new Error(result.error || 'Не удалось сохранить выбор. Попробуйте ещё раз.');
            ids = new Set(result.ids);
            if (action === 'remove' && document.querySelector('[data-favorites-page]')) {
                const card = form.closest('.product-card');
                const next = card?.nextElementSibling?.querySelector('[data-favorite-form] button') || document.querySelector('.favorites-page h1');
                card?.remove();
                if (next) { if (!next.matches('button')) next.tabIndex = -1; next.focus(); }
                const empty = document.querySelector('[data-favorites-empty]');
                if (empty) empty.hidden = Boolean(document.querySelector('.favorites-page .product-card'));
            }
            announce(action === 'add' ? 'Добавлено в избранное' : 'Удалено из избранного');
        } catch (error) { announce(error instanceof SyntaxError || error instanceof TypeError || error.name === 'AbortError' ? 'Не удалось сохранить выбор. Попробуйте ещё раз.' : error.message); }
        finally { clearTimeout(timeout); pending.delete(id); version++; button.setAttribute('aria-busy', 'false'); render(); }
    });
    document.addEventListener('shopsbox:catalog-updated', render);
    window.addEventListener('pageshow', sync);
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !pending.size) sync(); });
})();
