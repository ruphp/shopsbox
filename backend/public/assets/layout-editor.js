(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]'), configuration = {}) => {
    const field = editor?.querySelector('[data-layout-document]');
    if (!field) return;
    const root = editor.querySelector('[data-layout-editors]');
    const options = editor.querySelector('.section-options');
    const dialog = editor.querySelector('[data-layout-element-dialog]');
    const pageMode = configuration.page === true;
    const labels = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', html: 'HTML', divider: 'Разделитель' };
    const icons = { heading: 'heading', text: 'type', image: 'image', button: 'mouse-pointer-2', products: 'shopping-bag', html: 'code', divider: 'minus' };
    const presets = { one: [12], two: [6, 6], wideLeft: [8, 4], wideRight: [4, 8], three: [4, 4, 4], four: [3, 3, 3, 3] };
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
    let selected = '';
    let responsiveDevice = editor.closest('[data-appearance-editor]')?.querySelector('[data-preview-stage]')?.dataset.previewDevice || 'desktop';
    let targetColumn = '';
    let sortables = [];
    let frameSortables = [];
    const events = new AbortController();
    let activeFrame = null;
    const boundDocuments = new WeakSet();
    editor.addEventListener('appearance:dispose', () => { sortables.forEach(item => item.destroy()); frameSortables.forEach(item => item.destroy()); events.abort(); });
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
    const newRow = () => ({ id: id('row'), gap: 24, columns: [newColumn(6), newColumn(6)] });
    const clone = node => {
        const copy = structuredClone(node);
        const renew = item => {
            item.id = id(item.type ? 'element' : (item.rows ? 'section' : (item.columns ? 'row' : 'column')));
            for (const key of ['rows', 'columns', 'elements']) (item[key] || []).forEach(renew);
        };
        renew(copy);
        return copy;
    };
    const controlFor = key => [...options.querySelectorAll('[data-section-control]')].find(item => item.dataset.sectionControl === key);
    const syncControls = () => {
        const valid = new Set(state.sections.map(section => `layout:${section.id}`));
        options.querySelectorAll('[data-section-control]').forEach(control => {
            if (control.dataset.sectionControl.startsWith('layout:') && !valid.has(control.dataset.sectionControl)) control.remove();
        });
        state.sections.forEach(section => {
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
            if (pageMode) control.querySelector('input[type=checkbox]').checked = section.enabled !== false;
            const legend = [...root.querySelectorAll('[data-layout-section-editor]')].find(panel => panel.dataset.layoutSectionEditor === section.id)?.querySelector('[data-layout-label]');
            if (legend) legend.textContent = section.label || 'Секция';
        });
    };
    const commit = (mutation, render = true, focus = '') => {
        const before = structuredClone(state);
        try {
            mutation();
            if ((pageMode && state.sections.length > 8) || ['home', 'catalog', 'product'].some(surface => state.sections.filter(section => (section.surface || 'home') === surface).length > 8) || state.sections.some(section => section.rows.length > 6) || columns().some(column => column.elements.length > 12) || elementMap().size > 100) throw new Error('Достигнут лимит секций, строк или элементов макета.');
            if (new TextEncoder().encode(JSON.stringify(state)).length > 131072) throw new Error('Макет слишком большой. Уменьшите объем текста.');
        } catch (exception) { state = before; renderSidebar(); error(exception.message); return false; }
        field.value = JSON.stringify(state);
        syncControls();
        if (render) renderSidebar();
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
    const checkField = (label, value, update) => {
        const wrapper = el('label', { class: 'layout-check' });
        const input = el('input', { type: 'checkbox', checked: value });
        input.addEventListener('change', () => update(input.checked));
        wrapper.append(input, document.createTextNode(label));
        return wrapper;
    };
    const colorField = (label, value, fallback, update) => {
        const group = el('div', { class: 'layout-color' });
        const input = el('input', { type: 'color', value: value || fallback, disabled: !value, 'aria-label': label });
        input.addEventListener('input', () => commit(() => update(input.value), false));
        group.append(checkField(label + ' по теме', !value, inherit => {
            input.disabled = inherit;
            commit(() => update(inherit ? '' : input.value), false);
        }), input);
        return group;
    };
    const openPicker = columnId => { targetColumn = columnId; dialog.showModal(); };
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
    const selectNode = nodeId => {
        const location = locate(nodeId);
        if (!location) return;
        selected = nodeId;
        configuration.onSelect?.(nodeId);
        editor.dispatchEvent(new CustomEvent('appearance:select-section', { detail: { name: `layout:${location.section.id}`, node: nodeId } }));
        const target = [...root.querySelectorAll('[data-layout-node]')].find(item => item.dataset.layoutNode === nodeId);
        if (target) {
            if (target.tagName === 'DETAILS') target.open = true;
            let parent = target.parentElement;
            while (parent && parent !== root) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            target.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
        activeFrame?.contentDocument?.querySelectorAll('[data-layout-element]').forEach(element => element.classList.toggle('is-layout-selected', element.dataset.layoutElement === nodeId));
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
        if (!location?.element) return;
        const copy = clone(location.element);
        commit(() => location.column.elements.splice(location.column.elements.indexOf(location.element) + 1, 0, copy), true, copy.id);
    };
    const removeElement = key => {
        const location = locate(key);
        if (!location?.element || !window.confirm('Удалить элемент?')) return;
        commit(() => location.column.elements.splice(location.column.elements.indexOf(location.element), 1));
    };
    const renderElement = (element, column, opened) => {
        const details = el('details', { class: 'layout-item', 'data-layout-node': element.id, 'data-element-id': element.id, open: opened.has(element.id) || selected === element.id });
        const summary = el('summary');
        const handle = el('span', { class: 'layout-element-handle', title: 'Перетащить элемент', 'aria-hidden': 'true' });
        handle.append(icon('grip-vertical'));
        summary.append(handle, icon(icons[element.type]), el('span', {}, labels[element.type]));
        const body = el('div', { class: 'layout-item-body' });
        const tools = el('div', { class: 'layout-tools' });
        tools.append(button('arrow-up', 'Переместить элемент выше', () => shiftElement(element.id, -1)), button('arrow-down', 'Переместить элемент ниже', () => shiftElement(element.id, 1)), button('copy', 'Копировать элемент', () => duplicateElement(element.id)), button('trash-2', 'Удалить элемент', () => removeElement(element.id)));
        tools.children[0].disabled = column.elements[0] === element;
        tools.children[1].disabled = column.elements[column.elements.length - 1] === element;
        tools.children[2].disabled = column.elements.length >= 12 || elementMap().size >= 100;
        body.append(tools);
        if (['heading', 'text'].includes(element.type)) {
            body.append(textField(element.type === 'heading' ? 'Заголовок' : 'Текст', element.text, value => { element.text = value; }, element.type === 'heading' ? 160 : 4000, element.type === 'text', 'text'));
            if (element.type === 'heading') body.append(choiceField('Уровень заголовка', element.level, [[2, 'H2'], [3, 'H3'], [4, 'H4']], value => commit(() => { element.level = Number(value); }, false), 'level'));
            body.append(colorField('Цвет текста', element.color, '#10263d', value => { element.color = value; }));
        } else if (element.type === 'image') {
            const picker = el('div', { class: 'layout-image-picker' }), thumbnail = el('img', { alt: '' });
            const refresh = () => { thumbnail.src = element.image_url || '/assets/editor-icons/image.svg'; thumbnail.classList.toggle('is-empty', !element.image_url); remove.disabled = !element.image_id; };
            const choose = button('image', 'Выбрать изображение', async () => {
                const item = await window.ShopsBoxEditor.mediaPicker.pick(element.image_id);
                if (!item || events.signal.aborted) return;
                if (commit(() => { element.image_id = item.id; element.image_url = item.url; }, false)) refresh();
            }, 'Выбрать изображение');
            choose.dataset.layoutField = 'image_id'; choose.dataset.layoutImageChoose = '';
            const remove = button('trash-2', 'Убрать изображение', () => { if (commit(() => { element.image_id = ''; element.image_url = ''; }, false)) refresh(); });
            picker.append(thumbnail, choose, remove); refresh(); body.append(picker);
            const alt = textField('Описание изображения (alt)', element.alt, value => { element.alt = value; }, 180, false, 'alt');
            alt.querySelector('input').disabled = element.decorative === true; body.append(alt);
            const decorative = checkField('Декоративное изображение', element.decorative === true, value => {
                if (commit(() => { if (value) element.decorative = true; else delete element.decorative; }, false)) alt.querySelector('input').disabled = value;
            });
            decorative.querySelector('input').dataset.layoutField = 'decorative'; body.append(decorative);
            body.append(choiceField('Пропорции', element.ratio, [['auto', 'Исходные'], ['square', 'Квадрат'], ['landscape', 'Горизонтальные'], ['portrait', 'Вертикальные']], value => commit(() => { element.ratio = value; }, false), 'ratio'));
            body.append(choiceField('Заполнение', element.fit, [['cover', 'Заполнить'], ['contain', 'Вписать']], value => commit(() => { element.fit = value; }, false), 'fit'));
        } else if (element.type === 'button') {
            body.append(textField('Текст кнопки', element.label, value => { element.label = value; }, 60, false, 'label'));
            body.append(textField('Ссылка', element.url, value => { element.url = value; }, 500, false, 'url'));
            body.append(choiceField('Вид кнопки', element.style, [['primary', 'Основная'], ['secondary', 'Дополнительная'], ['link', 'Ссылка']], value => commit(() => { element.style = value; }, false), 'style'));
            body.append(checkField('Открывать в новой вкладке', element.new_tab, value => commit(() => { element.new_tab = value; }, false)));
        } else if (element.type === 'html') {
            body.append(textField('HTML', element.html, value => { element.html = value; }, 16000, true, 'html'));
            body.append(numberField('Высота блока', element.height, 80, 1200, 1, value => { element.height = value; }, 'height'));
        } else if (element.type === 'divider') {
            body.append(colorField('Цвет линии', element.color, '#d9e0e8', value => { element.color = value; }));
        } else {
            const choices = blocks().map(block => [block.id, block.title]);
            if (!choices.some(([key]) => key === element.block_id)) choices.unshift([element.block_id, 'Удаленная подборка']);
            body.append(choiceField('Товарная подборка', element.block_id, choices, value => commit(() => { element.block_id = value; }, false), 'block_id'));
            body.append(numberField('Карточек в ряд', element.columns, 1, 3, 1, value => { element.columns = value; }, 'columns'));
            body.append(choiceField('Вид подборки', element.layout, [['grid', 'Сетка'], ['carousel', 'Карусель']], value => commit(() => { element.layout = value; }, false), 'layout'));
        }
        body.append(responsiveFields(element));
        const destinations = [];
        state.sections.forEach((section, s) => section.rows.forEach((row, r) => row.columns.forEach((column, c) => destinations.push([column.id, `${section.label || 'Секция ' + (s + 1)} / ${r + 1} / ${c + 1}`]))));
        body.append(choiceField('Переместить в колонку', column.id, destinations, value => {
            const target = columnById(value);
            if (!target || target === column) return;
            commit(() => { column.elements.splice(column.elements.indexOf(element), 1); target.elements.push(element); }, true, element.id);
        }, 'destination'));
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
                const copy = clone(section); copy.label = (section.label + ' - копия').slice(0, 80);
                if (!commit(() => state.sections.splice(state.sections.indexOf(section) + 1, 0, copy))) return;
                const previous = controlFor(`layout:${section.id}`);
                options.insertBefore(controlFor(`layout:${copy.id}`), previous.nextElementSibling); notify();
            }), button('trash-2', 'Удалить секцию', () => {
                if (window.confirm('Удалить секцию со всеми строками и элементами?')) commit(() => state.sections.splice(state.sections.indexOf(section), 1));
            }));
            tools.append(button('layers', 'Сохранить секцию в библиотеку', () => window.ShopsBoxEditor.sectionLibrary.save(structuredClone(section))));
            panel.append(tools, textField('Название секции', section.label, value => { section.label = value; }, 80, false, 'section-label'));
            tools.children[0].disabled = state.sections.filter(item => (item.surface || 'home') === (section.surface || 'home')).length >= 8;
            if (!pageMode) panel.append(choiceField('Страница', section.surface || 'home', [['home', 'Главная'], ['catalog', 'Каталог'], ['product', 'Товар']], value => {
                if (commit(() => { section.surface = value; section.placement ||= 'after'; section.visibility ||= 'first'; })) {
                    const surface = editor.querySelector('[data-preview-surface]'); surface.value = value; surface.dispatchEvent(new Event('change'));
                }
            }, 'surface'));
            if (section.surface && section.surface !== 'home') {
                panel.append(choiceField(pageMode ? 'Положение секции' : 'Положение относительно компонента', section.placement || 'after', [['before', pageMode ? 'Над основным текстом' : 'Над компонентом'], ['after', pageMode ? 'Под основным текстом' : 'Под компонентом']], value => commit(() => { section.placement = value; }, false), 'placement'));
                if (section.surface === 'catalog') panel.append(choiceField('Показывать', section.visibility || 'first', [['first', 'Только на первой странице'], ['all', 'На всех страницах']], value => commit(() => { section.visibility = value; }, false), 'visibility'));
            }
            panel.append(colorField('Фон', section.background, '#ffffff', value => { section.background = value; }));
            const padding = numberField('Отступы сверху и снизу', section.padding ?? 32, 0, 64, 16, value => { section.padding = value; }, 'padding');
            padding.querySelector('input').disabled = section.padding === null;
            panel.append(checkField('Отступы по теме', section.padding === null, value => {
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
                }), button('copy', 'Копировать строку', () => commit(() => section.rows.splice(rowIndex + 1, 0, clone(row)))), button('trash-2', 'Удалить строку', () => {
                    if (section.rows.length > 1 && window.confirm('Удалить строку с элементами?')) commit(() => section.rows.splice(rowIndex, 1));
                }));
                rowTools.children[0].disabled = rowIndex === 0;
                rowTools.children[1].disabled = rowIndex === section.rows.length - 1;
                rowTools.children[2].disabled = section.rows.length >= 6;
                rowTools.children[3].disabled = section.rows.length === 1;
                const currentPreset = Object.entries(presets).find(([, spans]) => spans.join(',') === row.columns.map(column => column.span).join(','))?.[0] || 'custom';
                const composition = choiceField('Состав строки', currentPreset, [['one', '1 колонка'], ['two', '2 колонки поровну'], ['wideLeft', '2 колонки (2:1)'], ['wideRight', '2 колонки (1:2)'], ['three', '3 колонки'], ['four', '4 колонки'], ['custom', 'Свои пропорции']], key => {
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
                rowBody.append(rowTools, composition, responsiveRowFields(row));
                row.columns.forEach((column, columnIndex) => {
                    const columnEditor = el('section', { class: 'layout-column-editor', 'data-layout-node': column.id });
                    columnEditor.append(el('h4', {}, 'Колонка ' + (columnIndex + 1)), choiceField('Содержимое по высоте', column.align, [['top', 'Сверху'], ['center', 'По центру'], ['bottom', 'Снизу']], value => commit(() => { column.align = value; }, false), 'column-align'));
                    const list = el('div', { class: 'layout-element-list', 'data-column-id': column.id });
                    column.elements.forEach(element => list.append(renderElement(element, column, opened)));
                    columnEditor.append(list, button('plus', 'Добавить элемент', () => openPicker(column.id), 'Добавить элемент'));
                    rowBody.append(columnEditor);
                    sortables.push(new Sortable(list, { group: 'layout-elements', draggable: '.layout-item', handle: '.layout-element-handle', animation: 150, fallbackOnBody: true, swapThreshold: 0.65, onStart: dragStart, onMove: event => event.to === event.from || event.to.querySelectorAll('.layout-item').length < 12, onEnd: () => queueMicrotask(() => { updateFromLists(root.querySelectorAll('[data-column-id]'), 'data-element-id'); dragEnd(); }) }));
                });
                rowDetails.append(rowBody); panel.append(rowDetails);
            });
            const addRow = button('plus', 'Добавить строку', () => commit(() => section.rows.push(newRow())), 'Добавить строку');
            addRow.disabled = section.rows.length >= 6;
            panel.append(addRow);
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
        if (type === 'heading' || type === 'text') Object.assign(element, { text: labels[type], color: '', size: 'normal', ...(type === 'heading' ? { level: 2 } : {}) });
        if (type === 'image') Object.assign(element, { image_id: '', image_url: '', alt: '', ratio: 'auto', fit: 'cover' });
        if (type === 'button') Object.assign(element, { label: 'Подробнее', url: '', style: 'primary', new_tab: false });
        if (type === 'products') Object.assign(element, { block_id: blocks()[0]?.id || 'featured', columns: 1, layout: 'grid' });
        if (type === 'html') Object.assign(element, { html: '<p>Содержимое HTML-блока</p>', height: 240 });
        if (type === 'divider') Object.assign(element, { color: '' });
        dialog.close();
        commit(() => column.elements.push(element), true, element.id);
    };
    dialog.querySelector('[data-layout-element-library]').replaceChildren();
    Object.keys(labels).forEach(type => {
        const choice = button(icons[type], labels[type], () => addElement(type), labels[type]);
        choice.dataset.layoutAddType = type;
        dialog.querySelector('[data-layout-element-library]').append(choice);
    });
    dialog.querySelector('[data-layout-dialog-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    editor.querySelector('[data-layout-add]').addEventListener('click', () => {
        const section = { id: id('section'), label: 'Свободная секция', background: '', padding: null, rows: [newRow()] };
        const surface = pageMode ? 'page' : editor.querySelector('[data-preview-surface]')?.value || 'home';
        if (surface !== 'home') Object.assign(section, { surface, placement: 'after', visibility: 'first' });
        editor.querySelector('[data-block-library-dialog]')?.close();
        commit(() => state.sections.push(section));
        if (pageMode) selectNode(section.id); else editor.dispatchEvent(new CustomEvent('appearance:select-section', { detail: { name: `layout:${section.id}` } }));
    });
    editor.addEventListener('appearance:canvas-ready', event => {
        frameSortables.forEach(sortable => sortable.destroy()); frameSortables = [];
        activeFrame = event.detail.frame;
        const doc = activeFrame.contentDocument;
        if (!doc || !activeFrame.contentWindow.Sortable) return;
        doc.querySelectorAll('.layout-element-tools, .layout-column-add, .layout-empty-edit').forEach(node => node.remove());
        doc.querySelectorAll('[data-layout-element]').forEach(element => {
            element.classList.toggle('is-layout-selected', element.dataset.layoutElement === selected);
            const tools = doc.createElement('div'); tools.className = 'layout-element-tools';
            for (const [action, image, title] of [['drag', 'grip-vertical', 'Перетащить элемент'], ['edit', 'pencil', 'Редактировать элемент'], ['copy', 'copy', 'Копировать элемент'], ['delete', 'trash-2', 'Удалить элемент']]) {
                const tool = doc.createElement(action === 'drag' ? 'span' : 'button');
                if (action !== 'drag') tool.type = 'button';
                tool.dataset.layoutAction = action; tool.title = title; tool.setAttribute('aria-label', title);
                if (action === 'drag') tool.className = 'layout-canvas-handle';
                const imageNode = doc.createElement('img'); imageNode.src = `/assets/editor-icons/${image}.svg`; imageNode.alt = '';
                tool.append(imageNode); tools.append(tool);
            }
            element.append(tools);
            if (element.dataset.layoutEmpty === '1') {
                const empty = doc.createElement('button'); empty.type = 'button'; empty.className = 'layout-empty-edit'; empty.dataset.layoutAction = 'edit';
                empty.textContent = element.dataset.layoutType === 'image' ? 'Выбрать изображение' : 'Редактировать элемент'; element.append(empty);
            }
        });
        doc.querySelectorAll('[data-layout-column]').forEach(column => {
            const add = doc.createElement('button'); add.type = 'button'; add.className = 'layout-column-add'; add.dataset.layoutColumnAdd = column.dataset.layoutColumn; add.textContent = '+ Добавить элемент'; column.append(add);
            frameSortables.push(new activeFrame.contentWindow.Sortable(column, { group: 'layout-canvas-elements', draggable: '[data-layout-element]', handle: '.layout-canvas-handle', animation: 150, fallbackOnBody: true, swapThreshold: 0.65, onStart: dragStart, onMove: event => event.to === event.from || event.to.querySelectorAll('[data-layout-element]').length < 12, onEnd: () => queueMicrotask(() => { updateFromLists(doc.querySelectorAll('[data-layout-column]'), 'data-layout-element'); dragEnd(); }) }));
        });
        if (!boundDocuments.has(doc)) {
            boundDocuments.add(doc);
            doc.addEventListener('click', event => {
                const add = event.target.closest('[data-layout-column-add]');
                if (add) { event.preventDefault(); openPicker(add.dataset.layoutColumnAdd); return; }
                const element = event.target.closest('[data-layout-element]');
                if (!element) return;
                const key = element.dataset.layoutElement;
                const action = event.target.closest('[data-layout-action]')?.dataset.layoutAction;
                if (event.target.closest('a') || action) event.preventDefault();
                if (action === 'copy') duplicateElement(key);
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
    editor.addEventListener('appearance:add-layout-element', event => openPicker(event.detail.column));
    editor.addEventListener('appearance:layout-order', event => {
        if (pageMode && event.detail.sections) { const byId = new Map(state.sections.map(section => [section.id, section])); commit(() => { state.sections = event.detail.sections.map(id => byId.get(id)).filter(Boolean); }); return; }
        const map = elementMap();
        commit(() => event.detail.columns.forEach(value => { const column = columnById(value.id); if (column) column.elements = value.elements.map(id => map.get(id)).filter(Boolean); }));
    });
    editor.querySelector('[data-layout-library-open]')?.addEventListener('click', () => window.ShopsBoxEditor.sectionLibrary.open(editor));
    editor.addEventListener('appearance:insert-layout-section', event => {
        let success = false, message = '';
        try {
            const copy = clone(event.detail.section);
            const knownImages = new Map(images().map(image => [image.id, image.url])), knownBlocks = new Set(blocks().map(block => block.id));
            copy.rows.forEach(row => row.columns.forEach(column => column.elements.forEach(element => {
                if (element.type === 'image' && element.image_id) {
                    if (!knownImages.has(element.image_id)) throw new Error('Обновите редактор, чтобы загрузить изображения этой секции из медиатеки.');
                    element.image_url = knownImages.get(element.image_id);
                }
                if (element.type === 'products' && !knownBlocks.has(element.block_id)) throw new Error('Товарная подборка секции недоступна на этой странице. Сначала опубликуйте её в оформлении магазина.');
            })));
            delete copy.surface; delete copy.placement; delete copy.visibility; delete copy.enabled;
            const surface = pageMode ? 'page' : editor.querySelector('[data-preview-surface]')?.value || 'home';
            if (surface !== 'home') Object.assign(copy, { surface, placement: 'after', visibility: 'first' });
            if (pageMode) copy.enabled = true;
            success = commit(() => state.sections.push(copy));
            if (success) selectNode(copy.id); else message = 'Достигнут лимит макета. Освободите место для секции.';
        } catch (error) { message = error.message; }
        editor.dispatchEvent(new CustomEvent('appearance:section-inserted', { detail: { success, message } }));
    });
    syncControls(); renderSidebar();
    field.value = JSON.stringify(state);
    notify();
    if (pageMode) editor.addEventListener('change', event => {
        const control = event.target.closest('[data-section-control]');
        if (control && event.target.type === 'checkbox') commit(() => { const section = state.sections.find(section => 'layout:' + section.id === control.dataset.sectionControl); if (section) section.enabled = event.target.checked; }, false);
    });
    return { focus: selectNode, state: () => structuredClone(state), dispose: () => editor.dispatchEvent(new Event('appearance:dispose')) };
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.layout = initialize;
    window.ShopsBoxEditor.layoutFocus = key => document.querySelector('[data-appearance-editor]')?.dispatchEvent(new CustomEvent('appearance:focus-layout-node', { detail: { key } }));
    initialize();
})();
