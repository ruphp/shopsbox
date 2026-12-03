(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]'), restored = null) => {
        if (!editor) return;
        const api = window.ShopsBoxEditor;
        const screen = editor.querySelector('[data-navigation-screen]');
        const heading = editor.querySelector('[data-navigation-title]');
        const back = editor.querySelector('[data-navigation-back]');
        const breadcrumbs = editor.querySelector('[data-navigation-breadcrumbs]');
        const tabs = editor.querySelector('[data-navigation-node-tabs]');
        const surface = editor.querySelector('[data-preview-surface]');
        const product = editor.querySelector('[data-preview-product]');
        const resumeKey = 'shopsbox-editor-navigation:' + editor.dataset.storeId;
        if (!restored) try { const saved = JSON.parse(sessionStorage.getItem(resumeKey)); sessionStorage.removeItem(resumeKey); if (Array.isArray(saved?.stack) && saved.stack.length > 0 && saved.stack.length <= 16 && saved.stack[0].kind === 'home' && saved.stack.every(state => state && ['home', 'layout', 'style', 'pages', 'templates', 'menus', 'settings', 'tree', 'panel', 'node', 'merchant-page'].includes(state.kind))) { restored = saved.stack; if ([...product.options].some(option => option.value === saved.product)) product.value = saved.product; } } catch {}
        const labels = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', html: 'HTML', divider: 'Разделитель' };
        let stack = restored?.length ? restored : [{ kind: 'home', title: 'ShopsBox' }];
        let currentTab = 'content';
        let rendering = false;
        let activeBody = null;
        let sortables = [];
        const controller = new AbortController();
        const listen = (target, name, callback, options = {}) => target.addEventListener(name, callback, { ...options, signal: controller.signal });
        const element = (tag, className = '', text = '') => { const node = document.createElement(tag); node.className = className; node.textContent = text; return node; };
        const icon = name => { const img = element('img'); img.src = '/assets/editor-icons/' + name + '.svg'; img.alt = ''; return img; };
        const item = (title, action, image = 'chevron-right') => {
            const button = element('button', 'navigation-item'); button.type = 'button';
            button.append(element('span', '', title), icon(image)); button.addEventListener('click', action); return button;
        };
        const action = (name, label, callback) => { const button = element('button', 'icon-button'); button.type = 'button'; button.title = label; button.setAttribute('aria-label', label); button.append(icon(name)); button.addEventListener('click', callback); return button; };
        const documentState = () => { try { return JSON.parse(editor.querySelector('[data-layout-document]').value); } catch { return { sections: [] }; } };
        const panels = () => [...editor.querySelectorAll('.appearance-group')];
        const registerPanels = () => panels().forEach((panel, index) => { panel.dataset.navigationPanel ||= panel.dataset.configSection || 'settings-' + index; });
        const panelById = id => panels().find(panel => panel.dataset.navigationPanel === id || panel.dataset.configSection === id);
        const current = () => stack[stack.length - 1];
        const menuState = kind => ({ kind, title: { home: 'ShopsBox', layout: 'Макет', style: 'Стиль', pages: 'Страницы', templates: 'Шаблоны', menus: 'Меню', settings: 'Настройки' }[kind] });
        const treePath = value => [menuState('home'), menuState(value === 'home' ? 'pages' : 'templates'), { kind: 'tree', surface: value, title: { home: 'Главная', catalog: 'Каталог', product: 'Карточка товара' }[value] }];
        const goTo = next => {
            if (api.merchantPages?.active()) { api.merchantPages.leave(() => { stack = next; currentTab = 'content'; render(); heading.focus({ preventScroll: true }); }); return; }
            if (['tree', 'panel', 'node'].includes(current().kind) && !['tree', 'panel', 'node'].includes(next.at(-1).kind) && api.hasUncommittedAppearance?.()) { api.requestEditorExit(next); return; }
            stack = next; currentTab = 'content'; render(); heading.focus({ preventScroll: true });
        };
        const openMerchantPage = page => {
            const next = [menuState('home'), menuState('pages'), { kind: 'merchant-page', slug: page.slug, title: page.title }];
            if (api.hasUncommittedAppearance?.()) { api.requestEditorExit(next); return; }
            goTo(next);
        };
        const navigate = state => {
            if (JSON.stringify(current()) !== JSON.stringify(state)) stack.push(state);
            currentTab = state.kind === 'node' && ['row', 'column'].includes(state.nodeKind) ? 'settings' : 'content';
            render(); heading.focus({ preventScroll: true });
        };
        const highlight = (selector, scroll = false) => {
            const doc = editor.querySelector('[data-appearance-frame]').contentDocument;
            doc?.querySelectorAll('.navigation-highlight').forEach(node => node.classList.remove('navigation-highlight'));
            if (!selector) return;
            const nodes = doc?.querySelectorAll(selector) || [];
            nodes.forEach(node => node.classList.add('navigation-highlight'));
            if (scroll) nodes[0]?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        };
        const selectors = { header: '.storefront-header', footer: '.storefront-footer', catalog: '[data-catalog-component]', product: '[data-product-component]' };
        const nodeSelector = (kind, id) => `[data-layout-${kind === 'element' ? 'element' : kind}="${id}"]`;
        const openPanel = (panel, mode = '') => {
            if (!panel) return;
            const id = panel.dataset.configSection;
            if (mode === 'menu') stack = [menuState('home'), menuState('menus')];
            else if (['header', 'footer'].includes(id)) stack = [menuState('home'), menuState('layout')];
            else if (panel.dataset.editorPanel === 'style') stack = [menuState('home'), menuState('style')];
            else if (panel.dataset.editorPanel === 'seo' || id === 'contacts') stack = [menuState('home'), menuState('settings')];
            else stack = treePath(['catalog', 'product'].includes(id) ? id : 'home');
            navigate({ kind: 'panel', id: panel.dataset.navigationPanel, title: panel.querySelector('legend').textContent.trim(), mode });
        };
        const switchSurface = value => { if (surface.value !== value) { surface.value = value; surface.dispatchEvent(new Event('change')); } };
        const tree = value => { switchSurface(value); stack = treePath(value); currentTab = 'content'; render(); };
        const openNode = (id, kind, sectionId) => {
            const location = locateNode(id);
            stack = treePath(surface.value);
            const ancestor = (node, nodeKind, title) => { if (node && node.id !== id) stack.push({ kind: 'node', id: node.id, nodeKind, sectionId, title }); };
            ancestor(location?.section, 'section', location?.section.label || 'Секция');
            ancestor(location?.row, 'row', 'Строка');
            ancestor(location?.column, 'column', 'Колонка');
            navigate({ kind: 'node', id, nodeKind: kind, sectionId, title: kind === 'section' ? 'Секция' : kind === 'row' ? 'Строка' : kind === 'column' ? 'Колонка' : 'Элемент' });
            highlight(nodeSelector(kind, id), true);
        };
        const locateNode = id => {
            for (const section of documentState().sections) {
                if (section.id === id) return { kind: 'section', section, node: section };
                for (const row of section.rows) {
                    if (row.id === id) return { kind: 'row', section, row, node: row };
                    for (const column of row.columns) {
                        if (column.id === id) return { kind: 'column', section, row, column, node: column };
                        const node = column.elements.find(element => element.id === id);
                        if (node) return { kind: 'element', section, row, column, node };
                    }
                }
            }
            return null;
        };
        const addHover = (node, selector) => { node.addEventListener('mouseenter', () => highlight(selector)); node.addEventListener('mouseleave', () => highlight('')); };
        const contentKeys = new Set(['text', 'label', 'url', 'html', 'image_id', 'alt', 'block_id', 'section-label']);
        const advancedKeys = new Set(['destination', 'surface', 'placement', 'visibility']);
        const applyTab = () => {
            if (!activeBody) return;
            const groups = new Map();
            [...activeBody.children].forEach(child => {
                if (child.matches('legend,summary')) { child.classList.add('navigation-field-hidden'); return; }
                if (child.matches('.layout-row-editor,.layout-column-editor,.layout-element-list,h4')) { child.classList.add('navigation-field-hidden'); return; }
                const key = child.querySelector('[data-layout-field]')?.dataset.layoutField;
                const group = child.classList.contains('layout-tools') || advancedKeys.has(key) ? 'advanced' : contentKeys.has(key) || child.classList.contains('layout-command') ? 'content' : 'settings';
                groups.set(child, group);
            });
            const available = new Set(groups.values());
            if (!available.has(currentTab)) currentTab = available.values().next().value || 'settings';
            groups.forEach((group, child) => child.classList.toggle('navigation-field-hidden', group !== currentTab));
            tabs.querySelectorAll('[data-navigation-tab]').forEach(button => { const active = button.dataset.navigationTab === currentTab; button.hidden = !available.has(button.dataset.navigationTab); button.setAttribute('aria-selected', String(active)); button.classList.toggle('is-active', active); });
        };
        const reveal = (panel, target = null) => {
            panel.classList.add('navigation-panel-active'); panel.hidden = false; panel.classList.remove('is-collapsed');
            panel.querySelector('legend').setAttribute('aria-expanded', 'true');
            if (target) {
                editor.dataset.navigationMode = 'node'; target.classList.add('navigation-node-target');
                let parent = target.parentElement;
                while (parent && panel.contains(parent)) { parent.classList.add('navigation-node-path'); if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
                if (target.tagName === 'DETAILS') target.open = true;
            }
        };
        const styleSelector = panel => {
            const fields = [...panel.querySelectorAll('[data-design-field]')].map(field => field.dataset.designField);
            if (fields.some(key => key.startsWith('card_') || key === 'image_radius')) return '.product-card,.product-media';
            if (fields.some(key => key.includes('heading') || key.includes('font'))) return 'h1,h2,h3';
            if (fields.some(key => key.startsWith('button_'))) return '.button';
            if (fields.some(key => key.startsWith('input_'))) return 'input,select,textarea';
            if (fields.some(key => key.startsWith('header_'))) return '.storefront-header,.storefront-footer';
            return '.section';
        };
        const renderTree = state => {
            const sections = documentState().sections;
            const controls = [...editor.querySelectorAll('[data-section-control]')];
            const list = element('div', 'navigation-tree');
            if (state.surface !== 'home') list.append(item(state.surface === 'catalog' ? 'Каталог товаров' : 'Товар и покупка', () => openPanel(panelById(state.surface)), 'shopping-bag'));
            controls.filter(control => (control.dataset.templateSurface || 'home') === state.surface).forEach(control => {
                const key = control.dataset.sectionControl;
                const section = key.startsWith('layout:') ? sections.find(section => 'layout:' + section.id === key) : null;
                const wrapper = element('section', 'navigation-tree-section');
                wrapper.dataset.navigationSection = key;
                const line = element('div', 'navigation-tree-heading');
                const name = section?.label || control.querySelector('[data-section-label]').textContent;
                const open = () => section ? api.layoutFocus(section.id) : openPanel(panelById(key));
                const title = item(name, open, section ? 'layers' : 'chevron-right');
                line.append(title);
                const enabled = control.querySelector('input[type=checkbox]');
                if (key !== 'hero') line.append(action('eye-off', enabled.checked ? 'Скрыть секцию' : 'Показать секцию', () => { enabled.checked = !enabled.checked; enabled.dispatchEvent(new Event('change', { bubbles: true })); render(); }));
                wrapper.classList.toggle('is-disabled', !enabled.checked); wrapper.append(line);
                const selector = section ? nodeSelector('section', section.id) : `[data-storefront-section="${key}"]`;
                addHover(title, selector);
                if (section) section.rows.forEach((row, r) => {
                    const rowHead = item('Строка ' + (r + 1), () => api.layoutFocus(row.id), 'columns-2'); rowHead.classList.add('navigation-row-label'); addHover(rowHead, nodeSelector('row', row.id)); wrapper.append(rowHead);
                    const rowGrid = element('div', 'navigation-tree-columns'); rowGrid.style.setProperty('--tree-columns', row.columns.length);
                    row.columns.forEach((column, c) => {
                        const col = element('div', 'navigation-tree-column');
                        col.dataset.navigationColumn = column.id;
                        const colHead = item('Колонка ' + (c + 1), () => api.layoutFocus(column.id), 'settings-2'); addHover(colHead, nodeSelector('column', column.id)); col.append(colHead);
                        column.elements.forEach(node => {
                            const title = labels[node.type] || 'Элемент';
                            const button = item(title, () => api.layoutFocus(node.id), { heading: 'heading', text: 'type', image: 'image', button: 'mouse-pointer-2', products: 'shopping-bag', html: 'code', divider: 'minus' }[node.type]);
                            button.dataset.navigationElement = node.id; button.title = node.text || node.label || title;
                            addHover(button, nodeSelector('element', node.id)); col.append(button);
                        });
                        col.append(action('plus', 'Добавить элемент в колонку ' + (c + 1), () => editor.dispatchEvent(new CustomEvent('appearance:add-layout-element', { detail: { column: column.id } }))));
                        rowGrid.append(col);
                        sortables.push(new Sortable(col, { group: 'navigation-elements', draggable: '[data-navigation-element]', animation: 150, fallbackOnBody: true, onStart: () => editor.dispatchEvent(new Event('appearance:drag-start')), onMove: event => event.to === event.from || event.to.querySelectorAll('[data-navigation-element]').length < 12, onEnd: () => queueMicrotask(() => {
                            const columns = [...screen.querySelectorAll('[data-navigation-column]')].map(column => ({ id: column.dataset.navigationColumn, elements: [...column.querySelectorAll('[data-navigation-element]')].map(node => node.dataset.navigationElement) }));
                            editor.dispatchEvent(new CustomEvent('appearance:layout-order', { detail: { columns } })); editor.dispatchEvent(new Event('appearance:drag-end'));
                        }) }));
                    });
                    wrapper.append(rowGrid);
                });
                list.append(wrapper);
            });
            screen.append(list, item('Добавить блок', () => editor.querySelector('[data-block-library-open]').click(), 'plus'));
            sortables.push(new Sortable(list, { draggable: '.navigation-tree-section:not([data-navigation-section=hero])', handle: '.navigation-tree-heading', animation: 150, onStart: () => editor.dispatchEvent(new Event('appearance:drag-start')), onEnd: () => queueMicrotask(() => {
                const options = editor.querySelector('.section-options');
                [...list.querySelectorAll('[data-navigation-section]')].forEach(section => { const control = [...options.children].find(control => control.dataset.sectionControl === section.dataset.navigationSection); if (control) options.append(control); });
                const hero = options.querySelector('[data-section-control=hero]'); if (hero) options.prepend(hero);
                editor.dispatchEvent(new Event('appearance:sections-changed')); editor.dispatchEvent(new Event('appearance:drag-end'));
            }) }));
        };
        const render = () => {
            if (rendering) return; rendering = true;
            sortables.forEach(sortable => sortable.destroy()); sortables = [];
            registerPanels();
            editor.querySelectorAll('.navigation-panel-active,.navigation-node-path,.navigation-node-target,.navigation-field-hidden').forEach(node => node.classList.remove('navigation-panel-active', 'navigation-node-path', 'navigation-node-target', 'navigation-field-hidden'));
            activeBody = null; tabs.hidden = true; editor.dataset.navigationMode = 'menu';
            screen.replaceChildren(); screen.hidden = false;
            let state = current();
            if (state.kind !== 'merchant-page') api.merchantPages?.deactivate();
            while (stack.length > 1 && ((state.kind === 'node' && !locateNode(state.id)) || (state.kind === 'panel' && !panelById(state.id)))) { stack.pop(); state = current(); }
            heading.textContent = state.title; heading.tabIndex = -1; back.hidden = stack.length < 2;
            breadcrumbs.replaceChildren(); breadcrumbs.hidden = stack.length < 3;
            stack.forEach((entry, index) => {
                if (index === stack.length - 1) { const label = element('span', '', entry.title); label.setAttribute('aria-current', 'page'); breadcrumbs.append(label); return; }
                const crumb = element('button', '', entry.title); crumb.type = 'button'; crumb.title = entry.title;
                crumb.addEventListener('click', () => goTo(stack.slice(0, index + 1))); breadcrumbs.append(crumb, element('span', 'navigation-path-separator', '/'));
            });
            back.title = state.kind === 'node' ? 'К структуре страницы' : ['tree', 'panel', 'merchant-page'].includes(state.kind) ? 'Выйти в меню' : 'Назад';
            if (state.kind === 'home') {
                for (const [title, kind] of [['Макет', 'layout'], ['Стиль', 'style'], ['Страницы', 'pages'], ['Шаблоны', 'templates'], ['Меню', 'menus'], ['Настройки', 'settings']]) screen.append(item(title, () => navigate({ kind, title })));
            } else if (state.kind === 'layout') {
                screen.append(item('Шапка', () => openPanel(panelById('header'))), item('Подвал', () => openPanel(panelById('footer'))));
            } else if (state.kind === 'style') {
                panels().filter(panel => panel.dataset.editorPanel === 'style').forEach(panel => { const entry = item(panel.querySelector('legend').textContent.trim(), () => openPanel(panel)); addHover(entry, styleSelector(panel)); screen.append(entry); });
            } else if (state.kind === 'pages') {
                screen.append(item('Главная', () => tree('home')));
                api.merchantPages.renderList(screen, openMerchantPage);
            } else if (state.kind === 'merchant-page') {
                screen.hidden = true; api.merchantPages.open(state.slug);
            } else if (state.kind === 'templates') {
                screen.append(item('Каталог', () => tree('catalog')), item('Карточка товара', () => tree('product')));
            } else if (state.kind === 'menus') {
                screen.append(item('Меню шапки', () => openPanel(panelById('header'), 'menu')), item('Меню подвала', () => openPanel(panelById('footer'), 'menu')));
            } else if (state.kind === 'settings') {
                panels().filter(panel => panel.dataset.editorPanel === 'seo').forEach(panel => screen.append(item('SEO главной', () => openPanel(panel))));
                screen.append(item('Контакты', () => openPanel(panelById('contacts'))), item('История версий', () => editor.querySelector('[data-history-open]').click(), 'history'));
            } else if (state.kind === 'tree') {
                if (state.surface === 'product') {
                    const select = product.cloneNode(true); select.hidden = false; select.removeAttribute('data-preview-product'); select.setAttribute('aria-label', 'Товар для шаблона'); select.className = 'navigation-product';
                    select.value = product.value; select.addEventListener('change', () => { product.value = select.value; product.dispatchEvent(new Event('change')); }); screen.append(select);
                }
                renderTree(state);
            } else if (state.kind === 'panel') {
                const panel = panelById(state.id); reveal(panel); screen.hidden = true;
                if (state.mode === 'menu') { editor.dataset.navigationMode = 'menu-settings'; panel.querySelector('[data-chrome-links]')?.classList.add('navigation-node-target'); }
            } else if (state.kind === 'node') {
                const location = locateNode(state.id); const panel = panelById('layout:' + location.section.id);
                const target = state.nodeKind === 'section' ? panel : [...panel.querySelectorAll('[data-layout-node]')].find(node => node.dataset.layoutNode === state.id);
                if (target) {
                    reveal(panel, target); screen.hidden = true; tabs.hidden = false;
                    activeBody = state.nodeKind === 'element' ? target.querySelector('.layout-item-body') : state.nodeKind === 'row' ? target.querySelector('.layout-row-body') : target;
                    heading.textContent = state.nodeKind === 'element' ? labels[location.node.type] : state.title;
                    applyTab();
                }
            }
            editor.dataset.navigationReady = '1'; rendering = false;
        };
        listen(back, 'click', () => {
            const parent = current().kind === 'node' ? stack.findLastIndex(state => state.kind === 'tree') : stack.length - 2;
            if (parent >= 0) goTo(stack.slice(0, parent + 1));
        });
        listen(editor.querySelector('.navigation-topline a'), 'click', event => { event.preventDefault(); const url = event.currentTarget.href; if (api.merchantPages?.active()) api.merchantPages.leave(() => api.requestEditorExit(null, url)); else api.requestEditorExit(null, url); });
        listen(editor, 'appearance:merchant-page-open', event => openMerchantPage(event.detail));
        listen(editor, 'appearance:merchant-page-updated', event => {
            if (current().kind === 'merchant-page' && current().slug === event.detail.slug && event.detail.title) { current().title = event.detail.title; heading.textContent = event.detail.title; breadcrumbs.querySelector('[aria-current=page]').textContent = event.detail.title; }
            if (current().kind === 'pages') render();
        });
        listen(editor, 'appearance:merchant-page-deleted', () => { stack = [menuState('home'), menuState('pages')]; render(); });
        listen(screen, 'click', event => {
            const link = event.target.closest('a');
            if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) { event.preventDefault(); api.requestEditorExit(null, link.href); }
        });
        tabs.querySelectorAll('[data-navigation-tab]').forEach(button => listen(button, 'click', () => { currentTab = button.dataset.navigationTab; applyTab(); }));
        listen(tabs, 'keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            const choices = [...tabs.querySelectorAll('button')].filter(button => !button.hidden);
            const index = choices.indexOf(document.activeElement); if (index < 0) return;
            event.preventDefault();
            const next = event.key === 'Home' ? choices[0] : event.key === 'End' ? choices.at(-1) : choices[(index + (event.key === 'ArrowRight' ? 1 : choices.length - 1)) % choices.length];
            next.click(); next.focus();
        });
        listen(editor, 'appearance:navigate', event => {
            const { name, node } = event.detail;
            const key = node || (name.startsWith('layout:') ? name.slice(7) : '');
            const location = key ? locateNode(key) : null;
            if (location) openNode(key, location.kind, location.section.id); else openPanel(panelById(name));
        });
        listen(editor, 'appearance:sections-changed', () => { render(); });
        listen(editor, 'appearance:register-panel', () => { queueMicrotask(render); });
        listen(editor, 'appearance:canvas-ready', event => {
            const doc = event.detail.frame.contentDocument;
            const signal = controller.signal;
            doc.addEventListener('mouseover', e => {
                const node = e.target.closest('[data-layout-element]');
                editor.querySelectorAll('.navigation-tree-highlight').forEach(node => node.classList.remove('navigation-tree-highlight'));
                if (node) editor.querySelector(`[data-navigation-element="${node.dataset.layoutElement}"]`)?.classList.add('navigation-tree-highlight');
            }, { signal });
            render();
        });
        const collapse = () => { editor.classList.add('is-sidebar-hidden'); editor.querySelector('[data-navigation-reopen]').focus(); };
        listen(editor.querySelector('[data-navigation-collapse]'), 'click', collapse);
        listen(editor.querySelector('[data-navigation-reopen]'), 'click', () => { editor.classList.remove('is-sidebar-hidden'); heading.focus(); });
        editor.querySelectorAll('[data-preview-device]').forEach(button => listen(button, 'click', () => { if (innerWidth < 700) collapse(); }));
        const resizer = editor.querySelector('[data-navigation-resizer]');
        resizer.setAttribute('aria-valuemin', '280'); resizer.setAttribute('aria-valuemax', '520');
        let width = 320;
        try { width = Number(localStorage.getItem('shopsbox-editor-sidebar-width')) || 320; } catch {}
        const resize = value => { width = Math.max(280, Math.min(520, value)); editor.style.setProperty('--editor-sidebar-width', width + 'px'); resizer.setAttribute('aria-valuenow', String(width)); };
        resize(width);
        listen(resizer, 'pointerdown', event => { resizer.setPointerCapture(event.pointerId); editor.classList.add('is-panel-resizing'); });
        listen(resizer, 'pointermove', event => { if (resizer.hasPointerCapture(event.pointerId)) resize(event.clientX); });
        const finishResize = () => { editor.classList.remove('is-panel-resizing'); try { localStorage.setItem('shopsbox-editor-sidebar-width', String(width)); } catch {} };
        listen(resizer, 'pointerup', finishResize); listen(resizer, 'pointercancel', finishResize);
        listen(resizer, 'keydown', event => { if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return; event.preventDefault(); resize(width + (event.key === 'ArrowRight' ? 20 : -20)); finishResize(); });
        listen(editor, 'appearance:dispose', () => { highlight(''); sortables.forEach(sortable => sortable.destroy()); controller.abort(); });
        api.navigationState = () => structuredClone(stack);
        api.navigationRemember = (nextStack = stack) => { try { sessionStorage.setItem(resumeKey, JSON.stringify({ stack: nextStack, product: product.value })); } catch {} };
        const savedTree = stack.findLast(state => state.kind === 'tree');
        if (savedTree) switchSurface(savedTree.surface);
        render();
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.navigation = initialize;
    initialize();
})();
