(() => {
    const shell = document.querySelector('[data-owner-shell]');
    if (!shell) return;
    if (shell.classList.contains('owner-shell-editor')) {
        if (document.querySelector('[data-store-start]')) window.ShopsBoxOwnerNavigation = Object.freeze({
            async prepareTourTarget(selector, signal) {
                if (signal?.aborted) return false;
                const target = document.querySelector(selector);
                if (!target || !target.getClientRects().length) return false;
                target.scrollIntoView({block:'center'});
                await new Promise(resolve=>requestAnimationFrame(resolve));
                return !signal?.aborted && target.isConnected;
            }
        });
        return;
    }
    const sidebar = shell.querySelector('[data-owner-sidebar]'), toggle = shell.querySelector('[data-owner-menu-toggle]'), close = shell.querySelector('[data-owner-menu-close]'), backdrop = shell.querySelector('[data-owner-menu-backdrop]');
    const background = [shell.querySelector('[data-owner-main]'), shell.querySelector('[data-owner-topbar]')], mobile = matchMedia('(max-width: 999px)');
    let open = false, overflow = null;
    shell.classList.add('is-enhanced');
    const helpNavigation = shell.querySelector('[data-owner-help-navigation]');
    const syncHelpNavigation = () => {
        helpNavigation.removeAttribute('data-help'); toggle.removeAttribute('data-help');
        (mobile.matches ? toggle : helpNavigation).dataset.help = 'overview.navigation';
    };
    const setOpen = (value, returnFocus = true) => {
        const wasOpen = open; open = value && mobile.matches;
        shell.classList.toggle('is-menu-open', open); toggle.setAttribute('aria-expanded', String(open)); backdrop.hidden = !open;
        sidebar.inert = mobile.matches && !open; background.forEach(node => { node.inert = open; });
        if (open) { sidebar.setAttribute('role', 'dialog'); sidebar.setAttribute('aria-modal', 'true'); if (overflow === null) overflow = document.body.style.overflow; document.body.style.overflow = 'hidden'; close.focus(); }
        else { sidebar.removeAttribute('role'); sidebar.removeAttribute('aria-modal'); if (overflow !== null) { document.body.style.overflow = overflow; overflow = null; } if (wasOpen && returnFocus && mobile.matches) toggle.focus(); }
    };
    window.ShopsBoxOwnerNavigation = Object.freeze({
        async prepareTourTarget(selector, signal) {
            if (signal?.aborted) return false;
            const target = document.querySelector(selector);
            if (!target) return false;
            setOpen(sidebar.contains(target), false);
            await new Promise(resolve => setTimeout(resolve, mobile.matches ? 250 : 0));
            if (signal?.aborted) return false;
            target.scrollIntoView({block: sidebar.contains(target) ? 'nearest' : 'center'});
            await new Promise(resolve => requestAnimationFrame(resolve));
            return !signal?.aborted && target.getClientRects().length > 0;
        }
    });
    toggle.addEventListener('click', () => setOpen(!open)); close.addEventListener('click', () => setOpen(false)); backdrop.addEventListener('click', () => setOpen(false));
    sidebar.addEventListener('click', event => { if (event.target.closest('a[href]')) setOpen(false, false); });
    document.addEventListener('keydown', event => {
        if (!open) return;
        if (event.key === 'Escape') { event.preventDefault(); setOpen(false); }
        if (event.key === 'Tab' && sidebar.contains(event.target)) {
            const controls = [...sidebar.querySelectorAll('a[href],button:not([disabled]),input:not([type=hidden])')].filter(node => node.getClientRects().length), first = controls[0], last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    mobile.addEventListener('change', () => { setOpen(false, false); syncHelpNavigation(); }); setOpen(false, false); syncHelpNavigation();
})();
