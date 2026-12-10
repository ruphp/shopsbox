(() => {
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.pageLayout = (editor, data, changed, failed, initialSelection = 'tree') => {
        const api = window.ShopsBoxEditor;
        const host = editor.querySelector('[data-page-layout-host]');
        const tree = editor.querySelector('[data-page-composition-tree]');
        const path = editor.querySelector('[data-page-composition-path]');
        const copy = editor.querySelector('[data-page-copy-fields]');
        const frame = editor.querySelector('[data-appearance-frame]');
        const events = new AbortController();
        let root, builder, selection = initialSelection==='library'?'tree':initialSelection, tab = 'content', loading = false, dragging = false;
        let sortables = [], history = [], position = -1, lastRecord = 0;
        const labels = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', categories:'Категории', accordion:'Аккордеон', form: 'Форма обращения', quiz:'Квиз-подбор', promotion:'Акция с промокодом', html: 'HTML', divider: 'Разделитель' };
        Object.assign(labels,{list:'Список',quotation:'Цитата',alert:'Уведомление',code:'Код',icon:'Иконка',description_list:'Список описаний',table:'Таблица'});
        Object.assign(labels,{panel:'Панель',overlay:'Изображение с наложением',grid:'Сетка карточек',gallery:'Галерея'});
        Object.assign(labels,{contacts:'Контакты магазина'});
        const icons = { heading: 'heading', text: 'type', image: 'image', button: 'mouse-pointer-2', products: 'shopping-bag', form: 'type', quiz:'layers', promotion:'ticket-percent', html: 'code', divider: 'minus' };
        const el = (tag, className = '', text = '') => { const node = document.createElement(tag); node.className = className; node.textContent = text; return node; };
        const icon = name => { const image = el('img'); image.src = '/assets/editor-icons/' + name + '.svg'; image.alt = ''; return image; };
        const button = (label, callback, image = 'chevron-right') => { const node = el('button', 'navigation-item'); node.type = 'button'; node.append(el('span', '', label), icon(image)); node.addEventListener('click', callback); return node; };
        const command = (name, label, callback) => { const node = button('', callback, name); node.className = 'icon-button'; node.title = label; node.setAttribute('aria-label', label); return node; };
        const documentState = () => JSON.parse(root.querySelector('[data-layout-document]').value);
        const locate = id => {
            for (const section of documentState().sections) {
                if (section.id === id) return { section, node: section, kind: 'section' };
                for (const row of section.rows) {
                    if (row.id === id) return { section, row, node: row, kind: 'row' };
                    for (const column of row.columns) {
                        if (column.id === id) return { section, row, column, node: column, kind: 'column' };
                        const node = column.elements.find(node => node.id === id);
                        if (node) return { section, row, column, node, kind: 'element' };
                    }
                }
            }
            return null;
        };
        const highlight = (kind, id, scroll = false) => {
            tree.querySelectorAll('.navigation-tree-highlight').forEach(node=>node.classList.remove('navigation-tree-highlight'));
            const doc = frame.contentDocument; doc?.querySelectorAll('.navigation-highlight').forEach(node => node.classList.remove('navigation-highlight'));
            doc?.documentElement.classList.remove('has-builder-hover');
            const target = kind === 'content' ? doc?.querySelector('[data-page-content]') : doc?.querySelector(`[data-layout-${kind}="${id}"]`);
            if(target){editor.classList.remove('is-canvas-hovered');target.classList.add('navigation-highlight');doc.documentElement.classList.add('has-builder-hover');}
            if(scroll)target?.scrollIntoView({block:'center',behavior:'smooth'});
        };
        const show = value => { selection = value; tab = 'content'; render(); };
        const record = () => {
            if (loading) return;
            const value = JSON.stringify(documentState()), now = Date.now();
            if (history[position] !== value) {
                if (position > 0 && now - lastRecord < 600 && document.activeElement?.matches('input[type=text],textarea')) history[position] = value;
                else { history.splice(position + 1); history.push(value); position = history.length - 1; }
                while (history.length > 50) { history.shift(); position--; }
                lastRecord = now;
            }
            render(); changed();
        };
        const mount = document => {
            loading = true; builder?.dispose();
            host.replaceChildren(editor.querySelector('[data-page-layout-template]').content.cloneNode(true)); root = host.querySelector('[data-page-layout-editor]');
            root.querySelector('[data-layout-document]').value = JSON.stringify(document);
            builder = api.layout(root, { page: true, form: 'merchant-page-form', blocks: data.productBlocks, images: [...editor.querySelector('[data-slide-field=image_id]').options].filter(option => option.value).map(option => ({ id: option.value, label: option.textContent, url: option.dataset.imageUrl })), onChange: record, onError: failed, onSelect: value => { selection = value; tab = ['row', 'column'].includes(locate(value)?.kind) ? 'settings' : 'content'; render(); } });
            root.addEventListener('appearance:locate-layout',event=>{
                if (selection!=='tree') show('tree');
                editor.classList.remove('is-sidebar-hidden');
                editor.classList.add('is-canvas-hovered');
                const entry=tree.querySelector(`[data-structure-element="${event.detail.key}"]`);
                entry?.classList.add('navigation-tree-highlight');
                entry?.scrollIntoView({block:'center',behavior:'smooth'});
            },{signal:events.signal});
            root.addEventListener('appearance:layout-element-added', event => {
                if (selection !== 'tree') show('tree');
                tree.querySelector(`[data-structure-element="${event.detail.key}"] .structure-element-handle`)?.focus();
            }, {signal:events.signal});
            root.addEventListener('appearance:open-ready-library',event=>api.readySectionLibrary.open(root,event.detail?.after || ''),{signal:events.signal});
            root.querySelector('[data-page-node-tabs]').addEventListener('click', event => { const button = event.target.closest('[data-navigation-tab]'); if (button) { tab = button.dataset.navigationTab; renderFields(); } });
            root.querySelector('[data-page-node-tabs]').addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                const choices = [...event.currentTarget.querySelectorAll('button')].filter(button => !button.hidden), index = choices.indexOf(document.activeElement);
                if (index < 0) return;
                event.preventDefault(); const next = event.key === 'Home' ? choices[0] : event.key === 'End' ? choices.at(-1) : choices[(index + (event.key === 'ArrowRight' ? 1 : choices.length - 1)) % choices.length]; next.click(); next.focus();
            });
            loading = false;
        };
        const restore = next => {
            if (next < 0 || next >= history.length || dragging) return;
            position = next; mount(JSON.parse(history[next])); render(); changed();
        };
        const renderFields = () => {
            root.querySelectorAll('.navigation-panel-active,.navigation-node-path,.navigation-node-target,.navigation-field-hidden').forEach(node => node.classList.remove('navigation-panel-active', 'navigation-node-path', 'navigation-node-target', 'navigation-field-hidden'));
            root.querySelector('[data-page-node-tabs]').hidden = true;
            const found = locate(selection);
            if (!found) return;
            root.dataset.navigationMode = 'node';
            const panel = root.querySelector(`[data-layout-section-editor="${found.section.id}"]`);
            const target = found.kind === 'section' ? panel : panel.querySelector(`[data-layout-node="${found.node.id}"]`);
            panel.classList.add('navigation-panel-active'); panel.hidden = false;
            target.classList.add('navigation-node-target'); if (target.tagName === 'DETAILS') target.open = true;
            let parent = target.parentElement;
            while (parent && panel.contains(parent)) { parent.classList.add('navigation-node-path'); if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            const body = found.kind === 'element' ? target.querySelector('.layout-item-body') : found.kind === 'row' ? target.querySelector('.layout-row-body') : target;
            const tabs = root.querySelector('[data-page-node-tabs]'); tabs.hidden = false; tab = api.objectFields(body, tabs, tab);
        };
        const render = () => {
            if (!root) return;
            sortables.forEach(item => item.destroy()); sortables = []; path.replaceChildren(); tree.replaceChildren();
            if (!['tree', 'content'].includes(selection) && !locate(selection)) selection = 'tree';
            copy.hidden = selection !== 'content'; tree.hidden = selection !== 'tree';
            root.querySelector('[data-layout-add]').hidden = selection !== 'tree';
            path.className = 'page-composition-path';
            if (selection !== 'tree') path.append(button('Структура страницы', () => show('tree'), 'layers'));
            if (selection === 'content') path.append(el('strong', '', 'Основной текст'));
            const location = locate(selection);
            if (location) {
                const crumbs = el('nav', 'navigation-breadcrumbs'); crumbs.setAttribute('aria-label', 'Путь к элементу страницы');
                for (const [node, title] of [[location.section, location.section.label || 'Секция'], [location.row, 'Строка'], [location.column, 'Колонка']]) if (node) crumbs.append(button(title, () => builder.focus(node.id)));
                if (location.kind === 'element') crumbs.append(el('span', '', labels[location.node.type]));
                path.append(crumbs);
            }
            const tools = el('div', 'page-layout-history');
            const undo = command('undo-2', 'Отменить изменение макета страницы', () => restore(position - 1)); undo.disabled = position <= 0;
            const redo = command('redo-2', 'Повторить изменение макета страницы', () => restore(position + 1)); redo.disabled = position >= history.length - 1;
            tools.append(undo, redo); path.append(tools);
            if (selection === 'tree') { const ready = button('Библиотека', () => api.readySectionLibrary.open(root), 'layers'); ready.dataset.pageReadySections = ''; path.append(ready); }
            for (const placement of ['before', 'content', 'after']) {
                if (placement === 'content') { const content = button('Основной текст', () => show('content'), 'type'); content.dataset.pageContentEdit = ''; tree.append(content); continue; }
                const sections = documentState().sections.filter(section => (section.placement || 'after') === placement);
                if (!sections.length) continue;
                tree.append(el('h3', 'merchant-builder-group-title', placement === 'before' ? 'Над основным текстом' : 'Под основным текстом'));
                const group = el('div', 'navigation-tree');
                sections.forEach(section => {
                    const wrapper = el('section', 'navigation-tree-section'); wrapper.dataset.pageSection = section.id; wrapper.classList.toggle('is-disabled', section.enabled === false);
                    const heading = el('div', 'navigation-tree-heading'); const link = button(section.label || 'Секция', () => builder.focus(section.id), 'layers'); heading.append(link);
                    heading.append(command('eye-off', section.enabled === false ? 'Показать секцию' : 'Скрыть секцию', () => { const check = root.querySelector(`[data-section-control="layout:${section.id}"] input[type=checkbox]`); check.checked = !check.checked; check.dispatchEvent(new Event('change', { bubbles: true })); }));
                    wrapper.append(heading); link.addEventListener('mouseenter', () => highlight('section', section.id)); link.addEventListener('mouseleave', () => highlight('none', ''));
                    api.structure(section,wrapper,{target:root,scope:tree,sortables,focus:builder.focus,highlight,page:true});
                    const insert=command('plus','Добавить секцию после: '+section.label,()=>root.dispatchEvent(new CustomEvent('appearance:layout-command',{detail:{action:'add-section',key:section.id}})));
                    insert.classList.add('structure-section-insert');wrapper.append(insert);group.append(wrapper);
                }); tree.append(group);
                sortables.push(new Sortable(group, { draggable: '[data-page-section]', handle: '.navigation-tree-heading', animation: 150, onStart: () => { dragging = true; }, onEnd: () => queueMicrotask(() => { dragging = false; const sections = [...tree.querySelectorAll('[data-page-section]')].map(node => node.dataset.pageSection); root.dispatchEvent(new CustomEvent('appearance:layout-order', { detail: { sections } })); }) }));
            }
            renderFields();
        };
        mount(data.layout || { version: 1, sections: [] }); history = [JSON.stringify(documentState())]; position = 0; render();
        return {
            document: documentState, selection: () => selection,
            frameReady: frame => {
                root.dispatchEvent(new CustomEvent('appearance:canvas-ready', { detail: { frame } }));
                const doc=frame.contentDocument;
                doc.addEventListener('click',event=>{if(event.target.closest('[data-page-content]')&&!event.target.closest('a,button'))show('content');},{signal:events.signal});
                doc.addEventListener('mouseover',event=>{
                    const node=event.target.closest('[data-layout-element],[data-layout-column],[data-layout-row],[data-layout-section]');
                    highlight('none','');
                    editor.classList.add('is-canvas-hovered');
                    doc.documentElement.classList.add('has-canvas-pointer');
                    if(!node)return;
                    const kind=node.dataset.layoutElement?'element':node.dataset.layoutColumn?'column':node.dataset.layoutRow?'row':'section';
                    const id=node.getAttribute('data-layout-'+kind);
                    const selector=kind==='element'?`[data-page-element="${id}"]`:kind==='column'?`[data-structure-column="${id}"]`:kind==='row'?`[data-structure-row="${id}"]`:`[data-page-section="${id}"] > .navigation-tree-heading`;
                    tree.querySelector(selector)?.classList.add('navigation-tree-highlight');
                },{signal:events.signal});
                doc.addEventListener('mouseleave',()=>{editor.classList.remove('is-canvas-hovered');doc.documentElement.classList.remove('has-canvas-pointer');highlight('none','');},{signal:events.signal});
            },
            dispose: () => { events.abort(); builder?.dispose(); sortables.forEach(item => item.destroy()); host.replaceChildren(); tree.replaceChildren(); path.replaceChildren(); },
        };
    };
})();
