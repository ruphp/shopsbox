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
    const profileNode = document.querySelector('[data-owner-support-profile]');
    let supportProfile = null;
    try {
        const profile = JSON.parse(profileNode?.textContent || 'null');
        if (profile && /^[a-f0-9]{64}$/.test(profile.context) && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(profile.id) && typeof profile.email === 'string') {
            supportProfile = profile;
            window.SiteWidget.supportContext = profile.context;
        }
    } catch (_) { /* An invalid private bootstrap must never activate an unscoped question. */ }
    const buttons = document.querySelectorAll('[data-owner-help-open]');
    const publication = document.querySelector('[data-publication-support-activation]');
    const introId = Number(document.currentScript?.dataset.ownerIntroTour || [...buttons].find(button => button.dataset.ownerHelpTour)?.dataset.ownerHelpTour);
    const intro = document.querySelector('[data-owner-overview-intro]');
    const launch = document.querySelector('[data-owner-launch-tour]');
    const launchId = Number(document.currentScript?.dataset.ownerLaunchTour || launch?.dataset.ownerLaunchTour);
    let introHookInstalled = false;
    let supportHookInstalled = false;
    let introAttempted = false;
    let launchAttempted = false;
    let publicationSettled = !publication;
    let scriptLoaded = false;
    let widgetReady = false;
    let supportProfileApplied = !profileNode;
    let supportProfileApplying = false;
    const applySupportProfile = () => {
        const api = window.SiteWidget.api;
        if (supportProfileApplied || supportProfileApplying || !scriptLoaded || !supportProfile || api?.capabilities?.supportContextUser !== true || typeof api.setSupportContext !== 'function' || typeof api.update !== 'function') return;
        supportProfileApplying = true;
        try {
            api.setSupportContext(supportProfile.context, {
                id: supportProfile.id,
                role: null,
                name: typeof supportProfile.name === 'string' ? supportProfile.name : null,
                email: supportProfile.email,
                phone: typeof supportProfile.phone === 'string' ? supportProfile.phone : null
            });
            api.update();
            supportProfileApplied = true;
        } catch (_) { /* Failed identity preparation must not send an anonymous automatic question. */ }
        finally { supportProfileApplying = false; }
    };
    const activateIntro = async () => {
        const api = window.SiteWidget.api;
        if (!supportProfileApplied || !intro || introAttempted || !publicationSettled || !api?.capabilities?.beforeStep || !api?.capabilities?.onboardingInvitation || typeof api.on !== 'function' || typeof api.getTooltipById !== 'function') return;
        if (!Number.isSafeInteger(introId) || introId < 1 || Number(intro.dataset.ownerOverviewIntro) !== introId || intro.dataset.introUrl !== '/owner/overview-intro/claim') return;
        introAttempted = true;
        try {
            const response = await fetch(intro.dataset.introUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams({_token: intro.dataset.introToken})});
            if (response.ok && (await response.json()).claimed === true) api.getTooltipById(introId, {trigger: 'automatic'});
        } catch (_) { /* A later page visit can retry if the claim never reached the server. */ }
    };
    const activateLaunch = async () => {
        const api = window.SiteWidget.api;
        if (!supportProfileApplied || !launch || launchAttempted || intro || publication || !api?.capabilities?.beforeStep || typeof api.on !== 'function' || typeof api.getTooltipById !== 'function') return;
        if (!Number.isSafeInteger(launchId) || launchId < 1 || launch.dataset.launchClaimUrl !== '/owner/launch-tour/claim' || !launch.dataset.launchClaimToken || !/^[a-f0-9]{64}$/.test(launch.dataset.ownerLaunchContext || '')) return;
        launchAttempted = true;
        try {
            const response = await fetch(launch.dataset.launchClaimUrl, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:new URLSearchParams({_token:launch.dataset.launchClaimToken})});
            if (response.ok && (await response.json()).claimed === true) api.getTooltipById(launchId, {trigger:'automatic'});
        } catch (_) { /* Native launch remains available if the optional guide cannot start. */ }
    };
    let publicationActivated = false;
    const activatePublication = () => {
        if (!publication || publicationActivated) return;
        const id = Number(publication.dataset.supportEntryId);
        const activation = publication.dataset.publicationSupportActivation;
        const api = window.SiteWidget.api;
        if (!supportProfileApplied) return;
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
    const onWidgetReady = () => {
        const api = window.SiteWidget.api;
        if (!introHookInstalled && ((Number.isSafeInteger(introId) && introId > 0) || (Number.isSafeInteger(launchId) && launchId > 0)) && api?.capabilities?.beforeStep && typeof api.on === 'function') {
            api.on('beforeStep', ({tourId, selector, signal}) => {
                if (tourId !== introId && tourId !== launchId) return;
                return window.ShopsBoxOwnerNavigation?.prepareTourTarget(selector, signal) ?? false;
            });
            introHookInstalled = true;
        }
        if (!supportHookInstalled && intro && publication && api?.capabilities?.supportEntryPointSent && typeof api.on === 'function') {
            api.on('supportEntryPointSent', ({entryPointId}) => {
                if (!publicationActivated || entryPointId !== Number(publication.dataset.supportEntryId)) return;
                publicationSettled = true;
                if (typeof api.close === 'function') api.close();
                activateIntro();
            });
            supportHookInstalled = true;
        }
        buttons.forEach(button => { button.disabled = !supportProfileApplied || ((button.hasAttribute('data-owner-navigation-tour') || button.hasAttribute('data-owner-launch-tour')) && !api?.capabilities?.beforeStep); });
        activatePublication();
        activateIntro();
        activateLaunch();
    };
    document.addEventListener('smartiusready', () => {
        widgetReady = true;
        applySupportProfile();
        onWidgetReady();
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
    script.src = 'https://sitewidget.ru/static/lib.js?v=support-user-d51140479ee7';
    script.referrerPolicy = 'no-referrer';
    script.addEventListener('load', () => {
        scriptLoaded = true;
        applySupportProfile();
        if (widgetReady) onWidgetReady();
    });
    document.head.appendChild(script);
})();
