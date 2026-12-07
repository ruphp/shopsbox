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
    const publication = document.querySelector('[data-publication-support-activation]');
    const introId = Number(document.currentScript?.dataset.ownerIntroTour || [...buttons].find(button => button.dataset.ownerHelpTour)?.dataset.ownerHelpTour);
    let introHookInstalled = false;
    let publicationActivated = false;
    const activatePublication = () => {
        if (!publication || publicationActivated) return;
        const id = Number(publication.dataset.supportEntryId);
        const activation = publication.dataset.publicationSupportActivation;
        const api = window.SiteWidget.api;
        if (!/^[a-f0-9]{32}$/.test(activation || '') || !Number.isSafeInteger(id) || id < 1 || typeof api?.openSupportEntryPoint !== 'function') return;
        const key = 'shopsbox:publication-support:' + activation;
        try {
            if (sessionStorage.getItem(key)) return;
            sessionStorage.setItem(key, '1');
        } catch (_) { /* The one-time server marker and in-memory guard still prevent page replay. */ }
        publicationActivated = true;
        api.openSupportEntryPoint(id);
    };
    buttons.forEach(button => { button.disabled = true; });
    document.addEventListener('smartiusready', () => {
        const api = window.SiteWidget.api;
        if (!introHookInstalled && Number.isSafeInteger(introId) && introId > 0 && api?.capabilities?.beforeStep && typeof api.on === 'function') {
            api.on('beforeStep', ({tourId, selector, signal}) => {
                if (tourId !== introId) return;
                return window.ShopsBoxOwnerNavigation?.prepareTourTarget(selector, signal) ?? false;
            });
            introHookInstalled = true;
        }
        buttons.forEach(button => { button.disabled = button.hasAttribute('data-owner-navigation-tour') && !api?.capabilities?.beforeStep; });
        activatePublication();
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
