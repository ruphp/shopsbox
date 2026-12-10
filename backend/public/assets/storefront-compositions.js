(() => {
    const categories = document.querySelector('[data-home-categories]');
    if (!categories) return;
    const desktop = matchMedia('(min-width: 1001px)');
    const fit = () => { categories.open = desktop.matches; };
    desktop.addEventListener('change', fit);
    fit();
})();
