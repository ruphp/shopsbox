(() => {
    const config = document.querySelector('[data-owner-help-config]');
    if (!config || window.top !== window.self) return;
    const path = config.dataset.helpPath;
    const key = Number(config.dataset.helpKey);
    const accountHistory = config.dataset.helpHistory === 'account';
    let allowed;
    try { allowed = JSON.parse(config.dataset.helpPaths); } catch { return; }
    if (!Number.isSafeInteger(key) || key < 1 || !Array.isArray(allowed) || !allowed.includes(path)) return;
    const notice = document.querySelector('[data-owner-help-notice]');
    const buttons = [...document.querySelectorAll('[data-owner-help-open]')];
    const owned = node => node?.closest?.('[data-sitewidget-help-root],[data-sitewidget-help-owned]');
    const ownedEvent = event => event.composedPath().some(node => node instanceof HTMLElement && (node.hasAttribute('data-sitewidget-help-root') || node.hasAttribute('data-sitewidget-help-owned')));
    const foreignModal = () => [...document.querySelectorAll('dialog[open],[aria-modal="true"]')].some(node => !owned(node));
    const canStart = () => {
        const editor = document.querySelector('[data-appearance-editor]');
        return !foreignModal() && (!editor || editor.dataset.helpScreen === 'home');
    };
    let instance = null;
    let opening = false;
    const stop = () => instance?.stop();
    const showError = () => {
        if (!notice) return;
        notice.querySelector('[data-owner-help-message]').textContent = 'Помощь временно недоступна. Попробуйте открыть её ещё раз.';
        notice.hidden = false;
    };
    document.querySelector('[data-owner-help-dismiss]')?.addEventListener('click', () => { notice.hidden = true; });
    buttons.forEach(button => button.addEventListener('click', async () => {
        if (opening) return;
        const shell = document.querySelector('[data-owner-shell]');
        if (shell?.classList.contains('is-menu-open')) shell.querySelector('[data-owner-menu-close]')?.click();
        if (foreignModal()) return;
        opening = true; buttons.forEach(node => { node.disabled = true; });
        if (notice) notice.hidden = true;
        try {
            if (!instance) {
                if (typeof window.SiteWidgetHelp?.create !== 'function') throw new Error('Help is not ready');
                if (accountHistory && (window.SiteWidgetHelp.capabilities?.accountHistory !== true || !config.dataset.helpCsrf)) throw new Error('Account history is not ready');
                instance = window.SiteWidgetHelp.create({ publicKey: key, pathname: path, allowedPaths: allowed, canStart, ...(accountHistory ? { accountHistory: { csrfToken: config.dataset.helpCsrf } } : {}) });
            }
            const tour = Number(button.dataset.ownerHelpTour);
            if (Number.isSafeInteger(tour) && tour > 0) {
                if (!await instance.startTour(tour)) await instance.open();
            } else await instance.open();
        } catch { showError(); }
        finally { opening = false; buttons.forEach(node => { node.disabled = false; }); }
    }));
    for (const name of ['click', 'input', 'change', 'submit']) document.addEventListener(name, event => {
        if (name === 'submit' && event.target.matches?.('[data-owner-logout]')) { instance?.destroy(); instance = null; return; }
        if (!ownedEvent(event) && !event.target.closest?.('[data-owner-help-open]')) stop();
    }, true);
    const editor = document.querySelector('[data-appearance-editor]');
    if (editor) {
        new MutationObserver(stop).observe(editor, { attributes: true, attributeFilter: ['data-help-screen'] });
        editor.addEventListener('appearance:dispose', stop);
    }
    window.addEventListener('pagehide', () => { instance?.destroy(); instance = null; });
    matchMedia('(max-width: 999px)').addEventListener('change', stop);
})();
