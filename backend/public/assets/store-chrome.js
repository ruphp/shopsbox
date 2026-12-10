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
        const placeMobileModules = (restore = false) => {
            const inDrawer = !restore && matchMedia('(max-width: 900px)').matches && ['compact', 'minimal'].includes(header.dataset.mobileLayout);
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
        const profiles = JSON.parse(header.dataset.headerPositions || '{}');
        let applyPositions = () => false;
        if (header.dataset.headerPositions) {
            const create = (tag, cls) => { const node = document.createElement(tag); node.className = cls; return node; };
            const grid = create('div', 'chrome-position-grid');
            const docks = {};
            for (const slot of ['logo', 'navbar', 'header', 'split']) {
                const node = create('div', 'chrome-position');
                node.dataset.chromePosition = slot;
                docks[slot] = node;
                grid.append(node);
            }
            const inlineMenu = create('nav', 'chrome-position-links');
            inlineMenu.setAttribute('aria-label', menu.getAttribute('aria-label'));
            const splitMenu = create('nav', 'chrome-position-links');
            splitMenu.setAttribute('aria-label', 'Продолжение навигации витрины');
            const links = [...menu.querySelectorAll(':scope > a')];
            links.forEach(link => { link.dataset.positionMenuLink = ''; });
            const contacts = row.querySelector('.chrome-header-contacts');
            const tools = row.querySelector('.chrome-header-tools');
            const search = row.querySelector('.chrome-header-search');
            const cart = row.querySelector('[data-header-cart]');
            const account = row.querySelector('[data-buyer-header]');
            const favorites = row.querySelector('[data-favorites-link]');
            const storage = header.querySelector('[data-header-position-storage]');
            const positions = [...storage.querySelectorAll('[data-position-surface]')];
            const searchPopup = create('details', 'chrome-position-search-popup');
            const searchButton = create('summary', 'chrome-position-search-toggle');
            searchButton.setAttribute('aria-label', 'Открыть поиск');
            searchButton.append(create('span', 'chrome-search-icon'));
            searchPopup.append(searchButton);
            const toggleLabel = create('b', 'chrome-position-toggle-label'); toggleLabel.textContent = 'Меню';
            const legacyClass = [...header.classList].find(value => /^chrome-(inline|stacked|centered|search|drawer)$/.test(value));
            const originals = [brand, contacts, tools, search, toggle, cart, account, favorites].filter(Boolean).map(node => {
                const anchor = document.createComment('header-position');
                node.before(anchor);
                return { node, anchor };
            });
            const hasVisibleBlock = position => !!position?.querySelector('.layout-element:not([data-layout-empty="1"]), .layout-section.has-section-background, .layout-column.has-column-background');
            let active, fitGridMenu, lastY = window.scrollY;
            const onScroll = () => {
                const y = window.scrollY;
                if (active?.behavior === 'scroll-up' && (Math.abs(y - lastY) > 3 || y < 24)) header.classList.toggle('position-scroll-hidden', y > header.offsetHeight && y > lastY && !header.classList.contains('is-menu-open') && !header.matches(':focus-within'));
                lastY = y;
                header.classList.toggle('position-overlaid', !!active?.overlay && header.hasAttribute('data-header-home') && y < 24);
            };
            window.addEventListener('scroll', onScroll, {passive:true});
            searchPopup.addEventListener('toggle', () => { if (searchPopup.open) search?.querySelector('input')?.focus(); });
            document.addEventListener('pointerdown', event => { if (!searchPopup.contains(event.target)) searchPopup.open = false; });
            searchPopup.addEventListener('keydown', event => { if (event.key === 'Escape' && searchPopup.open) { searchPopup.open = false; searchButton.focus(); event.stopPropagation(); } });
            applyPositions = () => {
                const mobile = innerWidth < Number(profiles.mobile?.switch_at ?? 901);
                const next = mobile ? profiles.mobile : profiles.desktop;
                if (next !== active) {
                    fitGridMenu = null;
                    if (active) {
                        close();
                        originals.forEach(({node,anchor}) => anchor.after(node));
                        links.forEach(link => menu.insertBefore(link, drawerTools));
                        positions.forEach(position => storage.append(position));
                        menu.querySelector('.chrome-dialog-spacer')?.remove();
                        grid.querySelectorAll('.chrome-position').forEach(slot => slot.replaceChildren());
                        searchPopup.open = false; searchPopup.remove(); toggleLabel.remove(); grid.remove();
                        brand.hidden = false;
                        toggle.hidden = false;
                        if (search) search.hidden = search.dataset.legacySearch !== '1';
                        if (contacts) contacts.hidden = false;
                        if (tools) tools.hidden = false;
                    }
                    active = next;
                    header.classList.toggle('chrome-positioned', !!active);
                    if (legacyClass) header.classList.toggle(legacyClass, !active);
                    header.classList.remove('position-scroll-hidden','position-overlaid');
                    row.style.maxWidth = '';
                    ['positionedScheme','positionedBehavior','positionedDialog','positionedNavbarStyle','positionedDevice','positionedDialogAlign','positionedDialogCenter','positionedEmpty'].forEach(key => delete header.dataset[key]);
                    if (active) {
                        placeMobileModules(true);
                        close();
                        header.dataset.positionedScheme = active.scheme;
                        header.dataset.positionedBehavior = active.behavior;
                        header.dataset.positionedDialog = active.dialog;
                        header.dataset.positionedNavbarStyle = active.navbar_style;
                        header.dataset.positionedDevice = mobile ? 'mobile' : 'desktop';
                        header.dataset.positionedDialogAlign = active.dialog_align;
                        header.dataset.positionedDialogCenter = String(active.dialog_center);
                        const builder = active.scheme === 'grid';
                        grid.classList.toggle('chrome-header-grid', builder);
                        if (active.width !== 'inherit') row.style.maxWidth = active.width === 'full' ? 'none' : active.width + 'px';
                        row.prepend(grid);
                        const mounted = {};
                        const dialogBlocks = [];
                        for (const position of positions) {
                            const surface = position.dataset.positionSurface;
                            if (!surface.startsWith('header-' + header.dataset.positionedDevice + '-')) continue;
                            const slot = surface.split('-').at(-1);
                            (slot === 'dialog' ? menu : slot === 'grid' ? grid : docks[slot]).append(position);
                            position.querySelectorAll('[data-chrome-module-target]').forEach(target => {
                                mounted[target.dataset.chromeModuleTarget] = {node:target,slot};
                            });
                            if (slot === 'dialog') dialogBlocks.push(position);
                        }
                        const place = (node, slot, target, first = false) => {
                            if (!node) return;
                            node.hidden = slot === 'off';
                            if (target) target.append(node);
                            else if (slot === 'dialog') {
                                if (first) menu.querySelector('.chrome-menu-close').after(node);
                                else menu.append(node);
                                dialogBlocks.push(node);
                            }
                            else if (docks[slot]) docks[slot][first ? 'prepend' : 'append'](node);
                        };
                        if (mounted.header_logo) place(brand, mounted.header_logo.slot, mounted.header_logo.node);
                        else place(brand, builder ? 'off' : 'logo', null, true);
                        if (!builder && active.menu === 'dialog' && !mounted.header_menu) {
                            links.forEach(link => menu.insertBefore(link, drawerTools));
                        }
                        else if (links.length) {
                            if (active.scheme.startsWith('stacked-split') && active.menu === 'navbar' && !mounted.header_menu && links.length > 1) {
                                const splitAt = Math.ceil(links.length / 2);
                                inlineMenu.replaceChildren(...links.slice(0, splitAt));
                                splitMenu.replaceChildren(...links.slice(splitAt));
                                place(splitMenu, 'split');
                            } else inlineMenu.replaceChildren(...links);
                            if (builder && !mounted.header_menu) inlineMenu.remove();
                            else place(inlineMenu, mounted.header_menu?.slot ?? active.menu, mounted.header_menu?.node);
                        }
                        for (const [type,node] of [['header_cart',cart],['header_account',account],['header_favorites',favorites]]) {
                            const target = mounted[type];
                            if (target) place(node, target.slot, target.node);
                        }
                        if (contacts) place(contacts, builder || mobile && header.dataset.mobileShowContacts === '0' ? 'off' : active.contacts);
                        if (tools) place(tools, !builder && tools.querySelector('[data-header-cart],[data-buyer-header],[data-favorites-link]') ? active.tools : 'off');
                        if (search) {
                            const slot = mounted.header_search?.slot ?? (builder ? 'off' : active.search.replace(/-start$/, ''));
                            const target = mounted.header_search?.node;
                            const first = !target && active.search.endsWith('-start');
                            if (active.search_view === 'icon' && ['logo','navbar','header','grid'].includes(slot)) {
                                search.hidden = false;
                                searchPopup.append(search);
                                place(searchPopup, slot, target, first);
                            } else place(search, slot, target, first);
                        }
                        const modules = {header_logo:brand,header_menu:links[0],header_search:search,header_cart:cart,header_account:account,header_favorites:favorites};
                        Object.entries(mounted).forEach(([type, target]) => {
                            target.node.closest('[data-layout-element]').dataset.layoutEmpty = modules[type] ? '0' : '1';
                        });
                        const explicitDialog = dialogBlocks.some(node => node.matches('[data-position-surface]') ? hasVisibleBlock(node) : !node.hidden);
                        const hasDialog = (!builder && active.menu === 'dialog' && !mounted.header_menu && links.length > 0) || explicitDialog;
                        const push = Number(active.dialog_push);
                        const blocks = [...menu.children].filter(node => node.matches('[data-position-menu-link]') || dialogBlocks.includes(node) && (node.matches('[data-position-surface]') ? hasVisibleBlock(node) : !node.hidden));
                        if (push > 0 && push < blocks.length) blocks[push].before(create('div', 'chrome-dialog-spacer'));
                        header.classList.toggle('has-no-store-menu', !hasDialog);
                        header.classList.toggle('is-collapsed-menu', hasDialog);
                        if (mounted.header_toggle) {
                            place(toggle, hasDialog ? 'grid' : 'off', mounted.header_toggle.node);
                            mounted.header_toggle.node.closest('[data-layout-element]').dataset.layoutEmpty = hasDialog ? '0' : '1';
                        } else if (hasDialog && builder) {
                            place(toggle, 'grid', grid);
                        } else if (hasDialog) place(toggle, active.toggle.replace(/-start$/, ''), null, active.toggle.endsWith('-start'));
                        if (builder && !hasDialog && !hasVisibleBlock(grid)) header.dataset.positionedEmpty = 'true';
                        if (builder && mounted.header_menu?.slot === 'grid' && links.length) {
                            const target = mounted.header_menu.node;
                            let collapsed;
                            fitGridMenu = () => {
                                const available = target.clientWidth;
                                if (!available) return;
                                const measure = inlineMenu.cloneNode(true);
                                measure.classList.add('chrome-header-menu-measure');
                                measure.inert = true;
                                target.append(measure);
                                const narrow = mobile || measure.getBoundingClientRect().width > available + 1;
                                measure.remove();
                                if (collapsed === narrow) return;
                                if (collapsed !== undefined) close();
                                collapsed = narrow;
                                if (narrow) drawerTools.after(inlineMenu);
                                else target.prepend(inlineMenu);

                                const showDialog = hasDialog || narrow;
                                const toggleTarget = mounted.header_toggle?.node ?? (narrow ? target : grid);
                                place(toggle, showDialog ? 'grid' : 'off', toggleTarget);
                                if (mounted.header_toggle) mounted.header_toggle.node.closest('[data-layout-element]').dataset.layoutEmpty = showDialog ? '0' : '1';
                                header.classList.toggle('has-no-store-menu', !showDialog);
                                header.classList.toggle('is-collapsed-menu', showDialog);
                                if (showDialog && storage.dataset.headerEditor === 'header-' + header.dataset.positionedDevice + '-dialog') {
                                    header.classList.add('is-menu-open');
                                    toggle.setAttribute('aria-expanded', 'true');
                                    toggle.setAttribute('aria-label', 'Закрыть меню');
                                }
                            };
                        }
                        if (active.toggle_label) toggle.append(toggleLabel);
                        if (active.scheme === 'stacked-center-c') {
                            const tail = [...docks.header.children].filter(node => !node.hidden);
                            tail.slice(Math.ceil(tail.length / 2)).forEach(node => docks.split.append(node));
                        }
                        if (hasDialog && storage.dataset.headerEditor === 'header-' + header.dataset.positionedDevice + '-dialog') {
                            header.classList.add('is-menu-open');
                            toggle.setAttribute('aria-expanded', 'true');
                            toggle.setAttribute('aria-label', 'Закрыть меню');
                        }
                        onScroll();
                    }
                }
                if (active) {
                    fitGridMenu?.();
                    header.style.setProperty('--positioned-header-height', header.offsetHeight + 'px');
                }
                return !!active;
            };
        }
        const fit = () => {
            queued = false;
            if (applyPositions()) return;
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
