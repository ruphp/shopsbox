(() => {
    'use strict';
    const form = document.querySelector('[data-launch-publication]');
    if (!form) return;
    form.dataset.ready = 'true';
    let saving = false;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || !form.reportValidity()) return;
        saving = true;
        const button = form.querySelector('button[type="submit"]');
        const error = form.querySelector('[data-launch-error]');
        button.disabled = true;
        error.hidden = true;
        const tab = window.open('about:blank', '_blank');
        if (tab) tab.opener = null;
        try {
            const response = await fetch(form.action, {method:'POST', credentials:'same-origin', headers:{Accept:'application/json'}, body:new FormData(form)});
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Не удалось опубликовать магазин.');
            const url = new URL(result.url);
            if (url.protocol !== 'https:' || !/^[a-z0-9-]+\.shopsbox\.ru$/.test(url.hostname)) throw new Error('Проверьте адрес опубликованного магазина в кабинете.');
            if (tab) tab.location.href = url.href;
            window.location.assign('/owner');
        } catch (failure) {
            if (tab) tab.close();
            error.textContent = failure.message || 'Проверьте состояние публикации и повторите попытку.';
            error.hidden = false;
        } finally {
            saving = false;
            button.disabled = false;
        }
    });
})();
