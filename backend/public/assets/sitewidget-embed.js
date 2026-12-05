(() => {
    if (window.top !== window.self) return;

    window.SiteWidget = {
        apiUrl: 'https://sitewidget.ru/api',
        staticUrl: 'https://sitewidget.ru/static',
        customUrl: 'https://sitewidget.ru/custom',
        supportWsUrl: 'wss://sitewidget.ru/ws-support',
        publicKey: 14,
        _user: {id: null, role: null, name: null, email: null}
    };
    const buttons = document.querySelectorAll('[data-owner-help-open]');
    buttons.forEach(button => { button.disabled = true; });
    document.addEventListener('smartiusready', () => {
        buttons.forEach(button => { button.disabled = false; });
    });
    buttons.forEach(button => button.addEventListener('click', () => {
        const api = window.SiteWidget.api;
        if (!api) return;
        const tour = Number(button.dataset.ownerHelpTour);
        if (Number.isSafeInteger(tour) && tour > 0 && typeof api.getTooltipById === 'function') {
            api.getTooltipById(tour);
        } else if (typeof api.open === 'function') api.open();
    }));

    const script = document.createElement('script');
    script.src = 'https://sitewidget.ru/static/lib.js';
    script.referrerPolicy = 'no-referrer';
    document.head.appendChild(script);
})();
