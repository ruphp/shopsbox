(() => {
    const select = document.querySelector('[data-start-theme]');
    if (!select) return;
    select.addEventListener('change', event => event.target.form.requestSubmit());
    select.dataset.ready = 'true';
})();
