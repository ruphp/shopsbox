(() => {
    const headerModules = {header_logo:['Логотип','image'],header_menu:['Меню','list'],header_search:['Поиск','search'],header_cart:['Мини-корзина','shopping-cart'],header_account:['Личный кабинет','user-round'],header_favorites:['Избранное','heart'],header_toggle:['Кнопка меню','panel-left']};
    const editors = new WeakMap();
    window.ShopsBoxEditor ||= {};
    window.ShopsBoxEditor.layoutHeaderModules = headerModules;
    window.ShopsBoxEditor.layoutDocument = editor => editors.get(editor)?.state();
    window.ShopsBoxEditor.ensureHeaderGrid = (editor, surface) => editors.get(editor)?.ensureHeaderGrid(surface);
    const initialize = (editor = document.querySelector('[data-appearance-editor]'), configuration = {}) => {
    const field = editor?.querySelector('[data-layout-document]');
    if (!field) return;
    const root = editor.querySelector('[data-layout-editors]');
    const options = editor.querySelector('.section-options');
    const dialog = editor.querySelector('[data-layout-element-dialog]');
    const pageMode = configuration.page === true;
    const surfaceOptions = editor.querySelector('[data-preview-surface]')?.dataset;
    const footerTypes = new Set(JSON.parse(surfaceOptions?.footerTypes || '[]'));
    const sharedPages = Object.entries(JSON.parse(surfaceOptions?.sharedPages || '{}'));
    const sharedSurfaces = ['top', 'sidebar', 'bottom'];
    const headerSurfaces = new Set(JSON.parse(surfaceOptions?.headerSurfaces || '[]'));
    const headerDevice = surface => surface.split('-')[1];
    const isHeaderGrid = surface => headerSurfaces.has(surface) && surface.endsWith('-grid');
    const headerModes = surface => surface.endsWith('-dialog') ? ['grid','positions'] : [isHeaderGrid(surface) ? 'grid' : 'positions'];
    const placedModules = surface => new Set(state.sections.filter(section=>headerSurfaces.has(section.surface) && headerDevice(section.surface) === headerDevice(surface) && headerModes(section.surface).some(mode=>headerModes(surface).includes(mode))).flatMap(section=>section.rows.flatMap(row=>row.columns.flatMap(column=>column.elements.map(element=>element.type)))).filter(type=>Object.hasOwn(headerModules,type)));
    const allowedInPosition = (surface, type) => Object.hasOwn(headerModules,type) ? headerSurfaces.has(surface)
        && (type !== 'header_toggle' || isHeaderGrid(surface))
        : headerSurfaces.has(surface) ? !['catalog','product','cart','footer_menu'].includes(type)
        : surface === 'footer' ? footerTypes.has(type)
        : sharedSurfaces.includes(surface) ? footerTypes.has(type) && type !== 'footer_menu' : type !== 'footer_menu';
    const labels = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', categories: 'Категории', accordion: 'Аккордеон', form: 'Форма обращения', quiz:'Квиз-подбор', promotion:'Акция с промокодом', html: 'HTML', divider: 'Разделитель' };
    const icons = { heading: 'heading', text: 'type', image: 'image', button: 'mouse-pointer-2', products: 'shopping-bag', categories: 'grid-2x2', accordion: 'list', form: 'type', quiz:'layers', promotion:'ticket-percent', html: 'code', divider: 'minus' };
    Object.assign(labels,{list:'Список',quotation:'Цитата',alert:'Уведомление',code:'Код',icon:'Иконка',description_list:'Список описаний',table:'Таблица'});
    Object.assign(icons,{list:'list',quotation:'type',alert:'message-circle',code:'code',icon:'heart',description_list:'list',table:'grid-2x2'});
    Object.assign(labels,{panel:'Панель',overlay:'Изображение с наложением',grid:'Сетка карточек',gallery:'Галерея'});
    Object.assign(icons,{panel:'panel-left',overlay:'image',grid:'grid-2x2',gallery:'image'});
    Object.assign(labels,{contacts:'Контакты магазина',footer_menu:'Меню'});
    Object.assign(icons,{contacts:'smartphone',footer_menu:'list'});
    Object.entries(headerModules).forEach(([type,[label,icon]]) => { labels[type] = label; icons[type] = icon; });
    const commerceTypes = {catalog:'Каталог товаров', product:'Товар и покупка', cart:'Корзина и оформление заказа'};
    Object.assign(labels, commerceTypes);
    Object.assign(icons, {catalog:'shopping-bag', product:'shopping-bag', cart:'shopping-cart'});
    const requiredNode = key => /^shopsbox-system-(?:(?:catalog|product|cart)(?:-(?:row|column|element))?|page-content(?:-(?:row|column|heading|text))?)$/.test(key);
    const pageContent = configuration.pageContent || {};
    let iconNames=['check','heart'];
    try {const values=JSON.parse(editor.querySelector('[data-layout-icon-options]')?.value || '[]');if(Array.isArray(values)&&values.length)iconNames=values.filter(value=>typeof value==='string'&&/^[a-z0-9-]+$/.test(value));}catch{}
    const iconTitles={'arrow-down':'Стрелка вниз','arrow-left':'Стрелка влево','arrow-right':'Стрелка вправо','arrow-up':'Стрелка вверх','camera-off':'Нет фотографии','check':'Галочка','chevron-right':'Указатель вправо','code':'Код','columns-2':'Колонки','copy':'Копия','external-link':'Внешняя ссылка','eye-off':'Скрыто','eye':'Просмотр','folder':'Папка','grid-2x2':'Сетка','grip-vertical':'Перемещение','heading':'Заголовок','heart':'Сердце','history':'История','image':'Изображение','layers':'Слои','list':'Список','locate-fixed':'Расположение','lock-keyhole':'Замок','message-circle':'Сообщение','minus':'Минус','monitor':'Монитор','mouse-pointer-2':'Указатель','panel-left':'Боковая панель','pencil':'Карандаш','plus':'Плюс','redo-2':'Повторить','refresh-cw':'Обновить','settings-2':'Настройки','shopping-bag':'Пакет','shopping-cart':'Корзина','smartphone':'Телефон','tablet':'Планшет','ticket-percent':'Скидка','trash-2':'Корзина удаления','type':'Текст','undo-2':'Отменить','user-round':'Пользователь','x':'Крестик','zoom-in':'Увеличение'};
    const presets = { one: [12], two: [6, 6], wideLeft: [8, 4], wideRight: [4, 8], three: [4, 4, 4], wideCenter: [3, 6, 3], four: [3, 3, 3, 3] };
    let state;
    try { state = JSON.parse(field.value); } catch { state = null; }
    const error = text => {
        if (configuration.onError) { configuration.onError(text); return; }
        const status = editor.querySelector('[data-preview-status]');
        status.textContent = text;
        status.classList.add('is-error');
    };
    if (state?.version !== 1 || !Array.isArray(state.sections)) {
        editor.querySelectorAll('[name=appearance_action]').forEach(button => { button.disabled = true; });
        error('Версия макета не поддерживается. Обновите редактор.');
        return;
    }
    const untouchedHeaders = new Set();
    const submittedSections = () => state.sections.filter(section => !untouchedHeaders.has(section.id));
    const serialize = () => { field.value = JSON.stringify({...state, sections: submittedSections()}); };
    let selected = '';
    let responsiveDevice = editor.closest('[data-appearance-editor]')?.querySelector('[data-preview-stage]')?.dataset.previewDevice || 'desktop';
    let targetColumn = '';
    let targetBefore = '';
    let sortables = [];
    const events = new AbortController();
    let activeFrame = null;
    const boundDocuments = new WeakSet();
    editor.addEventListener('appearance:dispose', () => { sortables.forEach(item => item.destroy()); events.abort();dialog.close(); });
    const id = prefix => `${prefix}-${crypto.randomUUID().slice(0, 12)}`;
    const columns = () => state.sections.flatMap(section => section.rows.flatMap(row => row.columns));
    const columnById = key => columns().find(column => column.id === key);
    const locate = key => {
        for (const section of state.sections) {
            if (section.id === key) return { section };
            for (const row of section.rows) {
                if (row.id === key) return { section, row };
                for (const column of row.columns) {
            if (column.id === key) return { section, row, column };
            const element = column.elements.find(item => item.id === key);
            if (element) return { section, row, column, element };
                }
            }
        }
        return null;
    };
    const elementMap = () => new Map(columns().flatMap(column => column.elements.map(element => [element.id, element])));
    const blocks = () => configuration.blocks || [...editor.querySelectorAll('[data-product-block]')].map(block => ({ id: block.dataset.productBlockId, title: block.querySelector('[data-product-title]').value || 'Товары' }));
    const images = () => [...new Map([...(configuration.images || [...editor.querySelector('[data-slide-field=image_id]').options].filter(option => option.value).map(option => ({ id: option.value, label: option.textContent, url: option.dataset.imageUrl }))), ...(window.ShopsBoxEditor.mediaPicker?.images() || [])].map(item => [item.id, item])).values()];
    const el = (tag, attributes = {}, text = '') => {
        const node = document.createElement(tag);
        if (pageMode && ['input', 'select', 'textarea'].includes(tag)) node.setAttribute('form', configuration.form);
        Object.entries(attributes).forEach(([key, value]) => {
            if (value !== false && value !== null) node.setAttribute(key, value === true ? '' : String(value));
        });
        if (text) node.textContent = text;
        return node;
    };
    const icon = name => el('img', { src: `/assets/editor-icons/${name}.svg`, width: 18, height: 18, alt: '' });
    const button = (name, title, callback, text = '') => {
        const node = el('button', { type: 'button', class: text ? 'layout-command' : 'icon-button layout-tool', title, 'aria-label': title });
        node.append(icon(name));
        if (text) node.append(document.createTextNode(text));
        node.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); callback(); });
        return node;
    };
    const notify = () => { editor.dispatchEvent(new Event('appearance:sections-changed')); configuration.onChange?.(state); };
    const newColumn = span => ({ id: id('column'), span, align: 'top', elements: [] });
    const newRow = (spans = [12], gap = 24) => ({ id: id('row'), gap, columns: spans.map(newColumn) });
    const clone = node => {
        const copy = structuredClone(node);
        const renew = item => {
            item.id = id(item.type ? 'element' : (item.rows ? 'section' : (item.columns ? 'row' : 'column')));
            for (const key of ['rows', 'columns', 'elements']) if (Array.isArray(item[key])) item[key].forEach(renew);
        };
        renew(copy);
        return copy;
    };
    const controlFor = key => [...options.querySelectorAll('[data-section-control]')].find(item => item.dataset.sectionControl === key);
    const prepareInsertedHeadings = (node, replacingSection = '') => {
        const surface=pageMode?'page':node.surface || editor.querySelector('[data-preview-surface]')?.value || 'home';
        let hasH1=pageMode || surface!=='home' || editor.querySelector('[name=home_layout]')?.value!=='free' || controlFor('hero')?.querySelector('input[type=checkbox]').checked===true;
        const walk=(item,visit)=>{visit(item);for(const key of ['rows','columns','elements'])if(Array.isArray(item[key]))for(const child of item[key])walk(child,visit);};
        for(const section of state.sections){
            if(section.id===replacingSection || (section.surface || 'home')!==surface || controlFor('layout:'+section.id)?.querySelector('input[type=checkbox]').checked===false)continue;
            walk(section,item=>{if(item.type==='heading'&&item.level===1)hasH1=true;});
        }
        walk(node,item=>{if(item.type==='heading'&&item.level===1){if(hasH1)item.level=2;else hasH1=true;}});
        return node;
    };
    const syncControls = () => {
        const sections = submittedSections();
        const valid = new Set(sections.map(section => `layout:${section.id}`));
        options.querySelectorAll('[data-section-control]').forEach(control => {
            if (control.dataset.sectionControl.startsWith('layout:') && !valid.has(control.dataset.sectionControl)) control.remove();
        });
        sections.forEach(section => {
            const key = `layout:${section.id}`;
            let control = controlFor(key);
            if (!control) {
                control = el('div', { class: 'section-option', 'data-section-control': key });
                const handle = el('span', { class: 'section-drag-handle', draggable: true, title: 'Перетащить секцию' });
                handle.append(icon('grip-vertical'));
                const label = el('label');
                label.append(el('input', { type: 'checkbox', name: 'enabled_sections[]', value: key, checked: true }), el('span', { 'data-section-label': '' }));
                if (pageMode) label.querySelector('input').setAttribute('form', configuration.form);
                const position = el('select', { class: 'section-position', name: `section_positions[${key}]`, 'aria-label': 'Порядок секции' });
                if (pageMode) position.setAttribute('form', configuration.form);
                const up = el('button', { type: 'button', class: 'icon-button', 'data-section-up': '', title: 'Переместить выше', 'aria-label': 'Переместить выше' });
                const down = el('button', { type: 'button', class: 'icon-button', 'data-section-down': '', title: 'Переместить ниже', 'aria-label': 'Переместить ниже' });
                up.append(icon('arrow-up')); down.append(icon('arrow-down'));
                control.append(handle, label, position, up, down);
                options.append(control);
            }
            control.querySelector('[data-section-label]').textContent = section.label || 'Секция';
            control.dataset.templateSurface = section.surface || 'home';
            if (pageMode) {
                const toggle = control.querySelector('input[type=checkbox]');
                toggle.checked = section.enabled !== false;
                toggle.disabled = requiredNode(section.id);
            }
            const legend = [...root.querySelectorAll('[data-layout-section-editor]')].find(panel => panel.dataset.layoutSectionEditor === section.id)?.querySelector('[data-layout-label]');
            if (legend) legend.textContent = section.label || 'Секция';
        });
    };
    const commit = (mutation, render = true, focus = '') => {
        const before = structuredClone(state);
        const changedHeaders = [];
        try {
            mutation();
            if (!pageMode) for (const surface of Object.keys(commerceTypes)) {
                const key = 'shopsbox-system-' + surface, location = locate(key + '-element');
                if (location?.section.id !== key || location.section.surface !== surface || location.row?.id !== key + '-row' || location.column?.id !== key + '-column' || location.column.span !== 12 || location.element.type !== surface) throw new Error('Обязательный элемент страницы нельзя удалить или перенести.');
            }
            if (pageMode) for (const key of Object.keys(pageContent)) {
                const location = locate(key);
                if (location?.section.id !== 'shopsbox-system-page-content' || location.column?.id !== 'shopsbox-system-page-content-column' || location.column.span !== 12) throw new Error('Заголовок и текст страницы нельзя удалить или перенести из основной колонки.');
            }
            const catalogs = [...elementMap().values()].filter(element => element.type === 'catalog' && !requiredNode(element.id));
            if (catalogs.length > 1 || catalogs.some(element => (locate(element.id).section.surface || 'home') !== 'home')) throw new Error('Дополнительный каталог можно добавить только один раз на главной.');
            const previousHeaders = new Map(before.sections.filter(section => isHeaderGrid(section.surface)).map(section=>[section.id,JSON.stringify(section)]));
            for (const section of state.sections) {
                if (isHeaderGrid(section.surface) && previousHeaders.get(section.id) !== JSON.stringify(section)) changedHeaders.push(section);
            }
            const changedHeaderIds = new Set(changedHeaders.map(section=>section.id));
            const authoredSections = state.sections.filter(section => !requiredNode(section.id) && (!untouchedHeaders.has(section.id) || changedHeaderIds.has(section.id)));
            if (authoredSections.some(section => section.rows.some(row => row.columns.some(column => column.elements.some(element => !allowedInPosition(section.surface, element.type)))))) throw new Error('Этот элемент нельзя добавить в выбранную позицию.');
            const placed = new Set();
            const headerGrids = new Set();
            for (const section of authoredSections.filter(item=>headerSurfaces.has(item.surface))) {
                if (isHeaderGrid(section.surface)) {
                    if (headerGrids.has(section.surface)) throw new Error('Шапка собирается в одной секции.');
                    headerGrids.add(section.surface);
                }
                for (const element of section.rows.flatMap(row=>row.columns.flatMap(column=>column.elements))) {
                    if (!Object.hasOwn(headerModules,element.type)) continue;
                    for (const mode of headerModes(section.surface)) {
                        const key = headerDevice(section.surface) + ':' + mode + ':' + element.type;
                        if (placed.has(key)) throw new Error('В одной версии шапки модуль можно разместить только один раз.');
                        placed.add(key);
                    }
                }
            }
            if (authoredSections.length > 48 || ['home', 'catalog', 'product', 'cart', 'page', 'footer', ...sharedSurfaces, ...headerSurfaces].some(surface => authoredSections.filter(section => (section.surface || 'home') === surface).length > 16) || state.sections.some(section => section.rows.length > 6) || columns().some(column => column.elements.length > 12) || [...elementMap().keys()].filter(key => !requiredNode(key)).length > 100) throw new Error('Достигнут лимит секций, строк или элементов макета.');
            const serialized = {...state, sections:state.sections.filter(section=>!untouchedHeaders.has(section.id) || changedHeaderIds.has(section.id))};
            if (new TextEncoder().encode(JSON.stringify(serialized)).length > 131072) throw new Error('Макет слишком большой. Уменьшите объем текста.');
        } catch (exception) { state = before; renderSidebar(); notify(); error(exception.message); return false; }
        changedHeaders.forEach(section=>untouchedHeaders.delete(section.id));
        serialize();
        syncControls();
        root.querySelectorAll('[data-layout-device-visibility]').forEach(input => {
            const location = locate(input.closest('[data-layout-node]').dataset.layoutNode);
            const node = location?.element || location?.column;
            if (node) input.checked = node.responsive?.[input.dataset.layoutDeviceVisibility]?.hidden ?? node.responsive?.tablet?.hidden ?? false;
        });
        if (render) renderSidebar();
        for (const section of changedHeaders) {
            if (!section.rows.some(row=>row.columns.some(column=>column.elements.length))) continue;
            const radio = editor.querySelector('[name="chrome[header][positions]['+headerDevice(section.surface)+'][scheme]"][value=grid]');
            if (!radio || radio.checked) continue;
            radio.checked = true;
            radio.dispatchEvent(new Event('change', {bubbles:true}));
        }
        notify();
        if (focus) selectNode(focus);
        return true;
    };
    const wrapField = (label, input) => {
        const wrapper = el('label', { class: 'appearance-field layout-field' });
        wrapper.append(el('span', {}, label), input);
        return wrapper;
    };
    const textField = (label, value, update, maximum = 160, multiline = false, key = '') => {
        const input = el(multiline ? 'textarea' : 'input', { type: multiline ? null : 'text', maxlength: maximum, rows: multiline ? 4 : null, 'data-layout-field': key });
        input.value = value;
        input.addEventListener('input', () => commit(() => update(input.value), false));
        return wrapField(label, input);
    };
    const choiceField = (label, value, choices, update, key = '') => {
        const select = el('select', { 'data-layout-field': key });
        choices.forEach(([value, title]) => select.append(el('option', { value }, title)));
        select.value = String(value);
        select.addEventListener('change', () => update(select.value));
        return wrapField(label, select);
    };
    const numberField = (label, value, minimum, maximum, step, update, key = '') => {
        const input = el('input', { type: 'number', min: minimum, max: maximum, step, 'data-layout-field': key });
        input.value = value;
        input.addEventListener('change', () => { if (input.value !== '' && input.checkValidity()) commit(() => update(Number(input.value)), false); });
        return wrapField(label, input);
    };
    const checkField = (label, value, update, key = '') => {
        const wrapper = el('label', { class: 'layout-check' });
        const input = el('input', { type: 'checkbox', checked: value, 'data-layout-field': key || null });
        input.addEventListener('change', () => update(input.checked));
        wrapper.append(input, document.createTextNode(label));
        return wrapper;
    };
    const colorField = (label, value, fallback, update) => {
        const group = el('div', { class: 'layout-color' });
        const input = el('input', { type: 'color', value: value || fallback, disabled: !value, 'aria-label': label });
        input.addEventListener('input', () => commit(() => update(input.value), false));
        group.append(checkField(label + ' по стилю', !value, inherit => {
            input.disabled = inherit;
            commit(() => update(inherit ? '' : input.value), false);
        }), input);
        return group;
    };
    const imagePicker = (node, idKey, urlKey, label, removeLabel = 'Убрать изображение') => {
        const picker = el('div', { class: 'layout-image-picker' }), thumbnail = el('img', { alt: '' });
        const refresh = () => { thumbnail.src = node[urlKey] || '/assets/editor-icons/image.svg'; thumbnail.classList.toggle('is-empty', !node[urlKey]); remove.disabled = !node[idKey]; };
        const choose = button('image', label, async () => {
            const item = await window.ShopsBoxEditor.mediaPicker.pick(node[idKey] || '');
            if (!item || events.signal.aborted) return;
            if (commit(() => { node[idKey] = item.id; node[urlKey] = item.url; }, false)) refresh();
        }, label);
        choose.dataset.layoutField = idKey; choose.dataset.layoutImageChoose = '';
        const remove = button('trash-2', removeLabel, () => { if (commit(() => { node[idKey] = ''; node[urlKey] = ''; }, false)) refresh(); });
        picker.append(thumbnail, choose, remove); refresh();
        return picker;
    };
    const openPicker = (columnId, before = '') => {
        const location = locate(columnId);
        if (!location?.column) return;
        const canAddCatalog = !pageMode && (location.section.surface || 'home') === 'home' && ![...elementMap().values()].some(element => element.type === 'catalog' && !requiredNode(element.id));
        const placed = headerSurfaces.has(location.section.surface) ? placedModules(location.section.surface) : new Set();
        const choices = [...pickerChoices].filter(([type]) => allowedInPosition(location.section.surface, type) && !placed.has(type) && (type !== 'catalog' || canAddCatalog));
        const modules = choices.filter(([type])=>type !== 'header_logo' && Object.hasOwn(headerModules,type));
        if (modules.length) {
            const basic = choices.filter(choice=>!modules.includes(choice));
            const group = (title, items) => [el('h3',{class:'layout-picker-group'},title), ...items.map(([,choice])=>choice)];
            library.replaceChildren(...group('Элементы',basic),...group('Модули шапки',modules));
        } else library.replaceChildren(...choices.map(([,choice])=>choice));
        targetColumn = columnId; targetBefore = before || ''; dialog.showModal();
    };
    const deviceHeader = (group, subject) => {
        const devices = [['desktop', 'Компьютер', 'monitor'], ['tablet', 'Планшет', 'tablet'], ['mobile', 'Телефон', 'smartphone']];
        const toggle = el('div', { class: 'layout-responsive-switch', role: 'group', 'aria-label': 'Устройство для настроек ' + subject });
        for (const [device, label, image] of devices) {
            const control = button(image, label, () => {
                responsiveDevice = device;
                root.querySelectorAll('[data-layout-responsive]').forEach(node => node.dispatchEvent(new Event('appearance:responsive-device')));
                editor.closest('[data-appearance-editor]')?.dispatchEvent(new CustomEvent('appearance:preview-device', { detail: { device } }));
                group.querySelector(`[data-layout-device="${device}"]`)?.focus();
            });
            control.dataset.layoutDevice = device; control.setAttribute('aria-pressed', String(device === responsiveDevice)); toggle.append(control);
        }
        group.append(toggle, el('strong', {}, devices.find(([device]) => device === responsiveDevice)[1]));
    };
    const responsiveFields = element => {
        const group = el('div', { class: 'layout-responsive-fields', 'data-layout-responsive': '' });
        const render = () => {
            group.replaceChildren(); deviceHeader(group, 'элемента');
            const desktop = responsiveDevice === 'desktop', inherited = responsiveDevice === 'tablet' ? 'Как на компьютере' : 'Как на планшете';
            const settings = desktop ? element : element.responsive?.[responsiveDevice] || {};
            const update = (key, value) => {
                const success = commit(() => {
                    if (desktop) element[key] = ['spacing_before', 'spacing_after'].includes(key) ? Number(value) : value;
                    else {
                        element.responsive ||= {}; element.responsive[responsiveDevice] ||= {};
                        if (value === '') delete element.responsive[responsiveDevice][key];
                        else element.responsive[responsiveDevice][key] = ['spacing_before', 'spacing_after'].includes(key) ? Number(value) : value;
                        if (!Object.keys(element.responsive[responsiveDevice]).length) delete element.responsive[responsiveDevice];
                        if (!Object.keys(element.responsive).length) delete element.responsive;
                    }
                }, false);
                if (success) { render(); group.querySelector(`[data-layout-field="${key}"]`)?.focus(); }
            };
            const field = (label, key, choices) => choiceField(label, settings[key] ?? (desktop ? 0 : ''), desktop ? choices : [['', inherited], ...choices], value => update(key, value), key);
            group.append(field('Выравнивание', 'align', [['left', 'Слева'], ['center', 'По центру'], ['right', 'Справа']]));
            if (['heading', 'text'].includes(element.type)) group.append(field('Размер текста', 'size', [['small', 'Небольшой'], ['normal', 'Обычный'], ['large', 'Крупный']]));
            const spacing = [0, 8, 16, 24, 32, 48, 64].map(value => [value, value + ' px']);
            group.append(field('Отступ перед элементом', 'spacing_before', spacing), field('Отступ после элемента', 'spacing_after', spacing));
            if (!desktop) {
                const reset = button('undo-2', 'Сбросить настройки устройства', () => {
                    if (commit(() => { delete element.responsive[responsiveDevice]; if (!Object.keys(element.responsive).length) delete element.responsive; }, false)) render();
                }, 'Сбросить');
                reset.disabled = !element.responsive?.[responsiveDevice]; group.append(reset);
            }
        };
        group.addEventListener('appearance:responsive-device', render);
        render(); return group;
    };
    const responsiveRowFields = row => {
        const group = el('div', { class: 'layout-responsive-fields', 'data-layout-responsive': '', 'data-row-responsive': '' });
        const render = () => {
            group.replaceChildren(); deviceHeader(group, 'строки');
            const device = responsiveDevice, desktop = device === 'desktop', settings = row.responsive?.[device] || {};
            const update = (key, value) => {
                if (commit(() => {
                    row.responsive ||= {}; row.responsive[device] ||= {};
                    if (value === '') delete row.responsive[device][key];
                    else row.responsive[device][key] = value === 'inherit' ? value : Number(value);
                    if (!Object.keys(row.responsive[device]).length) delete row.responsive[device];
                    if (!Object.keys(row.responsive).length) delete row.responsive;
                }, false)) { render(); group.querySelector(`[data-layout-field="row-${key}"]`)?.focus(); }
            };
            if (desktop) {
                group.append(numberField('Расстояние между колонками', row.gap, 8, 32, 8, value => { row.gap = value; }, 'gap'));
                if (row.columns.length > 1) {
                    const widths = el('div', { class: 'layout-column-widths', 'data-column-widths': '' });
                    const percentage = span => new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 1 }).format(span / 12 * 100) + '%';
                    widths.append(el('strong', {}, 'Пропорции (из 12)'));
                    row.columns.forEach((column, index) => {
                        const input = el('input', { type: 'number', min: 1, max: 13 - row.columns.length, step: 1, value: column.span, 'data-column-width': column.id, 'aria-label': 'Колонка ' + (index + 1) + ': долей из 12' });
                        input.addEventListener('change', () => {
                            if (input.value === '' || !input.checkValidity()) return;
                            if (commit(() => {
                                let delta = Number(input.value) - column.span;
                                column.span = Number(input.value);
                                // Balance against the nearest columns, preserving every column and its content.
                                const neighbors = row.columns.map((_, candidate) => candidate).filter(candidate => candidate !== index).sort((a, b) => Math.abs(a - index) - Math.abs(b - index) || b - a);
                                for (const candidate of neighbors) {
                                    const neighbor = row.columns[candidate];
                                    const transfer = delta > 0 ? Math.min(delta, neighbor.span - 1) : delta;
                                    neighbor.span -= transfer; delta -= transfer;
                                    if (delta === 0) break;
                                }
                            }, false)) {
                                const preset = root.querySelector(`[data-layout-node="${row.id}"] [data-layout-field=preset]`);
                                preset.value = Object.entries(presets).find(([, spans]) => spans.join(',') === row.columns.map(column => column.span).join(','))?.[0] || 'custom';
                                widths.querySelectorAll('[data-column-width]').forEach((control, position) => {
                                    control.value = row.columns[position].span; control.nextElementSibling.textContent = percentage(row.columns[position].span);
                                });
                            }
                        });
                        const label = el('label', { class: 'layout-column-width' });
                        label.append(el('span', {}, 'Колонка ' + (index + 1)), input, el('output', {}, percentage(column.span)));
                        widths.append(label);
                    });
                    group.append(widths);
                }
            } else {
                const choices = [['', device === 'tablet' ? 'Как на компьютере' : 'Авто (1 в ряд)']];
                if (device === 'mobile') choices.push(['inherit', 'Как на планшете']);
                for (let count = 1; count <= row.columns.length; count++) choices.push([count, count + ' в ряд']);
                group.append(choiceField('Колонок в ряд', settings.columns ?? '', choices, value => update('columns', value), 'row-columns'));
                group.append(choiceField('Расстояние между колонками', settings.gap ?? '', [['', device === 'tablet' ? 'Как на компьютере' : 'Как на планшете'], ...[8, 16, 24, 32].map(value => [value, value + ' px'])], value => update('gap', value), 'row-gap'));
                const reset = button('undo-2', 'Сбросить сетку устройства', () => {
                    if (commit(() => { delete row.responsive[device]; if (!Object.keys(row.responsive).length) delete row.responsive; }, false)) render();
                }, 'Сбросить');
                reset.disabled = !row.responsive?.[device]; group.append(reset);
            }
        };
        group.addEventListener('appearance:responsive-device', render); render(); return group;
    };
    const responsiveVisibilityFields = node => {
        const group = el('div', { class: 'layout-responsive-fields' });
        for (const [device, label] of [['tablet', 'Скрыть на планшете'], ['mobile', 'Скрыть на телефоне']]) {
            const control = checkField(label, node.responsive?.[device]?.hidden ?? node.responsive?.tablet?.hidden ?? false, hidden => {
                commit(() => { node.responsive ||= {}; node.responsive[device] ||= {}; node.responsive[device].hidden = hidden; }, false);
            });
            control.querySelector('input').dataset.layoutField = 'responsive-hidden';
            control.querySelector('input').dataset.layoutDeviceVisibility = device;
            group.append(control);
        }
        return group;
    };
    const responsiveColumnFields = column => {
        const group = el('div', { class: 'layout-responsive-fields', 'data-column-responsive': '' });
        for (const [device, title] of [['tablet', 'Планшет'], ['mobile', 'Телефон']]) {
            group.append(el('strong', {}, title));
            const settings = column.responsive?.[device] || {};
            const update = (key, value) => commit(() => {
                column.responsive ||= {}; column.responsive[device] ||= {};
                if (value === '') delete column.responsive[device][key];
                else column.responsive[device][key] = key === 'hidden' ? value : Number(value);
                if (!Object.keys(column.responsive[device]).length) delete column.responsive[device];
                if (!Object.keys(column.responsive).length) delete column.responsive;
            }, false);
            group.append(choiceField('Ширина (из 12)', settings.span ?? 0, [[0, 'Авто'], ...Array.from({ length: 12 }, (_, i) => [i + 1, String(i + 1)])], value => update('span', value), 'column-' + device + '-span'));
            group.append(choiceField('Порядок', settings.order ?? '', [['', 'По умолчанию'], [0, 'Исходный'], ...[1, 2, 3, 4].map(value => [value, String(value)])], value => update('order', value), 'column-' + device + '-order'));
            const hidden = checkField('Скрыть: ' + title, settings.hidden ?? column.responsive?.tablet?.hidden ?? false, value => update('hidden', value));
            hidden.querySelector('input').dataset.layoutField = 'column-' + device + '-hidden';
            hidden.querySelector('input').dataset.layoutDeviceVisibility = device;
            group.append(hidden);
        }
        return group;
    };
    const selectNode = nodeId => {
        const location = locate(nodeId);
        if (!location) return;
        selected = nodeId;
        configuration.onSelect?.(nodeId);
        const eventName = untouchedHeaders.has(location.section.id) && editor.dataset.navigationReady === '1' ? 'appearance:navigate' : 'appearance:select-section';
        editor.dispatchEvent(new CustomEvent(eventName, { detail: { name: `layout:${location.section.id}`, node: nodeId } }));
        const target = [...root.querySelectorAll('[data-layout-node]')].find(item => item.dataset.layoutNode === nodeId);
        if (target) {
            if (target.tagName === 'DETAILS') target.open = true;
            let parent = target.parentElement;
            while (parent && parent !== root) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            target.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
        activeFrame?.contentDocument?.querySelectorAll('[data-layout-section],[data-layout-row],[data-layout-column],[data-layout-element]').forEach(node => node.classList.toggle('is-layout-selected', [node.dataset.layoutSection,node.dataset.layoutRow,node.dataset.layoutColumn,node.dataset.layoutElement].includes(nodeId)));
    };
    const shiftElement = (key, direction) => {
        const location = locate(key);
        if (!location?.element) return;
        const index = location.column.elements.indexOf(location.element);
        if (!location.column.elements[index + direction]) return;
        commit(() => { const elements = location.column.elements; [elements[index], elements[index + direction]] = [elements[index + direction], elements[index]]; }, true, key);
    };
    const duplicateElement = key => {
        const location = locate(key);
        if (!location?.element || requiredNode(key) || Object.hasOwn(commerceTypes, location.element.type)) return;
        const copy = prepareInsertedHeadings(clone(location.element));
        commit(() => location.column.elements.splice(location.column.elements.indexOf(location.element) + 1, 0, copy), true, copy.id);
    };
    const removeElement = key => {
        const location = locate(key);
        if (!location?.element || requiredNode(key) || !window.confirm('Удалить элемент?')) return;
        commit(() => location.column.elements.splice(location.column.elements.indexOf(location.element), 1));
    };
    const itemCollection = (element, fields) => {
        const group=el('div',{'data-layout-tab':'content',class:'layout-content-items'});
        element.items.forEach((item,index)=>{
            const entry=el('fieldset',{'data-content-item':item.id});entry.append(el('legend',{},'Пункт '+(index+1)));
            for(const [key,label,max,multi] of fields)entry.append(textField(label,item[key] || '',value=>{item[key]=value;},max,multi,key));
            const tools=el('div',{class:'layout-tools'}),move=delta=>commit(()=>{[element.items[index],element.items[index+delta]]=[element.items[index+delta],element.items[index]];},true,element.id);
            const up=button('arrow-up','Переместить пункт выше',()=>move(-1)),down=button('arrow-down','Переместить пункт ниже',()=>move(1));up.disabled=index===0;down.disabled=index===element.items.length-1;
            tools.append(up,down,button('trash-2','Удалить пункт',()=>commit(()=>element.items.splice(index,1),true,element.id)));entry.append(tools);group.append(entry);
        });
        const add=button('plus','Добавить пункт',()=>commit(()=>element.items.push({id:id('item'),...Object.fromEntries(fields.map(([key])=>[key,'']))}),true,element.id),'Добавить пункт');add.disabled=element.items.length>=12;group.append(add);return group;
    };
    const emptyMediaItem = () => ({title:'',meta:'',text:'',image_id:'',image_url:'',alt:'',url:'',button_label:'',style:'plain',image_position:'top',ratio:'landscape',fit:'cover',tone:'dark',overlay:0});
    const mediaContentFields = node => [
        imagePicker(node,'image_id','image_url','Выбрать изображение'),
        textField('Описание изображения (alt)',node.alt,value=>{node.alt=value;},180,false,'alt'),
        textField('Надзаголовок',node.meta,value=>{node.meta=value;},160,false,'meta'),
        textField('Заголовок',node.title,value=>{node.title=value;},160,false,'title'),
        textField('Текст',node.text,value=>{node.text=value;},4000,true,'text'),
        textField('Ссылка',node.url,value=>{node.url=value;},500,false,'url'),
        textField('Текст кнопки',node.button_label,value=>{node.button_label=value;},160,false,'button_label'),
    ];
    const renderElement = (element, column, opened) => {
        const boundContent = pageContent[element.id];
        const details = el('details', { class: 'layout-item', 'data-layout-node': element.id, 'data-element-id': element.id, open: opened.has(element.id) || selected === element.id });
        const summary = el('summary');
        const handle = el('span', { class: 'layout-element-handle', title: 'Перетащить элемент', 'aria-hidden': 'true' });
        handle.append(icon('grip-vertical'));
        summary.append(handle, icon(icons[element.type]), el('span', {}, labels[element.type]));
        const body = el('div', { class: 'layout-item-body' });
        if (Object.hasOwn(commerceTypes, element.type)) {
            details.append(summary, body);
            return details;
        }
        const tools = el('div', { class: 'layout-tools' });
        tools.append(button('arrow-up', 'Переместить элемент выше', () => shiftElement(element.id, -1)), button('arrow-down', 'Переместить элемент ниже', () => shiftElement(element.id, 1)), button('copy', 'Копировать элемент', () => duplicateElement(element.id)), button('trash-2', 'Удалить элемент', () => removeElement(element.id)));
        tools.children[0].disabled = column.elements[0] === element;
        tools.children[1].disabled = column.elements[column.elements.length - 1] === element;
        tools.children[2].disabled = column.elements.length >= 12 || elementMap().size >= 100;
        if (boundContent) { tools.children[3].remove(); tools.children[2].remove(); }
        body.append(tools);
        if (['heading', 'text'].includes(element.type)) {
            const heading = element.type === 'heading';
            const field = textField(heading ? 'Заголовок' : 'Текст', boundContent ? boundContent.value : element.text, value => {
                if (boundContent) boundContent.value = value;
                else element.text = value;
            }, boundContent ? (heading ? 180 : 60000) : (heading ? 160 : 5000), !heading, 'text');
            if (boundContent && !heading) field.querySelector('textarea').rows = 12;
            body.append(field);
            if (element.type === 'text' && !boundContent) {
                const format = choiceField('Формат текста', element.format ?? 'plain', [['plain','Обычный текст'],['html','Форматированный HTML']], value => commit(() => { element.format = value; }, false), 'format');
                format.dataset.layoutTab = 'content'; body.append(format);
            }
            if (element.type === 'heading' && !boundContent) {
                const allowH1 = (!pageMode && (locate(element.id)?.section.surface || 'home') === 'home' && editor.closest('[data-appearance-editor]')?.querySelector('[name=home_layout]')?.value === 'free') || element.level === 1;
                body.append(choiceField('Уровень заголовка', element.level, (allowH1 ? [1, 2, 3, 4] : [2, 3, 4]).map(level => [level, 'H' + level]), value => commit(() => { element.level = Number(value); }, false), 'level'));
            }
            body.append(colorField('Цвет текста', element.color, '#10263d', value => { element.color = value; }));
            body.append(choiceField('Насыщенность шрифта',element.font_weight ?? '',[['','По стилю'],[300,'Тонкий'],[400,'Обычный'],[500,'Средний'],[600,'Полужирный'],[700,'Жирный'],[800,'Очень жирный']],value=>commit(()=>{if(value)element.font_weight=Number(value);else delete element.font_weight;},false),'font_weight'));
        } else if (element.type === 'image') {
            body.append(imagePicker(element, 'image_id', 'image_url', 'Выбрать изображение'));
            const mobileImage = imagePicker(element, 'mobile_image_id', 'mobile_image_url', 'Выбрать мобильное изображение', 'Использовать основное изображение');
            mobileImage.dataset.layoutTab = 'content'; body.append(mobileImage);
            const alt = textField('Описание изображения (alt)', element.alt, value => { element.alt = value; }, 180, false, 'alt');
            alt.querySelector('input').disabled = element.decorative === true; body.append(alt);
            const decorative = checkField('Декоративное изображение (как часть дизайнерской задумки)', element.decorative === true, value => {
                if (commit(() => { if (value) element.decorative = true; else delete element.decorative; }, false)) alt.querySelector('input').disabled = value;
            });
            decorative.querySelector('input').dataset.layoutField = 'decorative'; body.append(decorative);
            body.append(choiceField('Пропорции', element.ratio, [['auto', 'Исходные'], ['square', 'Квадрат'], ['landscape', 'Горизонтальные'], ['portrait', 'Вертикальные']], value => commit(() => { element.ratio = value; }, false), 'ratio'));
            body.append(choiceField('Заполнение', element.fit, [['cover', 'Заполнить'], ['contain', 'Вписать']], value => commit(() => { element.fit = value; }, false), 'fit'));
            body.append(numberField('Максимальная ширина, px', element.max_width ?? 0, 0, 1600, 1, value => { element.max_width = value; }, 'max_width'));
        } else if (element.type === 'button') {
            body.append(textField('Текст кнопки', element.label, value => { element.label = value; }, 60, false, 'label'));
            body.append(textField('Ссылка', element.url, value => { element.url = value; }, 500, false, 'url'));
            body.append(choiceField('Вид кнопки', element.style, [['primary', 'Основная'], ['secondary', 'Дополнительная'], ['link', 'Ссылка']], value => commit(() => { element.style = value; }, false), 'style'));
            body.append(checkField('Открывать в новой вкладке', element.new_tab, value => commit(() => { element.new_tab = value; }, false)));
        } else if (element.type === 'footer_menu') {
            body.append(button('list', 'Открыть меню подвала', () => editor.dispatchEvent(new Event('appearance:open-footer-menu')), 'Открыть меню подвала'));
        } else if (element.type === 'header_toggle') {
            body.append(button('panel-left', 'Редактировать панель', () => editor.dispatchEvent(new CustomEvent('appearance:open-header-dialog',{detail:{surface:locate(element.id).section.surface}})), 'Редактировать панель'));
        } else if (element.type === 'contacts') {
            body.append(textField('Заголовок', element.title ?? '', value => { element.title = value; }, 160, false, 'title'));
            for (const [key,label] of [['show_phone','Показывать основной телефон'],['show_email','Показывать email'],['show_address','Показывать адрес']]) {
                const toggle = checkField(label, element[key] !== false, value => commit(() => { element[key] = value; }, false), key);
                toggle.dataset.layoutTab = 'content'; body.append(toggle);
            }
            const phones = el('div', {class:'layout-contact-phones','data-layout-tab':'content'});
            (element.extra_phones || []).forEach((phone,index) => {
                const row = el('div',{class:'layout-contact-phone'});
                const field = textField('Дополнительный телефон '+(index+1),phone,value=>{element.extra_phones[index]=value;},45,false,'extra_phone');
                field.querySelector('input').inputMode = 'tel';
                row.append(field,button('trash-2','Удалить дополнительный телефон '+(index+1),()=>commit(()=>element.extra_phones.splice(index,1),true,element.id)));
                phones.append(row);
            });
            const addPhone = button('plus','Добавить номер телефона',()=>commit(()=>{(element.extra_phones ||= []).push('');},true,element.id),'Добавить номер телефона');
            addPhone.disabled = (element.extra_phones?.length || 0) >= 6;
            phones.append(addPhone);
            body.append(phones);
            const gap = numberField('Расстояние между контактами, px',element.contact_gap ?? 12,0,48,1,value=>{element.contact_gap=value;},'contact_gap');
            gap.dataset.layoutTab = 'settings'; body.append(gap);
        } else if (element.type === 'categories') {
            body.append(textField('Заголовок', element.title || '', value => { element.title = value; }, 160, false, 'title'));
            if(!pageMode)body.append(button('image','Изображения категорий',()=>editor.dispatchEvent(new CustomEvent('appearance:select-section',{detail:{name:'categories'}})),'Изображения категорий'));
            body.append(choiceField('Колонок', element.columns, [1,2,3,4].map(value=>[value,String(value)]), value=>commit(()=>{element.columns=Number(value);},false), 'columns'));
            body.append(choiceField('Колонок на телефоне', element.mobile_columns, [[1,'1'],[2,'2']], value=>commit(()=>{element.mobile_columns=Number(value);},false), 'mobile_columns'));
            body.append(choiceField('Пропорции изображений', element.image_ratio, [['square','Квадрат'],['portrait','Вертикальные'],['landscape','Горизонтальные']], value=>commit(()=>{element.image_ratio=value;},false), 'image_ratio'));
            body.append(choiceField('Заполнение изображений', element.image_fit, [['cover','Заполнить'],['contain','Вписать']], value=>commit(()=>{element.image_fit=value;},false), 'image_fit'));
        } else if (element.type === 'accordion') {
            const items=el('div',{'data-layout-tab':'content',class:'layout-accordion-items'});
            element.items.forEach((item,index)=>{
                const group=el('fieldset',{'data-accordion-item':item.id});group.append(el('legend',{},'Пункт '+(index+1)));
                group.append(textField('Заголовок',item.title,value=>{item.title=value;},160,false,'title'),textField('Текст',item.text,value=>{item.text=value;},4000,true,'text'));
                const tools=el('div',{class:'layout-tools'});
                const move=delta=>commit(()=>{[element.items[index],element.items[index+delta]]=[element.items[index+delta],element.items[index]];},true,element.id);
                const up=button('arrow-up','Переместить пункт выше',()=>move(-1)),down=button('arrow-down','Переместить пункт ниже',()=>move(1));
                up.disabled=index===0;down.disabled=index===element.items.length-1;
                tools.append(up,down,button('trash-2','Удалить пункт',()=>commit(()=>element.items.splice(index,1),true,element.id)));group.append(tools);items.append(group);
            });
            const add=button('plus','Добавить пункт',()=>commit(()=>element.items.push({id:id('item'),title:'',text:''}),true,element.id),'Добавить пункт');add.disabled=element.items.length>=12;
            items.append(add);body.append(items);
        } else if (['panel','overlay','grid','gallery'].includes(element.type)) {
            if(['panel','overlay'].includes(element.type))body.append(...mediaContentFields(element));
            else {
                const items=el('div',{'data-layout-tab':'content',class:'layout-media-items-editor'});
                element.items.forEach((item,index)=>{
                    const group=el('fieldset',{'data-media-item-editor':item.id});group.append(el('legend',{},'Карточка '+(index+1)),...mediaContentFields(item));
                    const move=delta=>commit(()=>{[element.items[index],element.items[index+delta]]=[element.items[index+delta],element.items[index]];},true,element.id);
                    const up=button('arrow-up','Переместить карточку выше',()=>move(-1)),down=button('arrow-down','Переместить карточку ниже',()=>move(1)),copy=button('copy','Копировать карточку',()=>commit(()=>element.items.splice(index+1,0,{...structuredClone(item),id:id('item')}),true,element.id));
                    up.disabled=index===0;down.disabled=index===element.items.length-1;copy.disabled=element.items.length>=24;
                    const tools=el('div',{class:'layout-tools'});tools.append(up,down,copy,button('trash-2','Удалить карточку',()=>commit(()=>element.items.splice(index,1),true,element.id)));group.append(tools);items.append(group);
                });
                const add=button('plus','Добавить карточку',()=>commit(()=>element.items.push({id:id('item'),...emptyMediaItem()}),true,element.id),'Добавить карточку');add.disabled=element.items.length>=24;items.append(add);body.append(items);
                body.append(choiceField('Колонок',element.columns,[1,2,3,4].map(value=>[value,String(value)]),value=>commit(()=>{element.columns=Number(value);},false),'columns'));
                body.append(choiceField('Колонок на телефоне',element.mobile_columns,[[1,'1'],[2,'2']],value=>commit(()=>{element.mobile_columns=Number(value);},false),'mobile_columns'));
            }
            body.append(choiceField('Пропорции изображений',element.ratio,[['square','Квадрат'],['landscape','Горизонтальные'],['portrait','Вертикальные']],value=>commit(()=>{element.ratio=value;},false),'ratio'));
            body.append(choiceField('Заполнение изображений',element.fit,[['cover','Заполнить'],['contain','Вписать']],value=>commit(()=>{element.fit=value;},false),'fit'));
            body.append(choiceField('Оформление карточек',element.style,[['plain','Без рамки'],['card','Карточка']],value=>commit(()=>{element.style=value;},false),'media_style'));
            if(['panel','overlay'].includes(element.type))body.append(choiceField('Положение изображения',element.image_position,[['top','Сверху'],['left','Слева'],['right','Справа']],value=>commit(()=>{element.image_position=value;},false),'image_position'));
            if(element.type==='overlay')body.append(choiceField('Цвет текста',element.tone,[['dark','Тёмный'],['light','Светлый']],value=>commit(()=>{element.tone=value;},false),'tone'),numberField('Непрозрачность наложения, %',element.overlay,0,90,1,value=>{element.overlay=value;},'overlay'));
        } else if (element.type === 'list' || element.type === 'description_list') {
            body.append(itemCollection(element,element.type==='list'?[['text','Текст',1000,true],['url','Ссылка',500,false]]:[['title','Название',160,false],['text','Описание',4000,true]]));
            if(element.type==='list')body.append(choiceField('Оформление списка',element.style,[['plain','Без маркеров'],['bullet','Маркеры'],['numbered','Нумерация']],value=>commit(()=>{element.style=value;},false),'list_style'));
            else body.append(choiceField('Расположение',element.layout,[['stacked','Друг под другом'],['horizontal','Название слева']],value=>commit(()=>{element.layout=value;},false),'description_layout'));
        } else if (element.type === 'quotation') {
            body.append(textField('Цитата',element.text,value=>{element.text=value;},4000,true,'text'),textField('Автор',element.author,value=>{element.author=value;},160,false,'author'));
        } else if (element.type === 'alert') {
            body.append(textField('Текст',element.text,value=>{element.text=value;},4000,true,'text'),choiceField('Тип уведомления',element.tone,[['info','Информация'],['success','Успех'],['warning','Предупреждение'],['danger','Ошибка']],value=>commit(()=>{element.tone=value;},false),'tone'));
        } else if (element.type === 'code') {
            body.append(textField('Код',element.code,value=>{element.code=value;},16000,true,'code'),choiceField('Язык',element.language,['plain','html','css','javascript','php','json'].map(value=>[value,value==='plain'?'Текст':value.toUpperCase()]),value=>commit(()=>{element.language=value;},false),'language'));
        } else if (element.type === 'icon') {
            const choices=el('div',{'data-layout-tab':'content',class:'layout-icon-options',role:'group','aria-label':'Иконка'});
            for(const name of iconNames){const choice=button(name,iconTitles[name] || name,()=>{if(commit(()=>{element.icon=name;},false))for(const item of choices.children)item.setAttribute('aria-pressed',String(item.dataset.iconChoice===name));});choice.dataset.iconChoice=name;choice.setAttribute('aria-pressed',String(element.icon===name));choices.append(choice);}body.append(choices);
            body.append(choiceField('Размер',element.size,[24,32,48,64].map(value=>[value,value+' px']),value=>commit(()=>{element.size=Number(value);},false),'icon_size'));
            body.append(colorField('Цвет',element.color,'#10263d',value=>{element.color=value;}),textField('Ссылка',element.url,value=>{element.url=value;},500,false,'url'));
        } else if (element.type === 'table') {
            const content=el('div',{'data-layout-tab':'content',class:'layout-table-editor'});
            element.columns.forEach((column,index)=>{
                const entry=el('fieldset',{'data-table-column':column.id});entry.append(textField('Столбец '+(index+1),column.title,value=>{column.title=value;},120,false,'title'));
                const remove=button('trash-2','Удалить столбец',()=>commit(()=>{element.columns.splice(index,1);element.rows.forEach(row=>row.cells.splice(index,1));},true,element.id));entry.append(remove);content.append(entry);
            });
            const addColumn=button('plus','Добавить столбец',()=>commit(()=>{element.columns.push({id:id('column'),title:''});element.rows.forEach(row=>row.cells.push(''));},true,element.id),'Добавить столбец');addColumn.disabled=element.columns.length>=6;content.append(addColumn);
            element.rows.forEach((row,index)=>{
                const entry=el('fieldset',{'data-table-row':row.id});entry.append(el('legend',{},'Строка '+(index+1)));
                element.columns.forEach((column,cellIndex)=>entry.append(textField(column.title || 'Ячейка '+(cellIndex+1),row.cells[cellIndex] ?? '',value=>{row.cells=element.columns.map((_,index)=>index===cellIndex?value:row.cells[index] ?? '');},1000,true,'table_cell')));
                const move=delta=>commit(()=>{[element.rows[index],element.rows[index+delta]]=[element.rows[index+delta],element.rows[index]];},true,element.id);
                const up=button('arrow-up','Переместить строку выше',()=>move(-1)),down=button('arrow-down','Переместить строку ниже',()=>move(1));up.disabled=index===0;down.disabled=index===element.rows.length-1;
                const tools=el('div',{class:'layout-tools'});tools.append(up,down,button('trash-2','Удалить строку таблицы',()=>commit(()=>element.rows.splice(index,1),true,element.id)));entry.append(tools);content.append(entry);
            });
            const addRow=button('plus','Добавить строку таблицы',()=>commit(()=>element.rows.push({id:id('row'),cells:element.columns.map(()=> '')}),true,element.id),'Добавить строку');addRow.disabled=!element.columns.length || element.rows.length>=20;content.append(addRow);body.append(content);
            body.append(checkField('Чередовать фон строк',element.striped,value=>commit(()=>{element.striped=value;},false)));
        } else if (element.type === 'form' || element.type==='quiz') {
            body.append(choiceField('Размещение', element.display || 'inline', [['inline', 'На странице'], ['popup', 'По кнопке']], value => commit(() => { element.display = value; }, true, element.id), 'display'));
            if (element.display === 'popup') body.append(textField('Кнопка открытия', element.trigger_label || 'Оставить заявку', value => { element.trigger_label = value; }, 60, false, 'trigger_label'));
            if(element.type==='form') body.append(choiceField('Тип формы', element.kind, [['inquiry', 'Заявка'], ['question', 'Вопрос о товаре'], ['callback', 'Жду звонка']], value => commit(() => { element.kind = value; }, false), 'kind'));
            body.append(textField('Заголовок', element.title, value => { element.title = value; }, 120, false, 'title'));
            body.append(textField('Текст', element.description, value => { element.description = value; }, 400, true, 'description'));
            body.append(textField('Текст кнопки', element.submit_label, value => { element.submit_label = value; }, 60, false, 'submit_label'));
            if(element.type==='quiz') {
                const questions=el('div',{class:'layout-quiz-questions'});questions.append(el('h4',{},'Вопросы'));
                element.questions.forEach((question,index)=>{
                    const group=el('fieldset',{'data-quiz-question-editor':question.id});group.append(el('legend',{},'Вопрос '+(index+1)));
                    group.append(textField('Вопрос',question.title,value=>{question.title=value;},160,false,'questions'));
                    const tools=el('div',{class:'layout-tools'});
                    const move=(delta)=>commit(()=>{[element.questions[index],element.questions[index+delta]]=[element.questions[index+delta],element.questions[index]];},true,element.id);
                    const up=button('arrow-up','Переместить вопрос выше',()=>move(-1)),down=button('arrow-down','Переместить вопрос ниже',()=>move(1)),remove=button('trash-2','Удалить вопрос',()=>commit(()=>element.questions.splice(index,1),true,element.id));
                    up.disabled=index===0;down.disabled=index===element.questions.length-1;remove.disabled=element.questions.length===1;tools.append(up,down,remove);group.append(tools);
                    question.options.forEach((option,optionIndex)=>{
                        const row=el('div',{class:'layout-quiz-answer'});row.append(textField('Ответ '+(optionIndex+1),option.label,value=>{option.label=value;},120,false,'questions'));
                        const remove=button('trash-2','Удалить ответ '+(optionIndex+1),()=>commit(()=>question.options.splice(optionIndex,1),true,element.id));remove.disabled=question.options.length===2;row.append(remove);group.append(row);
                    });
                    const add=button('plus','Добавить ответ',()=>commit(()=>question.options.push({id:id('answer'),label:'Ответ '+(question.options.length+1)}),true,element.id),'Добавить ответ');add.disabled=question.options.length>=6;group.append(add);questions.append(group);
                });
                const add=button('plus','Добавить вопрос',()=>commit(()=>element.questions.push({id:id('question'),title:'Новый вопрос',options:[{id:id('answer'),label:'Ответ 1'},{id:id('answer'),label:'Ответ 2'}]}),true,element.id),'Добавить вопрос');add.disabled=element.questions.length>=6;questions.append(add);body.append(questions);
            }
            body.append(textField('Адрес страницы политики', element.privacy_slug, value => { element.privacy_slug = value; }, 64, false, 'privacy_slug'));
            body.append(textField('Адрес страницы согласия', element.consent_slug, value => { element.consent_slug = value; }, 64, false, 'consent_slug'));
            body.append(checkField('Принимать обращения', element.enabled !== false, value => commit(() => { element.enabled = value; }, false)));
        } else if (element.type === 'promotion') {
            body.append(textField('Заголовок',element.title,value=>{element.title=value;},120,false,'title'));
            body.append(textField('Текст',element.text,value=>{element.text=value;},400,true,'text'));
            body.append(textField('Промокод',element.coupon_code,value=>{element.coupon_code=value;},40,false,'coupon_code'));
            body.append(textField('Кнопка',element.button_label,value=>{element.button_label=value;},60,false,'button_label'));
            body.append(textField('Ссылка кнопки',element.button_url,value=>{element.button_url=value;},500,false,'button_url'));
            body.append(checkField('Таймер до окончания промокода',element.show_timer!==false,value=>commit(()=>{element.show_timer=value;},false)));
        } else if (element.type === 'html') {
            body.append(textField('HTML', element.html, value => { element.html = value; }, 16000, true, 'html'));
            body.append(numberField('Высота блока', element.height, 80, 1200, 1, value => { element.height = value; }, 'height'));
        } else if (element.type === 'divider') {
            body.append(colorField('Цвет линии', element.color, '#d9e0e8', value => { element.color = value; }));
        } else {
            const choices = blocks().map(block => [block.id, block.title]);
            if (!choices.some(([key]) => key === element.block_id)) choices.unshift([element.block_id, 'Удаленная подборка']);
            body.append(choiceField('Товарная подборка', element.block_id, choices, value => commit(() => { element.block_id = value; }, false), 'block_id'));
            if (!pageMode) body.append(button('settings-2','Настроить подборку',()=>editor.dispatchEvent(new CustomEvent('appearance:select-section',{detail:{name:'product:'+element.block_id}})),'Настроить подборку'));
            body.append(numberField('Карточек в ряд', element.columns, 1, 5, 1, value => { element.columns = value; }, 'columns'));
            body.append(choiceField('Вид подборки', element.layout, [['grid', 'Сетка'], ['carousel', 'Карусель']], value => commit(() => { element.layout = value; }, false), 'layout'));
        }
        body.append(responsiveFields(element));
        if (!boundContent) body.append(responsiveVisibilityFields(element));
        details.append(summary, body);
        return details;
    };
    const updateFromLists = (lists, attribute) => {
        const map = elementMap();
        const changes = [...lists].map(list => [columnById(list.dataset.layoutColumn || list.dataset.columnId), [...list.children].filter(child => child.hasAttribute(attribute)).map(child => map.get(child.getAttribute(attribute)))]);
        commit(() => changes.forEach(([column, elements]) => { if (column) column.elements = elements.filter(Boolean); }));
    };
    const dragStart = () => editor.dispatchEvent(new Event('appearance:drag-start'));
    const dragEnd = () => editor.dispatchEvent(new Event('appearance:drag-end'));
    const renderSidebar = () => {
        const opened = new Set([...root.querySelectorAll('details[open]')].map(item => item.dataset.layoutNode));
        const expanded = new Set([...root.querySelectorAll('[data-layout-section-editor]:not(.is-collapsed)')].map(panel => panel.dataset.layoutSectionEditor));
        sortables.forEach(sortable => sortable.destroy()); sortables = [];
        root.replaceChildren();
        state.sections.forEach(section => {
            const panel = el('fieldset', { class: 'appearance-group', 'data-layout-section-editor': section.id, 'data-layout-node': section.id, 'data-config-section': `layout:${section.id}`, 'data-editor-panel': 'layout' });
            panel.dataset.templateSurface = section.surface || 'home';
            const legend = el('legend'); legend.append(el('span', { 'data-layout-label': '' }, section.label || 'Секция'));
            panel.append(legend);
            const tools = el('div', { class: 'layout-tools' });
            tools.append(button('copy', 'Копировать секцию', () => {
                const copy = prepareInsertedHeadings(clone(section)); copy.label = (section.label + ' - копия').slice(0, 80);
                if (!commit(() => state.sections.splice(state.sections.indexOf(section) + 1, 0, copy))) return;
                const previous = controlFor(`layout:${section.id}`);
                options.insertBefore(controlFor(`layout:${copy.id}`), previous.nextElementSibling); notify();
            }), button('trash-2', 'Удалить секцию', () => {
                if (window.confirm('Удалить секцию со всеми строками и элементами?')) commit(() => state.sections.splice(state.sections.indexOf(section), 1));
            }));
            if(section.source_preset) {
                const reset=button('refresh-cw','Вернуть исходную секцию',async()=>{
                    if(!window.confirm('Заменить содержимое и оформление этой секции исходной заготовкой?'))return;
                    reset.disabled=true;
                    try {
                        const original=clone(await window.ShopsBoxEditor.readySectionLibrary.original(section.source_preset.id));
                        if(events.signal.aborted)return;
                        original.id=section.id;original.source_preset=structuredClone(section.source_preset);
                        for(const key of ['surface','placement','visibility','enabled'])if(Object.hasOwn(section,key))original[key]=section[key];
                        prepareInsertedHeadings(original,section.id);
                        original.rows.forEach(row=>row.columns.forEach(column=>column.elements.forEach(element=>{if(element.type==='products'&&element.block_id==='@first'){if(!blocks().length)throw new Error('Сначала добавьте товарную подборку.');element.block_id=blocks()[0].id;}})));
                        commit(()=>state.sections.splice(state.sections.indexOf(section),1,original),true,section.id);
                    }catch(failure){if(failure.name!=='AbortError')error(failure.message);}finally{reset.disabled=false;}
                });
                reset.dataset.layoutResetPreset=section.id;tools.append(reset);
            }
            if (!isHeaderGrid(section.surface)) panel.append(tools, textField('Название секции', section.label, value => { section.label = value; }, 80, false, 'section-label'));
            tools.children[0].disabled = requiredNode(section.id) || state.sections.filter(item => !requiredNode(item.id) && (item.surface || 'home') === (section.surface || 'home')).length >= 16;
            tools.children[1].disabled = requiredNode(section.id);
            if (!pageMode && !['footer', ...sharedSurfaces].includes(section.surface) && !headerSurfaces.has(section.surface) && !requiredNode(section.id)) panel.append(choiceField('Страница', section.surface || 'home', [['home', 'Главная'], ['catalog', 'Каталог'], ['product', 'Товар'], ['cart', 'Корзина']], value => {
                if (commit(() => { section.surface = value; section.placement ||= 'after'; section.visibility ||= 'first'; })) {
                    const surface = editor.querySelector('[data-preview-surface]'); surface.value = value; surface.dispatchEvent(new Event('change'));
                }
            }, 'surface'));
            if (sharedSurfaces.includes(section.surface)) {
                const assignment = el('fieldset', {'data-layout-tab': 'settings', 'data-position-assignment': ''});
                assignment.append(el('legend', {}, 'На каких страницах показывать'));
                const options = el('div', {class: 'layout-position-pages'});
                for (const [key,label] of sharedPages) {
                    const check = checkField(label, section.pages?.includes(key) === true, enabled => commit(() => {
                        const selected = new Set(section.pages || []);
                        if (enabled) selected.add(key); else selected.delete(key);
                        section.pages = sharedPages.map(([id]) => id).filter(id => selected.has(id));
                    }, false));
                    check.querySelector('input').dataset.positionPage = key;
                    options.append(check);
                }
                assignment.append(options);
                panel.append(assignment);
            }
            if (section.surface && !['home', 'footer', ...sharedSurfaces].includes(section.surface) && !headerSurfaces.has(section.surface) && !requiredNode(section.id)) {
                panel.append(choiceField(pageMode ? 'Положение секции' : 'Положение относительно компонента', section.placement || 'after', [['before', pageMode ? 'Над основным текстом' : 'Над компонентом'], ['after', pageMode ? 'Под основным текстом' : 'Под компонентом']], value => commit(() => { section.placement = value; }, false), 'placement'));
                if (section.surface === 'catalog') panel.append(choiceField('Показывать', section.visibility || 'first', [['first', 'Только на первой странице'], ['all', 'На всех страницах']], value => commit(() => { section.visibility = value; }, false), 'visibility'));
            }
            panel.append(colorField('Фон', section.background, '#ffffff', value => { section.background = value; }));
            panel.append(imagePicker(section, 'background_image_id', 'background_image_url', 'Фоновое изображение'));
            panel.append(imagePicker(section, 'mobile_background_image_id', 'mobile_background_image_url', 'Фон на телефоне'));
            panel.append(choiceField('Положение фона', section.background_position ?? 'center', [['center', 'По центру'], ['top', 'Сверху'], ['bottom', 'Снизу'], ['left', 'Слева'], ['right', 'Справа']], value => commit(() => { section.background_position = value; }, false), 'background_position'));
            panel.append(choiceField('Положение фона на телефоне',section.mobile_background_position ?? '',[['','Как на компьютере'],['center','По центру'],['top','Сверху'],['bottom','Снизу'],['left','Слева'],['right','Справа']],value=>commit(()=>{if(value)section.mobile_background_position=value;else delete section.mobile_background_position;},false),'mobile_background_position'));
            panel.append(choiceField('Положение содержимого по высоте', section.vertical_alignment ?? 'center', [['top','Сверху'],['center','По центру'],['bottom','Снизу']], value=>commit(()=>{section.vertical_alignment=value;},false), 'vertical_alignment'));
            panel.append(numberField('Непрозрачность наложения, %', section.background_overlay ?? 0, 0, 90, 1, value => { section.background_overlay = value; }, 'background_overlay'));
            panel.append(choiceField('Цвет наложения',section.background_overlay_tone ?? 'dark',[['dark','Тёмный'],['light','Светлый']],value=>commit(()=>{section.background_overlay_tone=value;},false),'background_overlay_tone'));
            const mobileOverlay=numberField('Непрозрачность на телефоне, %',section.mobile_background_overlay ?? section.background_overlay ?? 0,0,90,1,value=>{section.mobile_background_overlay=value;},'mobile_background_overlay');
            mobileOverlay.querySelector('input').disabled=section.mobile_background_overlay===undefined;
            panel.append(checkField('Наложение на телефоне как на компьютере',section.mobile_background_overlay===undefined,value=>{mobileOverlay.querySelector('input').disabled=value;commit(()=>{if(value)delete section.mobile_background_overlay;else section.mobile_background_overlay=Number(mobileOverlay.querySelector('input').value);},false);}),mobileOverlay);
            panel.append(choiceField('Цвет наложения на телефоне',section.mobile_background_overlay_tone ?? '',[['','Как на компьютере'],['dark','Тёмный'],['light','Светлый']],value=>commit(()=>{if(value)section.mobile_background_overlay_tone=value;else delete section.mobile_background_overlay_tone;},false),'mobile_background_overlay_tone'));
            panel.append(choiceField('Цвет текста', section.text_tone ?? 'auto', [['auto', 'По стилю'], ['light', 'Светлый'], ['dark', 'Тёмный']], value => commit(() => { section.text_tone = value; }, false), 'text_tone'));
            panel.append(choiceField('Минимальная высота', section.min_height ?? 'auto', [['auto', 'По содержимому'], ['compact', 'Компактная'], ['regular', 'Обычная'], ['tall', 'Высокая'], ['viewport', 'По высоте экрана']], value => commit(() => { section.min_height = value; }, false), 'min_height'));
            panel.append(choiceField('Ширина содержимого', section.content_width ?? 'inherit', [['inherit', 'По стилю'], ['narrow', 'Узкая'], ['standard', 'Стандартная'], ['wide', 'Широкая'], ['full', 'На всю ширину']], value => commit(() => { section.content_width = value; }, false), 'content_width'));
            const padding = numberField('Отступы сверху и снизу', section.padding ?? 32, 0, 64, 16, value => { section.padding = value; }, 'padding');
            padding.querySelector('input').disabled = section.padding === null;
            panel.append(checkField('Отступы по стилю', section.padding === null, value => {
                padding.querySelector('input').disabled = value;
                commit(() => { section.padding = value ? null : Number(padding.querySelector('input').value); }, false);
            }), padding);
            section.rows.forEach((row, rowIndex) => {
                const rowDetails = el('details', { class: 'layout-row-editor', 'data-layout-node': row.id, open: opened.has(row.id) || rowIndex === 0 });
                rowDetails.append(el('summary', {}, 'Строка ' + (rowIndex + 1)));
                const rowBody = el('div', { class: 'layout-row-body' });
                const rowTools = el('div', { class: 'layout-tools' });
                rowTools.append(button('arrow-up', 'Строку выше', () => {
                    if (rowIndex > 0) commit(() => { [section.rows[rowIndex - 1], section.rows[rowIndex]] = [row, section.rows[rowIndex - 1]]; });
                }), button('arrow-down', 'Строку ниже', () => {
                    if (rowIndex < section.rows.length - 1) commit(() => { [section.rows[rowIndex + 1], section.rows[rowIndex]] = [row, section.rows[rowIndex + 1]]; });
                }), button('copy', 'Копировать строку', () => commit(() => section.rows.splice(rowIndex + 1, 0, prepareInsertedHeadings(clone(row))))), button('trash-2', 'Удалить строку', () => {
                    if (section.rows.length > 1 && window.confirm('Удалить строку с элементами?')) commit(() => section.rows.splice(rowIndex, 1));
                }));
                rowTools.children[0].disabled = rowIndex === 0;
                rowTools.children[1].disabled = rowIndex === section.rows.length - 1;
                rowTools.children[2].disabled = requiredNode(row.id) || section.rows.length >= 6;
                rowTools.children[3].disabled = requiredNode(row.id) || section.rows.length === 1;
                const currentPreset = Object.entries(presets).find(([, spans]) => spans.join(',') === row.columns.map(column => column.span).join(','))?.[0] || 'custom';
                const composition = choiceField('Состав строки', currentPreset, [['one', '1 колонка'], ['two', '2 колонки поровну'], ['wideLeft', '2 колонки (2:1)'], ['wideRight', '2 колонки (1:2)'], ['three', '3 колонки'], ['wideCenter','3 колонки с широким центром'], ['four', '4 колонки'], ['custom', 'Свои пропорции']], key => {
                    if (!presets[key]) return;
                    commit(() => {
                        const spans = presets[key];
                        const extra = row.columns.slice(spans.length).flatMap(column => column.elements);
                        row.columns = spans.map((span, i) => row.columns[i] ? { ...row.columns[i], span } : newColumn(span));
                        for (const settings of Object.values(row.responsive || {})) if (typeof settings.columns === 'number') settings.columns = Math.min(settings.columns, spans.length);
                        for (const element of extra) {
                            const destination = row.columns.find(column => column.elements.length < 12);
                            if (!destination) throw new Error('Сначала переместите часть элементов в другую строку.');
                            destination.elements.push(element);
                        }
                    });
                }, 'preset');
                composition.querySelector('option[value=custom]').disabled = true;
                rowBody.append(rowTools);
                if (!requiredNode(row.id)) rowBody.append(composition, responsiveRowFields(row));
                row.columns.forEach((column, columnIndex) => {
                    const columnEditor = el('section', { class: 'layout-column-editor', 'data-layout-node': column.id });
                    columnEditor.append(el('h4', {}, 'Колонка ' + (columnIndex + 1)), choiceField('Содержимое по высоте', column.align, [['top', 'Сверху'], ['center', 'По центру'], ['bottom', 'Снизу']], value => commit(() => { column.align = value; }, false), 'column-align'));
                    columnEditor.append(colorField('Фон колонки', column.background ?? '', '#ffffff', value => { column.background = value; }));
                    const backgroundPicker = imagePicker(column, 'background_image_id', 'background_image_url', 'Фон колонки');
                    backgroundPicker.dataset.layoutTab = 'settings'; columnEditor.append(backgroundPicker);
                    columnEditor.append(choiceField('Внутренние отступы', column.padding ?? '', [['', 'По умолчанию'], ...[0, 16, 32, 48, 64].map(value => [value, value + ' px'])], value => commit(() => {
                        if (value === '') delete column.padding; else column.padding = Number(value);
                    }, false), 'column-padding'));
                    columnEditor.append(choiceField('Минимальная высота', column.min_height ?? 'auto', [['auto', 'По содержимому'], ['compact', 'Компактная'], ['regular', 'Обычная'], ['tall', 'Высокая']], value => commit(() => { column.min_height = value; }, false), 'column-min-height'));
                    if (!requiredNode(column.id)) columnEditor.append(responsiveColumnFields(column));
                    const list = el('div', { class: 'layout-element-list', 'data-column-id': column.id });
                    column.elements.forEach(element => list.append(renderElement(element, column, opened)));
                    columnEditor.append(list, button('plus', 'Добавить элемент', () => openPicker(column.id), 'Добавить элемент'));
                    rowBody.append(columnEditor);
                    sortables.push(new Sortable(list, { group: 'layout-elements', draggable: '.layout-item', handle: '.layout-element-handle', animation: 150, fallbackOnBody: true, swapThreshold: 0.65, onStart: dragStart, onMove: event => event.to === event.from || event.to.querySelectorAll('.layout-item').length < 12, onEnd: () => queueMicrotask(() => { updateFromLists(root.querySelectorAll('[data-column-id]'), 'data-element-id'); dragEnd(); }) }));
                });
                rowDetails.append(rowBody); panel.append(rowDetails);
            });
            root.append(panel);
            editor.dispatchEvent(new CustomEvent('appearance:register-panel', { detail: { panel } }));
            if (expanded.has(section.id)) panel.querySelector('legend').click();
            panel.hidden = editor.querySelector('[data-editor-tab].is-active')?.dataset.editorTab !== 'layout';
        });
    };
    const addElement = type => {
        const column = columnById(targetColumn);
        if (!column) return;
        const element = { id: id('element'), type, align: 'left' };
        if (type === 'heading' || type === 'text') Object.assign(element, { text: '', color: '', size: 'normal', ...(type === 'heading' ? { level: 2 } : {}) });
        if (type === 'text') element.format = 'plain';
        if (type === 'image') Object.assign(element, { image_id: '', image_url: '', alt: '', ratio: 'auto', fit: 'cover' });
        if (type === 'button') Object.assign(element, { label: '', url: '', style: 'primary', new_tab: false });
        if (type === 'categories') Object.assign(element, {title:'',columns:3,mobile_columns:1,image_ratio:'square',image_fit:'cover'});
        if (type === 'contacts') Object.assign(element, {title:'',show_phone:true,show_email:true,show_address:true});
        if (type === 'accordion') Object.assign(element, {items:[]});
        if (type === 'list') Object.assign(element,{items:[],style:'bullet'});
        if (type === 'description_list') Object.assign(element,{items:[],layout:'stacked'});
        if (type === 'quotation') Object.assign(element,{text:'',author:''});
        if (type === 'alert') Object.assign(element,{text:'',tone:'info'});
        if (type === 'code') Object.assign(element,{code:'',language:'plain'});
        if (type === 'icon') Object.assign(element,{icon:'check',size:32,color:'',url:''});
        if (type === 'table') Object.assign(element,{columns:[],rows:[],striped:false});
        if (type === 'panel' || type === 'overlay') Object.assign(element,emptyMediaItem());
        if (type === 'grid' || type === 'gallery') Object.assign(element,{items:[],columns:3,mobile_columns:1,ratio:'landscape',fit:'cover',style:'plain'});
        if (type === 'products') Object.assign(element, { block_id: blocks()[0]?.id || 'featured', columns: 1, layout: 'grid' });
        if (type === 'html') Object.assign(element, { html: '', height: 240 });
        if (type === 'divider') Object.assign(element, { color: '' });
        if (type === 'form' || type==='quiz') Object.assign(element, {kind: 'inquiry', display: 'inline', trigger_label: 'Оставить заявку', title: 'Связаться с магазином', description: '', submit_label: 'Отправить', privacy_slug: 'privacy', consent_slug: '', enabled: true});
        if(type==='quiz') Object.assign(element,{title:'Квиз',trigger_label:'Открыть',submit_label:'Отправить ответы',questions:[{id:id('question'),title:'Новый вопрос',options:[{id:id('answer'),label:'Ответ 1'},{id:id('answer'),label:'Ответ 2'}]}]});
        if (type === 'promotion') Object.assign(element,{title:'Специальное предложение',text:'',coupon_code:'',button_label:'Смотреть товары',button_url:'',show_timer:true});
        if (commit(() => {
            const at = column.elements.findIndex(item => item.id === targetBefore);
            column.elements.splice(at < 0 ? column.elements.length : at, 0, element);
        })) {
            selected = '';
            dialog.close();
            editor.dispatchEvent(new CustomEvent('appearance:layout-element-added', {detail:{key:element.id}}));
        }
    };
    const library=dialog.querySelector('[data-layout-element-library]');dialog.append(library);dialog.querySelectorAll('.layout-picker-tabs,.layout-picker-content').forEach(node=>node.remove());library.replaceChildren();
    const pickerChoices = new Map(Object.keys(labels).filter(type => !['product','cart'].includes(type) && (!pageMode || type !== 'catalog')).map(type => {
        const choice = button(icons[type], labels[type], () => addElement(type), labels[type]);
        choice.dataset.layoutAddType = type;
        return [type, choice];
    }));
    const pickerContent=el('div',{class:'layout-picker-content'});pickerContent.append(library);dialog.append(pickerContent);
    dialog.querySelector('[data-layout-dialog-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    editor.querySelector('[data-layout-add]')?.addEventListener('click', () => {
        const section = { id: id('section'), label: 'Свободная секция', background: '', padding: null, rows: [newRow()] };
        const surface = pageMode ? 'page' : editor.querySelector('[data-preview-surface]')?.value || 'home';
        if (surface !== 'home') Object.assign(section, { surface, placement: 'after', visibility: 'first' });
        editor.querySelector('[data-block-library-dialog]')?.close();
        commit(() => state.sections.push(section));
        if (pageMode) selectNode(section.id); else editor.dispatchEvent(new CustomEvent('appearance:select-section', { detail: { name: `layout:${section.id}` } }));
    });
    editor.addEventListener('appearance:canvas-ready', event => {
        activeFrame = event.detail.frame;
        const doc = activeFrame.contentDocument;
        if (!doc) return;
        doc.querySelectorAll('[data-layout-section],[data-layout-row],[data-layout-column],[data-layout-element]').forEach(node=>node.classList.toggle('is-layout-selected',[node.dataset.layoutSection,node.dataset.layoutRow,node.dataset.layoutColumn,node.dataset.layoutElement].includes(selected)));
        doc.querySelectorAll('.layout-element-tools, .layout-element-add, .layout-column-add, .layout-empty-edit').forEach(node => node.remove());
        doc.querySelectorAll('[data-layout-element]').forEach(element => {
            const tools = doc.createElement('div'); tools.className = 'layout-element-tools';
            for (const [action, image, title] of [['locate', 'locate-fixed', 'Показать в дереве'], ['edit', 'pencil', 'Редактировать элемент'], ['copy', 'copy', 'Копировать элемент'], ['delete', 'trash-2', 'Удалить элемент']]) {
                if (['copy', 'delete'].includes(action) && requiredNode(element.dataset.layoutElement) || action === 'copy' && Object.hasOwn(commerceTypes, element.dataset.layoutType)) continue;
                const tool = doc.createElement('button');tool.type = 'button';
                tool.dataset.layoutAction = action; tool.title = title; tool.setAttribute('aria-label', title);
                const imageNode = doc.createElement('img'); imageNode.src = `/assets/editor-icons/${image}.svg`; imageNode.alt = '';
                tool.append(imageNode); tools.append(tool);
            }
            const add = doc.createElement('button'); add.type = 'button'; add.className = 'layout-element-add';add.dataset.layoutAction='add';add.title='Добавить элемент после';add.setAttribute('aria-label',add.title);
            const plus=doc.createElement('img');plus.src='/assets/editor-icons/plus.svg';plus.alt='';add.append(plus);
            element.append(tools,add);
        });
        doc.querySelectorAll('[data-layout-column]').forEach(column => {
            const add = doc.createElement('button'); add.type = 'button'; add.className = 'layout-column-add'; add.dataset.layoutColumnAdd = column.dataset.layoutColumn;add.title='Добавить элемент';add.setAttribute('aria-label','Добавить элемент');
            const image=doc.createElement('img');image.src='/assets/editor-icons/plus.svg';image.alt='';add.append(image);column.append(add);
        });
        if (!boundDocuments.has(doc)) {
            boundDocuments.add(doc);
            doc.addEventListener('dragstart',event=>event.preventDefault(),{signal:events.signal});
            doc.addEventListener('click', event => {
                const add = event.target.closest('[data-layout-column-add]');
                if (add) { event.preventDefault(); openPicker(add.dataset.layoutColumnAdd); return; }
                const element = event.target.closest('[data-layout-element]');
                if (!element) return;
                const key = element.dataset.layoutElement;
                const action = event.target.closest('[data-layout-action]')?.dataset.layoutAction;
                if (event.target.closest('a') || action) event.preventDefault();
                if (action === 'locate') editor.dispatchEvent(new CustomEvent('appearance:locate-layout',{detail:{key}}));
                else if (action === 'add') {
                    const location=locate(key);
                    if (location?.column) openPicker(location.column.id,location.column.elements[location.column.elements.indexOf(location.element)+1]?.id);
                } else if (action === 'copy') duplicateElement(key);
                else if (action === 'delete') removeElement(key);
                else if (action === 'edit' || (!action && !event.target.closest('button, summary, details'))) selectNode(key);
            }, { capture: true, signal: events.signal });
        }
    });
    editor.addEventListener('appearance:sections-changed', () => {
        const choices = blocks();
        root.querySelectorAll('[data-layout-field=block_id]').forEach(select => {
            const value = select.value;
            select.replaceChildren();
            if (!choices.some(block => block.id === value)) select.append(el('option', { value }, 'Удаленная подборка'));
            choices.forEach(block => select.append(el('option', { value: block.id }, block.title)));
            select.value = value;
        });
    });
    editor.addEventListener('appearance:focus-layout-node', event => selectNode(event.detail.key));
    editor.querySelectorAll('[data-sidebar-field]').forEach(control => control.addEventListener('change', () => {
        const key = control.dataset.sidebarField;
        const value = control.type === 'checkbox' ? control.checked : ['width', 'gap'].includes(key) ? Number(control.value) : control.value;
        commit(() => { state.sidebar ||= {}; state.sidebar[key] = value; }, false);
    }, {signal: events.signal}));
    editor.addEventListener('appearance:add-layout-element', event => {
        const {column,after,before}=event.detail;
        const siblings=columnById(column)?.elements || [];
        const index=siblings.findIndex(element=>element.id===after);
        openPicker(column,index<0?before:siblings[index+1]?.id);
    });
    editor.addEventListener('appearance:layout-order', event => {
        if (!pageMode && event.detail.commerce) {
            const {surface, sections} = event.detail.commerce;
            const anchor = sections.indexOf('shopsbox-system-' + surface);
            if (anchor < 0) return;
            commit(() => sections.forEach((key, index) => {
                const section = locate(key)?.section;
                if (section && index !== anchor) section.placement = index < anchor ? 'before' : 'after';
            }));
            return;
        }
        if (pageMode && event.detail.sections) {
            const order=event.detail.sections,byId=new Map(state.sections.map(section=>[section.id,section]));
            const anchor = order.indexOf('shopsbox-system-page-content');
            commit(() => {
                let cursor = 0;
                state.sections = state.sections.map(section => order.includes(section.id) ? byId.get(order[cursor++]) : section);
                if (anchor >= 0) order.forEach((key, index) => {
                    if (index !== anchor) byId.get(key).placement = index < anchor ? 'before' : 'after';
                });
            });
            return;
        }
        if(event.detail.rows){
            const rows=new Map(state.sections.flatMap(section=>section.rows.map(row=>[row.id,row])));
            commit(()=>event.detail.rows.forEach(value=>{const section=state.sections.find(section=>section.id===value.id);if(section){section.rows=value.rows.map(id=>rows.get(id)).filter(Boolean);if(!section.rows.length)section.rows=[newRow()];}}));return;
        }
        const map = elementMap();
        commit(() => (event.detail.columns || []).forEach(value => { const column = columnById(value.id); if (column) column.elements = value.elements.map(id => map.get(id)).filter(Boolean); }));
    });
    const ensureHeaderGrid = surface => {
        if (!isHeaderGrid(surface) || state.sections.some(section=>section.surface === surface)) return;
        const section = {id:id('section'), label:'Секция', surface, placement:'after', visibility:'all', background:'', padding:null, rows:[newRow([12],8)]};
        untouchedHeaders.add(section.id);
        state.sections.push(section);
        renderSidebar();
    };
    editor.addEventListener('appearance:layout-command',event=>{
        const {action,key}=event.detail,where=locate(key);
        if(action==='add-section'){
            const section={id:id('section'),label:'Свободная секция',background:'',padding:null,rows:[newRow()]};
            const surface=pageMode?'page':editor.querySelector('[data-preview-surface]')?.value || 'home';
            const before = event.detail.before === true;
            const position = requiredNode(where?.section.id) ? (before ? 'before' : 'after') : where?.section.placement || 'after';
            if(surface!=='home')Object.assign(section,{surface,placement:position,visibility:'first'});
            if(pageMode)section.enabled=true;
            if(commit(()=>{const at=state.sections.indexOf(where?.section);state.sections.splice(at<0?state.sections.length:at+(before?0:1),0,section);} )&&!pageMode&&(where||event.detail.after)){
                const source=controlFor(event.detail.after || 'layout:'+where.section.id),created=controlFor('layout:'+section.id);
                if (source && before && requiredNode(where?.section.id)) {
                    // The system section has its own visual position, independent of the hidden controls.
                    const last = [...options.querySelectorAll('[data-section-control]')].reverse().find(control => {
                        const sibling = locate(control.dataset.sectionControl.replace(/^layout:/, ''))?.section;
                        return sibling !== section && sibling?.surface === surface && sibling.placement === 'before';
                    });
                    (last || source).after(created);
                } else if (source && requiredNode(where?.section.id)) {
                    const first = [...options.querySelectorAll('[data-section-control]')].find(control => {
                        const sibling = locate(control.dataset.sectionControl.replace(/^layout:/, ''))?.section;
                        return sibling !== section && sibling?.surface === surface && !requiredNode(sibling.id) && sibling.placement !== 'before';
                    });
                    if (first) first.before(created); else source.after(created);
                } else if (source) {
                    if (before) source.before(created); else source.after(created);
                }
                notify();
            }
            return;
        }
        if(!where)return;
        if (isHeaderGrid(where.section.surface) && !where.row && (action === 'copy' || action === 'delete')) return;
        if ((action === 'copy' || action === 'delete') && requiredNode(key)) return;
        if(action==='add-row'){
            commit(()=>{const rows=where.section.rows;rows.splice(where.row?rows.indexOf(where.row)+1:rows.length,0,newRow([12], isHeaderGrid(where.section.surface) ? 8 : 24));});
            return;
        }
        if(action==='copy'){
            if(where.element){duplicateElement(key);return;}
            if(where.row){commit(()=>where.section.rows.splice(where.section.rows.indexOf(where.row)+1,0,prepareInsertedHeadings(clone(where.row))));return;}
            const copy=prepareInsertedHeadings(clone(where.section));copy.label=(copy.label+' - копия').slice(0,80);
            if(commit(()=>state.sections.splice(state.sections.indexOf(where.section)+1,0,copy))&&!pageMode){controlFor('layout:'+where.section.id)?.after(controlFor('layout:'+copy.id));notify();}return;
        }
        if(action==='delete'){
            if(where.element){removeElement(key);return;}
            if(!window.confirm(where.row?'Удалить строку с элементами?':'Удалить секцию со всеми строками и элементами?'))return;
            commit(()=>{if(where.row){where.section.rows.splice(where.section.rows.indexOf(where.row),1);if(!where.section.rows.length)where.section.rows.push(newRow());}else state.sections.splice(state.sections.indexOf(where.section),1);});
        }
    });
    editor.querySelector('[data-layout-library-open]')?.addEventListener('click', () => window.ShopsBoxEditor.sectionLibrary.open(editor));
    editor.addEventListener('appearance:insert-layout-section', event => {
        let success = false, message = '';
        try {
            const copy = clone(event.detail.section);
            if(event.detail.preset)copy.source_preset={id:event.detail.preset,version:1};
            const knownImages = new Map(images().map(image => [image.id, image.url])), knownBlocks = new Set(blocks().map(block => block.id));
            copy.rows.forEach(row => row.columns.forEach(column => column.elements.forEach(element => {
                if (element.type === 'image' && element.image_id) {
                    if (!knownImages.has(element.image_id)) throw new Error('Обновите редактор, чтобы загрузить изображения этой секции из медиатеки.');
                    element.image_url = knownImages.get(element.image_id);
                }
                if (element.type === 'products' && element.block_id === '@first') element.block_id = blocks()[0]?.id || '';
                if (element.type === 'products' && !knownBlocks.has(element.block_id)) throw new Error('Товарная подборка секции недоступна на этой странице. Сначала добавьте подборку товаров.');
            })));
            delete copy.surface; delete copy.placement; delete copy.visibility; delete copy.enabled;
            const surface = pageMode ? 'page' : editor.querySelector('[data-preview-surface]')?.value || 'home';
            if (surface !== 'home') Object.assign(copy, { surface, placement: 'after', visibility: 'first' });
            if (pageMode) copy.enabled = true;
            prepareInsertedHeadings(copy);
            const after = String(event.detail.after || '').replace(/^layout:/,'');
            const anchor = state.sections.find(section => section.id===after);
            if (pageMode && anchor && !requiredNode(anchor.id)) copy.placement=anchor.placement || 'after';
            success = commit(() => { const index=state.sections.findIndex(section=>section.id===after); if(index<0)state.sections.push(copy);else state.sections.splice(index+1,0,copy); });
            if (success && !pageMode && event.detail.after) {
                const anchorControl=controlFor(event.detail.after),copyControl=controlFor('layout:'+copy.id);
                if(anchorControl && copyControl) { anchorControl.after(copyControl);editor.dispatchEvent(new Event('appearance:sections-changed')); }
            }
            if (success) selectNode(copy.id); else message = 'Достигнут лимит макета. Освободите место для секции.';
        } catch (error) { message = error.message; }
        editor.dispatchEvent(new CustomEvent('appearance:section-inserted', { detail: { success, message } }));
    });
    editor.closest('[data-appearance-editor]')?.querySelector('[name=home_layout]')?.addEventListener('change', () => renderSidebar(), { signal: events.signal });
    const instance = { focus:selectNode, state:()=>structuredClone(state), ensureHeaderGrid, dispose:()=>editor.dispatchEvent(new Event('appearance:dispose')) };
    editors.set(editor, instance);
    syncControls(); renderSidebar();
    serialize();
    notify();
    if (pageMode) editor.addEventListener('change', event => {
        const control = event.target.closest('[data-section-control]');
        if (control && event.target.type === 'checkbox') commit(() => { const section = state.sections.find(section => 'layout:' + section.id === control.dataset.sectionControl); if (section) section.enabled = event.target.checked; }, false);
    });
    return instance;
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.layout = initialize;
    window.ShopsBoxEditor.layoutFocus = key => document.querySelector('[data-appearance-editor]')?.dispatchEvent(new CustomEvent('appearance:focus-layout-node', { detail: { key } }));
    initialize();
})();
