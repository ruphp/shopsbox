(() => {
    document.querySelector('[data-start-theme]')?.addEventListener('change', event => event.target.form.requestSubmit());
})();
