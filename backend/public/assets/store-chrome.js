(() => {
    document.querySelectorAll('[data-buyer-header]').forEach(menu => {
        const fit = () => {
            if (!menu.open) return;
            const popup = menu.querySelector('.buyer-header-menu'); popup.style.transform = '';
            const box = popup.getBoundingClientRect();
            const shift = box.left < 16 ? 16 - box.left : box.right > innerWidth - 16 ? innerWidth - 16 - box.right : 0;
            popup.style.transform = 'translateX(' + shift + 'px)';
        };
        menu.addEventListener('toggle', () => requestAnimationFrame(fit));
        window.addEventListener('resize', fit);
        document.addEventListener('click', event => { if (!menu.contains(event.target)) menu.open = false; });
        menu.addEventListener('keydown', event => { if (event.key === 'Escape') { menu.open = false; menu.querySelector('summary').focus(); event.stopPropagation(); } });
    });
    document.querySelectorAll('[data-storefront-chrome]').forEach(header => {
        const row = header.querySelector('.storefront-header-row');
        const menu = header.querySelector('[data-responsive-menu]');
        const toggle = header.querySelector('[data-responsive-menu-toggle]');
        const brand = header.querySelector('.brand');
        if (!menu || !toggle) return;
        const backdrop = header.querySelector('[data-chrome-backdrop]');
        const drawerTools = menu.querySelector('[data-mobile-header-tools]');
        const movable = drawerTools ? [header.querySelector('[data-buyer-header]'), header.querySelector('.favorite-header'), row.querySelector('.chrome-header-contacts')].filter(Boolean).map(node => {
            const anchor = document.createComment('header-module');
            node.before(anchor);
            return { node, anchor };
        }) : [];
        const placeMobileModules = () => {
            const inDrawer = matchMedia('(max-width: 900px)').matches && ['compact', 'minimal'].includes(header.dataset.mobileLayout);
            movable.forEach(({ node, anchor }) => {
                const target = inDrawer ? (node.classList.contains('chrome-header-contacts') ? menu : drawerTools) : anchor.parentNode;
                if (node.parentNode === target) return;
                if (node.matches('details')) node.open = false;
                if (inDrawer) {
                    if (target === menu) menu.insertBefore(node, drawerTools);
                    else target.append(node);
                } else anchor.after(node);
            });
        };
        header.querySelectorAll('button[aria-label], summary[aria-label], a[aria-label]').forEach(control => {
            if (!control.title) control.title = control.getAttribute('aria-label');
        });
        let queued = false;
        const close = () => { header.classList.remove('is-menu-open'); toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', 'Открыть меню'); document.documentElement.classList.remove('has-store-menu-open'); };
        const fit = () => {
            queued = false;
            placeMobileModules();
            const measure = menu.cloneNode(true); measure.removeAttribute('id'); measure.classList.add('chrome-measure-menu'); measure.inert = true; measure.setAttribute('aria-hidden', 'true');
            row.append(measure);
            const needed = measure.getBoundingClientRect().width;
            measure.remove();
            const modules = [...row.querySelectorAll(':scope > .chrome-header-contacts,:scope > .chrome-header-tools')];
            const modulesWidth = modules.reduce((sum, module) => {
                if (!module.classList.contains('chrome-header-contacts')) return sum + module.getBoundingClientRect().width;
                const copy = module.cloneNode(true); copy.classList.add('chrome-measure-contacts'); copy.inert = true; copy.setAttribute('aria-hidden', 'true'); row.append(copy);
                const width = copy.getBoundingClientRect().width; copy.remove(); return sum + width;
            }, 0);
            const lowerMenu = header.classList.contains('chrome-centered') || header.classList.contains('chrome-search');
            const searchContacts = header.classList.contains('chrome-search') ? row.querySelector('.chrome-header-contacts') : null;
            const available = lowerMenu ? row.clientWidth - (searchContacts && innerWidth > 900 ? searchContacts.getBoundingClientRect().width + 24 : 0) : row.clientWidth - (header.classList.contains('chrome-stacked') ? 0 : Math.min(brand.getBoundingClientRect().width, 500) + modulesWidth + 24 * (modules.length + 1));
            const hasLinks = !!menu.querySelector(':scope > a, [data-mobile-header-tools] > details, [data-mobile-header-tools] > a') || header.dataset.mobileShowContacts !== '0' && !!menu.querySelector(':scope > .chrome-header-contacts a');
            header.classList.toggle('has-no-store-menu', !hasLinks);
            const collapsed = window.matchMedia('(max-width: 900px)').matches || hasLinks && (header.classList.contains('chrome-drawer') || needed > available || header.classList.contains('is-menu-open'));
            header.classList.toggle('is-collapsed-menu', collapsed);
            if (!collapsed) close();
        };
        const schedule = () => { if (!queued) { queued = true; requestAnimationFrame(fit); } };
        new ResizeObserver(schedule).observe(row);
        brand.querySelectorAll('img').forEach(img => img.addEventListener('load', schedule));
        window.addEventListener('resize', schedule);
        document.fonts?.ready.then(schedule);
        backdrop.addEventListener('click', close);
        header.querySelector('.chrome-menu-close').addEventListener('click', close);
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && header.classList.contains('is-menu-open')) close();
        });
        let wasOpen = false;
        new MutationObserver(() => {
            const open = header.classList.contains('is-menu-open') && header.classList.contains('is-collapsed-menu');
            toggle.title = open ? 'Закрыть меню' : 'Открыть меню';
            document.documentElement.classList.toggle('has-store-menu-open', open);
            if (open && !wasOpen) {
                header.querySelector('[data-header-cart]')?.removeAttribute('open');
                header.querySelector('.chrome-menu-close').focus();
            }
            if (!open && wasOpen && (menu.contains(document.activeElement) || document.activeElement === backdrop)) (header.classList.contains('is-collapsed-menu') ? toggle : menu.querySelector('a'))?.focus();
            wasOpen = open;
        }).observe(header, { attributes: true, attributeFilter: ['class'] });
        menu.addEventListener('keydown', event => {
            if (event.key !== 'Tab' || !header.classList.contains('is-collapsed-menu')) return;
            const items = [...menu.querySelectorAll('a[href],button:not(:disabled),summary,input:not(:disabled),select:not(:disabled),textarea:not(:disabled)')].filter(item => item.getClientRects().length && item.getAttribute('aria-disabled') !== 'true' && item.getAttribute('tabindex') !== '-1');
            if (event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1)?.focus(); }
            if (!event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0]?.focus(); }
        });
        fit();
    });
})();
