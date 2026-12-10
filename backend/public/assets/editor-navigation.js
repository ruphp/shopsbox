(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]'), restored = null) => {
        if (!editor) return;
        const api = window.ShopsBoxEditor;
        const screen = editor.querySelector('[data-navigation-screen]');
        const heading = editor.querySelector('[data-navigation-title]');
        const library = document.createElement('div'); library.className = 'navigation-header-library'; editor.querySelector('.navigation-header').append(library);
        const back = editor.querySelector('[data-navigation-back]');
        const breadcrumbs = editor.querySelector('[data-navigation-breadcrumbs]');
        const tabs = editor.querySelector('[data-navigation-node-tabs]');
        const surface = editor.querySelector('[data-preview-surface]');
        const product = editor.querySelector('[data-preview-product]');
        const cartPreview = editor.querySelector('[data-preview-cart]');
        const resumeKey = 'shopsbox-editor-navigation:' + editor.dataset.storeId;
        const explicitRestore = !!restored;
        try { sessionStorage.removeItem(resumeKey); } catch {}
        const requestedPage = new URL(location.href).searchParams.get('page');
        if (!explicitRestore && requestedPage && /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/.test(requestedPage) && requestedPage.length <= 64) {
            restored = [{ kind: 'home', title: 'Конструктор' }, { kind: 'pages', title: 'Информационные страницы' }, { kind: 'merchant-page', slug: requestedPage, title: 'Страница' }];
            const url = new URL(location.href); url.searchParams.delete('page'); window.history.replaceState(null, '', url);
        }
        const labels = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', categories:'Категории', accordion:'Аккордеон', form: 'Форма обращения', quiz:'Квиз-подбор', promotion:'Акция с промокодом', html: 'HTML', divider: 'Разделитель' };
        Object.assign(labels,{list:'Список',quotation:'Цитата',alert:'Уведомление',code:'Код',icon:'Иконка',description_list:'Список описаний',table:'Таблица'});
        Object.assign(labels,{panel:'Панель',overlay:'Изображение с наложением',grid:'Сетка карточек',gallery:'Галерея'});
        Object.assign(labels,{contacts:'Контакты магазина',footer_menu:'Меню'});
        Object.assign(labels,{catalog:'Каталог товаров',product:'Товар и покупка',cart:'Корзина и оформление заказа'});
        let stack = restored?.length ? restored.filter(state=>state.kind!=='library') : [{ kind: 'home', title: 'Конструктор' }];
        let currentTab = 'content';
        let rendering = false;
        let activeBody = null;
        let sortables = [];
        const controller = new AbortController();
        const listen = (target, name, callback, options = {}) => target.addEventListener(name, callback, { ...options, signal: controller.signal });
        const element = (tag, className = '', text = '') => { const node = document.createElement(tag); node.className = className; node.textContent = text; return node; };
        const icon = name => { const img = element('img'); img.src = '/assets/editor-icons/' + name + '.svg'; img.alt = ''; return img; };
        const item = (title, action, image = 'chevron-right', help = '') => {
            const button = element('button', 'navigation-item'); button.type = 'button';
            if (help) button.dataset.help = help;
            button.append(element('span', '', title), icon(image)); button.addEventListener('click', action); return button;
        };
        const action = (name, label, callback) => { const button = element('button', 'icon-button'); button.type = 'button'; button.title = label; button.setAttribute('aria-label', label); button.append(icon(name)); button.addEventListener('click', callback); return button; };
        const documentState = () => { try { return JSON.parse(editor.querySelector('[data-layout-document]').value); } catch { return { sections: [] }; } };
        const panels = () => [...editor.querySelectorAll('.appearance-group')];
        const registerPanels = () => panels().forEach((panel, index) => { panel.dataset.navigationPanel ||= panel.dataset.configSection || 'settings-' + index; });
        const panelById = id => panels().find(panel => panel.dataset.navigationPanel === id || panel.dataset.configSection === id);
        const current = () => stack[stack.length - 1];
        const menuState = kind => ({ kind, title: { home: 'Конструктор', layout: 'Макет шаблона', header: 'Шапка компьютера', style: 'Стиль', pages: 'Информационные страницы', templates: 'Основные страницы', menus: 'Меню', settings: 'Настройки' }[kind] });
        const sharedTitles = { top: 'Над содержимым', sidebar: 'Боковая колонка', bottom: 'Под содержимым', footer: 'Подвал' };
        const headerPositions = new Map([...surface.options].filter(option => /^header-(desktop|mobile)-/.test(option.value)).map(option=>[option.value,option.textContent]));
        const isHeaderGrid = value => headerPositions.has(value) && value.endsWith('-grid');
        const activateHeaderGrid = value => {
            const device = value.split('-')[1];
            const radio = editor.querySelector('[name="chrome[header][positions]['+device+'][scheme]"][value=grid]');
            if (radio.checked) return;
            radio.checked = true;
            radio.dispatchEvent(new Event('change', {bubbles:true}));
        };
        const emptyHeaderGrid = position => {
            const chooser = element('div','header-grid-choices');
            const add = (label, rows) => {
                const choice = element('button','header-grid-choice');
                choice.type = 'button';
                const diagram = element('span','header-grid-diagram');
                diagram.setAttribute('aria-hidden','true');
                rows.forEach(spans => {
                    const row = element('span','header-grid-diagram-row');
                    row.style.gridTemplateColumns = spans.map(span=>span+'fr').join(' ');
                    spans.forEach(()=>row.append(element('i')));
                    diagram.append(row);
                });
                choice.append(diagram,element('span','',label));
                choice.addEventListener('click', () => {
                    const detail = {surface:position, rows, created:false};
                    editor.dispatchEvent(new CustomEvent('appearance:header-grid-create',{detail}));
                    if (detail.created) {
                        activateHeaderGrid(position);
                        screen.querySelector('.structure-insert')?.focus();
                    }
                });
                chooser.append(choice);
            };
            const columns = [[12],[6,6],[4,4,4]];
            for (let count=1;count<=3;count++) columns.forEach((spans,index) => {
                const label = count === 1 && index === 0 ? 'С нуля' : count + (count === 1 ? ' ряд' : ' ряда') + ', ' + (index + 1) + (index === 0 ? ' колонка' : ' колонки');
                add(label,Array.from({length:count},()=>spans));
            });
            add('Широкий центр',[[3,6,3]]);
            add('Две неравные колонки',[[8,4]]);
            add('Три колонки над одной',[[4,4,4],[12]]);
            return chooser;
        };
        const treePath = value => {
            const entry = { kind: 'tree', surface: value, title: headerPositions.get(value) || sharedTitles[value] || { home: 'Главная', catalog: 'Каталог', product: 'Карточка товара', cart: 'Корзина' }[value] };
            if (headerPositions.has(value)) {
                const mobile = value.startsWith('header-mobile-');
                return [menuState('home'), menuState('layout'), {kind:'panel', id: mobile ? 'header-mobile' : 'header', title: mobile ? 'Мобильная шапка' : 'Шапка компьютера', mode: mobile ? '' : 'layout'}, entry];
            }
            return [menuState('home'), menuState(sharedTitles[value] ? 'layout' : 'templates'), entry];
        };
        const goTo = next => {
            if (api.merchantPages?.active()) { api.merchantPages.leave(() => { stack = next; currentTab = 'content'; render(); heading.focus({ preventScroll: true }); }); return; }
            if (next.length === 1 && stack.length > 1 && api.hasUncommittedAppearance?.()) { api.requestEditorExit(next, null, stack[1].title); return; }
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
            editor.querySelectorAll('.navigation-tree-highlight').forEach(node => node.classList.remove('navigation-tree-highlight'));
            if (selector) editor.classList.remove('is-canvas-hovered');
            doc?.querySelectorAll('.navigation-highlight').forEach(node => node.classList.remove('navigation-highlight'));
            doc?.documentElement.classList.remove('has-builder-hover');
            if (!selector) return;
            const nodes = doc?.querySelectorAll(selector) || [];
            nodes[0]?.classList.add('navigation-highlight');
            doc?.documentElement.classList.toggle('has-builder-hover',nodes.length>0);
            if (scroll) nodes[0]?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        };
        const selectors = { header: '.storefront-header', branding: '.storefront-header .brand', 'header-menu': '.storefront-header .storefront-menu', 'header-contacts': '.chrome-header-contacts', 'header-tools': '.chrome-header-tools', footer: '.storefront-footer', 'cart-tools': '[data-header-cart]', catalog: '[data-catalog-component]', product: '[data-product-component]' };
        const nodeSelector = (kind, id) => `[data-layout-${kind === 'element' ? 'element' : kind}="${id}"]`;
        const headerPreview = device => {
            if (sharedTitles[surface.value] || headerPositions.has(surface.value)) switchSurface('home');
            editor.dispatchEvent(new CustomEvent('appearance:preview-device', { detail: { device } }));
            editor.querySelector('[data-appearance-frame]').contentWindow?.scrollTo(0, 0);
        };
        const openPanel = (panel, mode = '') => {
            if (!panel) return;
            let id = panel.dataset.configSection;
            if (id === 'header' && mode === 'menu') { panel = panelById('header-menu'); id = 'header-menu'; mode = ''; }
            if (id === 'header' && mode !== 'menu') mode = 'layout';
            if (id === 'header-mobile') headerPreview('mobile');
            if (id === 'header' && mode === 'layout') headerPreview('desktop');
            if (id === 'footer') mode = 'menu';
            if (id === 'sidebar') switchSurface('sidebar');
            if (mode === 'menu') stack = [menuState('home'), menuState('menus')];
            else if (id === 'header') stack = [menuState('home'), menuState('layout')];
            else if (['header-menu', 'header-contacts', 'header-tools'].includes(id)) {
                const source = current().kind === 'panel' && current().id.startsWith('header') ? current() : {kind:'panel',id:'header',title:'Шапка компьютера',mode:'layout'};
                stack = current().kind === 'menus' ? [menuState('home'), menuState('menus')] : [menuState('home'), menuState('layout'), source];
            }
            else if (['branding', 'header-mobile', 'cart-tools', 'feedback-widget'].includes(id)) stack = [menuState('home'), menuState('layout')];
            else if (id === 'sidebar') stack = treePath('sidebar');
            else if (panel.dataset.editorPanel === 'style') stack = [menuState('home'), menuState('style')];
            else if (['seo', 'settings'].includes(panel.dataset.editorPanel) || id === 'contacts') stack = [menuState('home'), menuState('settings')];
            else stack = treePath(['catalog', 'product'].includes(id) ? id : 'home');
            navigate({ kind: 'panel', id: panel.dataset.navigationPanel, title: ({ 'cart-tools': 'Мини-корзина', branding: 'Сайт' })[id] || panel.querySelector('legend').textContent.trim(), mode });
        };
        const switchSurface = value => { if (surface.value !== value) { surface.value = value; surface.dispatchEvent(new Event('change')); } };
        const tree = value => { switchSurface(value); stack = treePath(value); currentTab = 'content'; render(); };
        const openNode = (id, kind, sectionId) => {
            const location = locateNode(id);
            if (sharedTitles[location?.section.surface] || headerPositions.has(location?.section.surface)) switchSurface(location.section.surface);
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
        const applyTab = () => {
            if (!activeBody) return;
            currentTab = api.objectFields(activeBody, tabs, currentTab);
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
            const freeHome = state.surface === 'home' && editor.querySelector('[name=home_layout]')?.value === 'free';
            const list = element('div', 'navigation-tree');
            if (state.surface === 'home') {
                const control = editor.querySelector('template[data-native-conversion-control]')?.content.cloneNode(true);
                const link = control?.querySelector('[data-native-conversion-link]');
                if (link) {
                    link.addEventListener('click', event => {
                        event.preventDefault(); event.stopPropagation();
                        const url = link.href;
                        if (api.hasUncommittedAppearance?.()) api.requestEditorExit(null, url, 'Главная');
                        else location.assign(url);
                    });
                    screen.append(control);
                }
            }
            const surfaceControls = controls.filter(control => (control.dataset.templateSurface || 'home') === state.surface && (!freeHome || control.dataset.sectionControl.startsWith('layout:') || control.querySelector('input[type=checkbox]').checked));
            const singleSection = isHeaderGrid(state.surface);
            const systemKey = 'layout:shopsbox-system-' + state.surface;
            const system = surfaceControls.find(control => control.dataset.sectionControl === systemKey);
            if (system) {
                const placement = control => sections.find(section => 'layout:' + section.id === control.dataset.sectionControl)?.placement;
                surfaceControls.splice(0, surfaceControls.length,
                    ...surfaceControls.filter(control => control !== system && placement(control) === 'before'),
                    system,
                    ...surfaceControls.filter(control => control !== system && placement(control) !== 'before'));
            }
            surfaceControls.forEach(control => {
                const key = control.dataset.sectionControl;
                const section = key.startsWith('layout:') ? sections.find(section => 'layout:' + section.id === key) : null;
                const wrapper = element('section', 'navigation-tree-section');
                wrapper.dataset.navigationSection = key;
                if (control === system) wrapper.dataset.navigationRequired = '';
                const line = element('div', 'navigation-tree-heading');
                const name = section?.label || control.querySelector('[data-section-label]').textContent;
                const open = () => section ? api.layoutFocus(section.id) : openPanel(panelById(key));
                const title = item(name, open, section ? 'layers' : 'chevron-right');
                line.append(title);
                const enabled = control.querySelector('input[type=checkbox]');
                if (!singleSection && control !== system && (key !== 'hero' || editor.querySelector('[name="home_layout"]')?.value === 'free')) line.append(action('eye-off', enabled.checked ? 'Скрыть секцию' : 'Показать секцию', () => { if (enabled.disabled) return; enabled.checked = !enabled.checked; enabled.dispatchEvent(new Event('change', { bubbles: true })); render(); }));
                wrapper.classList.toggle('is-disabled', !enabled.checked); wrapper.append(line);
                const selector = section ? nodeSelector('section', section.id) : `[data-storefront-section="${key}"]`;
                addHover(title, selector);
                if (section) api.structure(section,wrapper,{target:editor,scope:screen,sortables,focus:api.layoutFocus,required:control === system,singleSection,highlight:(kind,id,scroll)=>highlight(id?nodeSelector(kind,id):'',scroll)});
                if (!singleSection) {
                    const insert=action('plus','Добавить секцию после: '+name,()=>editor.dispatchEvent(new CustomEvent('appearance:layout-command',{detail:{action:'add-section',key:section?.id,after:key}})));insert.classList.add('structure-section-insert');wrapper.append(insert);
                }
                if (control === system) {
                    const before = action('plus', 'Добавить секцию перед: ' + name, () => editor.dispatchEvent(new CustomEvent('appearance:layout-command', {detail:{action:'add-section',key:section.id,after:key,before:true}})));
                    before.classList.add('structure-section-insert', 'structure-section-insert-before');
                    wrapper.prepend(before);
                }
                list.append(wrapper);
            });
            if (!singleSection) library.append(item('Библиотека', () => api.readySectionLibrary.open(editor), 'layers'));
            screen.append(list);
            if (singleSection) {
                if (!surfaceControls.length) list.append(emptyHeaderGrid(state.surface));
                return;
            }
            if (!surfaceControls.length) {
                const insert = action('plus', 'Добавить секцию', () => editor.dispatchEvent(new CustomEvent('appearance:layout-command', { detail: { action: 'add-section' } })));
                insert.classList.add('structure-empty-section');
                insert.dataset.help = 'editor.add-block';
                list.append(insert);
            }
            const heroFixed = () => (editor.querySelector('[name="home_layout"]')?.value || 'classic') === 'classic';
            const draggable = '.navigation-tree-section:not([data-navigation-required])' + (heroFixed() ? ':not([data-navigation-section=hero])' : '');
            sortables.push(new Sortable(list, { draggable, handle: '.navigation-tree-heading', animation: 150, onStart: () => editor.dispatchEvent(new Event('appearance:drag-start')), onEnd: () => queueMicrotask(() => {
                const options = editor.querySelector('.section-options');
                const keys = [...list.querySelectorAll('[data-navigation-section]')].map(section => section.dataset.navigationSection);
                keys.forEach(key => { const control = [...options.children].find(control => control.dataset.sectionControl === key); if (control) options.append(control); });
                const hero = options.querySelector('[data-section-control=hero]'); if (hero && heroFixed()) options.prepend(hero);
                if (system) editor.dispatchEvent(new CustomEvent('appearance:layout-order', {detail:{commerce:{surface:state.surface,sections:keys.map(key=>key.slice(7))}}}));
                else editor.dispatchEvent(new Event('appearance:sections-changed'));
                editor.dispatchEvent(new Event('appearance:drag-end'));
            }) }));
        };
        const render = () => {
            if (rendering) return; rendering = true;
            sortables.forEach(sortable => sortable.destroy()); sortables = [];
            registerPanels();
            editor.querySelectorAll('.navigation-panel-active,.navigation-node-path,.navigation-node-target,.navigation-field-hidden').forEach(node => node.classList.remove('navigation-panel-active', 'navigation-node-path', 'navigation-node-target', 'navigation-field-hidden'));
            editor.querySelectorAll('.is-editing-link,.chrome-link-row.is-editing').forEach(node => node.classList.remove('is-editing-link', 'is-editing'));
            activeBody = null; tabs.hidden = true; editor.dataset.navigationMode = 'menu';
            screen.replaceChildren(); screen.hidden = false;
            library.replaceChildren();
            let state = current();
            if (state.kind !== 'merchant-page') api.merchantPages?.deactivate();
            while (stack.length > 1 && ((state.kind === 'node' && !locateNode(state.id)) || (state.kind === 'panel' && !panelById(state.id)) || (state.kind === 'chrome-link' && !chromeLink(state)))) { stack.pop(); state = current(); }
            const sharedTree = stack.find(entry => entry.kind === 'tree' && (sharedTitles[entry.surface] || headerPositions.has(entry.surface)));
            if (sharedTree) switchSurface(sharedTree.surface);
            else if (headerPositions.has(surface.value) && state.kind !== 'node') switchSurface('home');
            editor.dataset.navigationKind = state.kind;
            editor.dataset.helpScreen = state.kind;
            heading.textContent = state.title; heading.tabIndex = -1; back.hidden = stack.length < 2;
            breadcrumbs.replaceChildren(); breadcrumbs.hidden = stack.length < 3;
            stack.forEach((entry, index) => {
                if (index === stack.length - 1) { const label = element('span', '', entry.title); label.setAttribute('aria-current', 'page'); breadcrumbs.append(label); return; }
                const crumb = element('button', '', entry.title); crumb.type = 'button'; crumb.title = entry.title;
                crumb.addEventListener('click', () => goTo(stack.slice(0, index + 1))); breadcrumbs.append(crumb, element('span', 'navigation-path-separator', '/'));
            });
            back.title = state.kind === 'node' ? 'К структуре страницы' : ['tree', 'panel', 'merchant-page'].includes(state.kind) ? 'Выйти в меню' : 'Назад';
            if (state.kind === 'home') {
                for (const kind of ['layout', 'style', 'templates', 'pages', 'menus', 'settings']) screen.append(item(menuState(kind).title, () => navigate(menuState(kind)), 'chevron-right', 'editor.menu.' + kind));
            } else if (state.kind === 'layout') {
                screen.append(
                    item('Сайт', () => openPanel(panelById('branding')), 'image'),
                    item('Шапка компьютера', () => openPanel(panelById('header')), 'monitor'),
                    item('Мобильная шапка', () => openPanel(panelById('header-mobile')), 'smartphone'),
                    ...Object.entries(sharedTitles).map(([key,title]) => item(title, () => tree(key), key === 'sidebar' ? 'panel-left' : 'layers')),
                    element('h3', 'navigation-group-heading', 'Модули'),
                    item('Мини-корзина', () => openPanel(panelById('cart-tools')), 'shopping-cart'),
                    item('Виджет связи', () => openPanel(panelById('feedback-widget')), 'message-circle')
                );
            } else if (state.kind === 'header') {
                for (const [id, title, image] of [['header', 'Расположение и фон', 'layers'], ['header-menu', 'Меню', 'panel-left'], ['header-contacts', 'Контакты', 'smartphone'], ['header-tools', 'Кнопки магазина', 'shopping-cart']]) {
                    const entry = item(title, () => openPanel(panelById(id), id === 'header' ? 'layout' : ''), image);
                    addHover(entry, selectors[id]); screen.append(entry);
                }
            } else if (state.kind === 'style') {
                screen.append(item('Сменить тематику и стиль',()=>api.readySectionLibrary.open(editor,'','pages'),'layers'));
                panels().filter(panel => panel.dataset.editorPanel === 'style').forEach(panel => { const entry = item(panel.querySelector('legend').textContent.trim(), () => openPanel(panel)); addHover(entry, styleSelector(panel)); screen.append(entry); });
            } else if (state.kind === 'pages') {
                api.merchantPages.renderList(screen, openMerchantPage);
            } else if (state.kind === 'merchant-page') {
                screen.hidden = true; api.merchantPages.open(state.slug);
            } else if (state.kind === 'templates') {
                screen.append(item('Главная', () => tree('home'), 'chevron-right', 'editor.pages.home'), item('Каталог', () => tree('catalog'), 'chevron-right', 'editor.templates.catalog'), item('Карточка товара', () => tree('product'), 'chevron-right', 'editor.templates.product'), item('Корзина', () => tree('cart'), 'chevron-right'));
            } else if (state.kind === 'menus') {
                screen.append(item('Меню шапки', () => openPanel(panelById('header'), 'menu')), item('Меню подвала', () => openPanel(panelById('footer'), 'menu')));
            } else if (state.kind === 'settings') {
                panels().filter(panel => panel.dataset.editorPanel === 'seo').forEach(panel => screen.append(item('SEO главной', () => openPanel(panel))));
                screen.append(item('Контакты', () => openPanel(panelById('contacts'))));
                screen.append(item('Ссылка на ShopsBox', () => openPanel(panelById('platform-branding')), 'settings-2'));
            } else if (state.kind === 'tree') {
                if (state.surface === 'sidebar') screen.append(item('Настройки колонки', () => openPanel(panelById('sidebar')), 'settings-2'));
                if (state.surface === 'product') {
                    const select = product.cloneNode(true); select.hidden = false; select.removeAttribute('data-preview-product'); select.setAttribute('aria-label', 'Товар для шаблона'); select.className = 'navigation-product';
                    select.value = product.value; select.addEventListener('change', () => { product.value = select.value; product.dispatchEvent(new Event('change')); }); screen.append(select);
                }
                if (state.surface === 'cart') {
                    const select = cartPreview.cloneNode(true);
                    select.hidden = false; select.removeAttribute('data-preview-cart'); select.className = 'navigation-product';
                    select.value = cartPreview.value;
                    select.addEventListener('change', () => { cartPreview.value = select.value; cartPreview.dispatchEvent(new Event('change')); });
                    screen.append(select);
                }
                renderTree(state);
            } else if (state.kind === 'panel') {
                const panel = panelById(state.id); reveal(panel); screen.hidden = true;
                if (state.mode === 'menu') { editor.dataset.navigationMode = 'menu-settings'; panel.querySelector('[data-chrome-links]')?.classList.add('navigation-node-target'); }
            } else if (state.kind === 'chrome-link') {
                const row = chromeLink(state), panel = row.closest('.appearance-group'), root = row.closest('[data-chrome-links]');
                reveal(panel); screen.hidden = true; editor.dataset.navigationMode = 'menu-settings';
                root.classList.add('navigation-node-target', 'is-editing-link'); row.classList.add('is-editing');
                heading.textContent = row.querySelector('[data-link-field=label]').value || 'Новый пункт';
            } else if (state.kind === 'node') {
                const location = locateNode(state.id); const panel = panelById('layout:' + location.section.id);
                const commerce = state.nodeKind === 'element' && ['catalog', 'product', 'cart'].includes(location.node.type) ? panelById(location.node.type === 'cart' ? 'cart-tools' : location.node.type) : null;
                const target = state.nodeKind === 'section' ? panel : [...panel.querySelectorAll('[data-layout-node]')].find(node => node.dataset.layoutNode === state.id);
                if (commerce) {
                    reveal(commerce); screen.hidden = true;
                    heading.textContent = labels[location.node.type];
                } else if (target) {
                    reveal(panel, target); screen.hidden = true; tabs.hidden = false;
                    activeBody = state.nodeKind === 'element' ? target.querySelector('.layout-item-body') : state.nodeKind === 'row' ? target.querySelector('.layout-row-body') : target;
                    heading.textContent = state.nodeKind === 'element' ? labels[location.node.type] : state.title;
                    applyTab();
                }
            }
            syncSidebarWidth();
            editor.dataset.navigationReady = '1'; rendering = false;
        };
        listen(back, 'click', () => {
            const parent = current().kind === 'node' ? stack.findLastIndex(state => state.kind === 'tree') : stack.length - 2;
            if (parent >= 0) goTo(stack.slice(0, parent + 1));
        });
        listen(editor.querySelector('.navigation-topline a'), 'click', event => { event.preventDefault(); const url = event.currentTarget.href; if (api.merchantPages?.active()) api.merchantPages.leave(() => api.requestEditorExit(null, url)); else api.requestEditorExit(null, url); });
        listen(editor, 'appearance:merchant-page-open', event => openMerchantPage(event.detail));
        const chromeLink = state => editor.querySelector(`[data-chrome-links="${state.part}"] [data-chrome-link-id="${CSS.escape(state.id)}"]`);
        const openChromeLink = (part, id) => {
            const root = editor.querySelector(`[data-chrome-links="${part}"]`);
            if (!root?.querySelector(`[data-chrome-link-id="${CSS.escape(id)}"]`)) return;
            openPanel(root.closest('.appearance-group'), part === 'footer' ? 'menu' : '');
            navigate({ kind: 'chrome-link', part, id, title: 'Пункт меню' });
        };
        listen(editor, 'appearance:chrome-link-open', event => openChromeLink(event.detail.part, event.detail.id));
        listen(editor, 'appearance:chrome-link-label', event => { const state = current(); if (state.kind === 'chrome-link' && state.part === event.detail.part && state.id === event.detail.id) { state.title = event.detail.label; heading.textContent = state.title; breadcrumbs.querySelector('[aria-current=page]').textContent = state.title; } });
        listen(editor, 'appearance:chrome-links-changed', () => { if (current().kind === 'chrome-link') render(); });
        listen(editor.querySelector('form.appearance-layout'), 'invalid', event => {
            const row = event.target.closest('[data-chrome-link]');
            if (row) openChromeLink(row.closest('[data-chrome-links]').dataset.chromeLinks, row.dataset.chromeLinkId);
            else { const panel = event.target.closest('.appearance-group'); if (panel) openPanel(panel, panel.dataset.configSection === 'header' ? 'layout' : ''); }
        }, { capture: true });
        listen(editor.querySelector('[data-header-cart-settings]'), 'click', () => openPanel(panelById('cart-tools')));
        editor.querySelectorAll('[data-open-header-panel]').forEach(control => listen(control, 'click', () => openPanel(panelById(control.dataset.openHeaderPanel))));
        editor.querySelectorAll('[data-edit-header-position]').forEach(control => listen(control, 'click', () => {
            const position = control.dataset.editHeaderPosition;
            if (isHeaderGrid(position) && documentState().sections.some(section=>section.surface === position)) activateHeaderGrid(position);
            headerPreview(position.startsWith('header-mobile-') ? 'mobile' : 'desktop');
            tree(position);
        }));
        listen(editor, 'appearance:open-ready-library', event => {
            api.readySectionLibrary.open(editor,event.detail?.after || '');
        });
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
            if (name === 'footer') { tree('footer'); return; }
            const key = node || (name.startsWith('layout:') ? name.slice(7) : '');
            const location = key ? locateNode(key) : null;
            if (location) openNode(key, location.kind, location.section.id); else openPanel(panelById(name));
        });
        listen(editor, 'appearance:open-footer-menu', () => openPanel(panelById('footer'), 'menu'));
        listen(editor, 'appearance:open-header-dialog', event => tree(event.detail.surface.replace(/-grid$/, '-dialog')));
        listen(editor, 'appearance:sections-changed', () => { render(); });
        listen(editor, 'appearance:layout-element-added', event => {
            const location = locateNode(event.detail.key);
            if (!location) return;
            if (current().kind !== 'tree') tree(location.section.surface || 'home');
            screen.querySelector(`[data-structure-element="${location.node.id}"] .structure-element-handle`)?.focus();
        });
        listen(editor, 'appearance:register-panel', () => { queueMicrotask(render); });
        listen(editor.querySelector('.appearance-controls'), 'pointerenter', () => {
            editor.classList.remove('is-canvas-hovered');
            editor.querySelector('[data-appearance-frame]').contentDocument?.documentElement.classList.remove('has-canvas-pointer');
            highlight('');
        });
        listen(editor, 'appearance:locate-layout', event => {
            const id=event.detail.key;
            if (current().kind!=='tree') tree(surface.value);
            editor.classList.remove('is-sidebar-hidden');
            editor.classList.add('is-canvas-hovered');
            const entry=screen.querySelector(`[data-structure-element="${id}"]`);
            entry?.classList.add('navigation-tree-highlight');
            entry?.scrollIntoView({block:'center',behavior:'smooth'});
        });
        listen(editor, 'appearance:canvas-ready', event => {
            const doc = event.detail.frame.contentDocument;
            const signal = controller.signal;
            doc.addEventListener('mouseover', e => {
                const node = e.target.closest('[data-layout-element],[data-layout-column],[data-layout-row],[data-layout-section],[data-storefront-section]');
                highlight('');
                editor.classList.add('is-canvas-hovered');
                doc.documentElement.classList.add('has-canvas-pointer');
                if (node) {
                    const selector=node.dataset.layoutElement?`[data-navigation-element="${node.dataset.layoutElement}"]`:node.dataset.layoutColumn?`[data-structure-column="${node.dataset.layoutColumn}"]`:node.dataset.layoutRow?`[data-structure-row="${node.dataset.layoutRow}"]`:node.dataset.storefrontSection?`[data-navigation-section="${node.dataset.storefrontSection}"] > .navigation-tree-heading`:'';
                    if(selector)editor.querySelector(selector)?.classList.add('navigation-tree-highlight');
                }
            }, { signal });
            doc.addEventListener('mouseleave',()=>{editor.classList.remove('is-canvas-hovered');doc.documentElement.classList.remove('has-canvas-pointer');highlight('');},{signal});
            render();
        });
        const collapse = () => { editor.classList.add('is-sidebar-hidden'); editor.querySelector('[data-navigation-reopen]').focus(); };
        listen(editor.querySelector('[data-navigation-collapse]'), 'click', collapse);
        listen(editor.querySelector('[data-navigation-reopen]'), 'click', () => { editor.classList.remove('is-sidebar-hidden'); heading.focus(); });
        editor.querySelectorAll('[data-preview-device]').forEach(button => listen(button, 'click', () => { if (innerWidth < 700) collapse(); }));
        const resizer = editor.querySelector('[data-navigation-resizer]');
        const panelWidths = { tree: 500, panel: 500, node: 500, 'chrome-link': 500, 'merchant-page': 500 };
        const widthKey = 'shopsbox-editor-sidebar-width';
        let resizedWidth = 320;
        try { const saved = Number(localStorage.getItem(widthKey)); if (Number.isFinite(saved) && saved >= 280 && saved <= 520) resizedWidth = saved; } catch {}
        let width = 320;
        const syncSidebarWidth = () => {
            const maximum = innerWidth < 700 ? 520 : Math.max(280, Math.min(520, innerWidth - 360));
            const minimum = panelWidths[current().kind] || 320;
            width = Math.min(maximum, Math.max(minimum, resizedWidth));
            editor.style.setProperty('--editor-sidebar-width', width + 'px');
            resizer.setAttribute('aria-valuemin', String(Math.min(minimum, maximum))); resizer.setAttribute('aria-valuemax', String(maximum)); resizer.setAttribute('aria-valuenow', String(width));
        };
        const resize = value => { resizedWidth = Math.max(280, Math.min(520, value)); syncSidebarWidth(); };
        syncSidebarWidth();
        listen(window, 'resize', syncSidebarWidth);
        listen(resizer, 'pointerdown', event => { if (event.button !== 0) return; resizer.setPointerCapture(event.pointerId); editor.classList.add('is-panel-resizing'); });
        listen(resizer, 'pointermove', event => { if (resizer.hasPointerCapture(event.pointerId)) resize(event.clientX); });
        const finishResize = () => { editor.classList.remove('is-panel-resizing'); try { localStorage.setItem(widthKey, String(resizedWidth)); } catch {} };
        listen(resizer, 'pointerup', finishResize); listen(resizer, 'pointercancel', finishResize);
        listen(resizer, 'lostpointercapture', finishResize);
        listen(resizer, 'dblclick', () => { resize(320); finishResize(); });
        listen(resizer, 'keydown', event => { if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return; event.preventDefault(); resize(width + (event.key === 'ArrowRight' ? 20 : -20)); finishResize(); });
        listen(editor, 'appearance:dispose', () => { library.remove(); highlight('');sortables.forEach(sortable => sortable.destroy()); controller.abort(); });
        api.navigationState = () => structuredClone(stack);
        api.navigationRemember = () => { try { sessionStorage.removeItem(resumeKey); } catch {} };
        const savedTree = stack.findLast(state => state.kind === 'tree');
        if (savedTree) switchSurface(savedTree.surface);
        render();
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.navigation = initialize;
    initialize();
})();
