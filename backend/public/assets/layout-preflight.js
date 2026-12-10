(() => {
    const types = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', categories:'Категории', accordion:'Аккордеон', form: 'Форма обращения', quiz:'Квиз-подбор', promotion:'Акция с промокодом', html: 'HTML', divider: 'Разделитель' };
    Object.assign(types,{list:'Список',quotation:'Цитата',alert:'Уведомление',code:'Код',icon:'Иконка',description_list:'Список описаний',table:'Таблица'});
    Object.assign(types,{panel:'Панель',overlay:'Изображение с наложением',grid:'Сетка карточек',gallery:'Галерея'});
    Object.assign(types,{contacts:'Контакты магазина',footer_menu:'Меню'});
    for (const [type,[label]] of Object.entries(window.ShopsBoxEditor?.layoutHeaderModules || {})) types[type] = label;
    Object.assign(types,{catalog:'Каталог товаров',product:'Товар и покупка',cart:'Корзина и оформление заказа'});
    const requiredSection = key => /^shopsbox-system-(catalog|product|cart|page-content)$/.test(key);
    const boundCopy = { 'shopsbox-system-page-content-heading': '[data-page-title]', 'shopsbox-system-page-content-text': '[data-page-body]' };
    const invalid = () => [{ code: 'invalid_document', severity: 'error', message: 'Не удалось прочитать макет. Обновите редактор.', node: '', section: '', surface: '', field: '' }];
    const safeLink = (value, contactLinks = false) => {
        if (!value) return true;
        if (value.length > 500 || /[\u0000-\u0020\u007f\\]/.test(value) || value.startsWith('//')) return false;
        if (value.startsWith('/') || /^#[a-zA-Z0-9_-]+$/.test(value)) return true;
        if (contactLinks && /^tel:\+?(?:[().-]*[0-9]){3,32}[().-]*$/.test(value)) return true;
        if (contactLinks && /^mailto:[^@?]+@[^@?]+\.[^@?]+$/.test(value)) return true;
        if (!/^https?:\/\//.test(value)) return false;
        try { return Boolean(new URL(value).hostname); } catch { return false; }
    };
    const scan = (document, enabled = null) => {
        if (document?.version !== 1 || !Array.isArray(document.sections) || document.sections.length > 51 || document.sections.filter(section => !requiredSection(section?.id)).length > 48) return invalid();
        const issues = []; let count = 0;
        for (const section of document.sections) {
            if (!section || !Array.isArray(section.rows)) return invalid();
            const required = requiredSection(section.id);
            if (!required && (section.enabled === false || (enabled && !enabled.includes('layout:' + section.id)))) continue;
            for (const row of section.rows) {
                if (!row || !Array.isArray(row.columns)) return invalid();
                for (const column of row.columns) {
                    if (!column || !Array.isArray(column.elements)) return invalid();
                    for (const element of column.elements) {
                        if (!element || typeof element.id !== 'string' || !Object.hasOwn(types, element.type)) return invalid();
                        if (!(required && (element.id === section.id + '-element' || Object.hasOwn(boundCopy, element.id))) && ++count > 100) return invalid();
                        const text = key => typeof element[key] === 'string' ? element[key].trim() : '';
                        const add = (code, message, field, severity = 'warning') => issues.push({ code, message, field, severity, node: element.id, section: typeof section.label === 'string' && section.label ? section.label : 'Секция', surface: section.surface || 'home', type: types[element.type] });
                        if (['heading', 'text'].includes(element.type) && !text('text')) add('empty_text', element.type === 'heading' ? 'Пустой заголовок.' : 'Пустой текстовый элемент.', 'text');
                        if (['heading', 'text'].includes(element.type) && Object.hasOwn(element,'font_weight') && ![300,400,500,600,700,800].includes(element.font_weight)) add('invalid_font_weight','Выберите доступную насыщенность шрифта.','font_weight','error');
                        if (element.type === 'text' && Object.hasOwn(element,'format') && !['plain','html'].includes(element.format)) add('invalid_text_format','Выберите формат текста.','format','error');
                        if (element.type === 'contacts') {
                            const switches = ['show_phone','show_email','show_address'];
                            const malformed = switches.find(key => Object.hasOwn(element,key) && typeof element[key] !== 'boolean');
                            if (malformed) add('invalid_contacts','Проверьте видимость контактных данных.',malformed,'error');
                            else if (switches.every(key => element[key] === false)) add('contacts_hidden','Все контактные данные скрыты.','show_phone');
                        }
                        if (element.type === 'image') {
                            if (!text('image_id') && !text('mobile_image_id')) add('empty_image', 'Изображение не выбрано.', 'image_id');
                            else if (!text('alt') && element.decorative !== true) add('missing_alt', 'У изображения нет описания alt.', 'alt');
                        }
                        if (element.type === 'button') {
                            if (!text('label')) add('empty_button', 'У кнопки нет текста.', 'label');
                            if (!safeLink(text('url'), true)) add('invalid_link', 'Недопустимая ссылка кнопки.', 'url', 'error');
                        }
                        if (element.type === 'html' && !text('html')) add('empty_html', 'HTML-элемент пуст.', 'html');
                        if (element.type === 'accordion' && (!Array.isArray(element.items) || !element.items.length || element.items.some(item=>!item || typeof item.title!=='string' || !item.title.trim()))) add('empty_accordion','Заполните заголовки пунктов аккордеона.','title');
                        if (['list','description_list'].includes(element.type) && (!Array.isArray(element.items) || !element.items.length)) add('empty_items','Добавьте пункты.','text');
                        if (['quotation','alert'].includes(element.type) && !text('text')) add('empty_text','Заполните текст элемента.','text');
                        if (element.type==='code' && !text('code')) add('empty_code','Добавьте код для отображения.','code');
                        if (element.type==='table' && (!element.columns?.length || !element.rows?.length)) add('empty_table','Добавьте столбцы и строки таблицы.','table_cell');
                        if (element.type==='list' && Array.isArray(element.items) && element.items.some(item=>!safeLink(typeof item?.url==='string'?item.url:'',true))) add('invalid_link','Недопустимая ссылка пункта списка.','url','error');
                        if (element.type==='icon' && !safeLink(text('url'),true)) add('invalid_link','Недопустимая ссылка иконки.','url','error');
                        if(['panel','overlay'].includes(element.type) && !safeLink(text('url')))add('invalid_link','Недопустимая ссылка карточки.','url','error');
                        if(['grid','gallery'].includes(element.type) && (!Array.isArray(element.items) || !element.items.length))add('empty_items','Добавьте карточки.','title');
                        if(['grid','gallery'].includes(element.type) && Array.isArray(element.items) && element.items.some(item=>!safeLink(typeof item?.url==='string'?item.url:'')))add('invalid_link','Недопустимая ссылка карточки.','url','error');
                        if(element.type==='promotion') {
                            if(!text('coupon_code')) add('promotion_code','Не указан промокод акции.','coupon_code');
                            if(!safeLink(text('button_url'))) add('invalid_link','Недопустимая ссылка акции.','button_url','error');
                        }
                        if (['form','quiz'].includes(element.type) && element.enabled !== false) {
                            if (!text('privacy_slug') || !text('consent_slug')) add('form_documents', 'Для формы выберите опубликованные страницы политики и отдельного согласия.', !text('privacy_slug') ? 'privacy_slug' : 'consent_slug');
                        }
                        if(element.type==='quiz' && (!Array.isArray(element.questions) || !element.questions.length || element.questions.some(q=>!q || typeof q.title!=='string' || !q.title.trim() || !Array.isArray(q.options) || q.options.length<2 || q.options.some(o=>!o || typeof o.label!=='string' || !o.label.trim())))) add('quiz_questions','Заполните вопросы и ответы квиза.','questions','error');
                    }
                }
            }
        }
        return issues;
    };
    if (typeof module !== 'undefined' && module.exports) module.exports = { scan };
    if (typeof window === 'undefined') return;
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const open = editor.querySelector('[data-preflight-open]'), modal = editor.querySelector('[data-preflight-dialog]');
        if (!open || !modal) return;
        const list = modal.querySelector('[data-preflight-list]'), status = modal.querySelector('[data-preflight-status]');
        const events = new AbortController(), pageRoots = new WeakSet(); let timer = null, items = [], checkedRoot = null;
        const listen = (node, event, callback) => node.addEventListener(event, callback, { signal: events.signal });
        const scope = () => editor.dataset.merchantPageActive === '1' ? editor.querySelector('[data-page-layout-editor]') : editor;
        const collect = () => {
            const root = scope();
            if (!root) return { root: null, issues: [] };
            if (root !== editor && !pageRoots.has(root)) { listen(root, 'appearance:sections-changed', schedule); pageRoots.add(root); }
            try {
                const document = JSON.parse(root.querySelector('[data-layout-document]').value);
                const enabled = root === editor ? [...editor.querySelectorAll('[data-section-control] input[type=checkbox]:checked')].map(input => input.value) : null;
                if (root !== editor) {
                    const section = document.sections?.find(item => item.id === 'shopsbox-system-page-content');
                    for (const row of section?.rows || []) for (const column of row.columns) for (const element of column.elements) {
                        if (Object.hasOwn(boundCopy, element.id)) element.text = editor.querySelector(boundCopy[element.id]).value;
                    }
                }
                const issues=scan(document, enabled);
                if(root===editor && editor.querySelector('[name="storefront_tools[feedback][enabled]"][type=checkbox]')?.checked) {
                    for(const [key,label] of [['privacy_slug','политики'],['consent_slug','согласия']]) {
                        if(!editor.querySelector('[name="storefront_tools[feedback]['+key+']"]')?.value.trim()) issues.push({code:'widget_documents',severity:'warning',message:'Виджет связи: не указана страница '+label+'.',node:'',section:'',surface:'',field:key});
                    }
                }
                return { root, issues };
            } catch { return { root, issues: invalid() }; }
        };
        const focus = issue => {
            const root = scope();
            const exists = root && root === checkedRoot && [...root.querySelectorAll('[data-layout-node]')].some(node => node.dataset.layoutNode === issue.node);
            if (!exists) { status.textContent = 'Макет изменился. Выполните проверку ещё раз.'; return; }
            modal.close(); root.dispatchEvent(new CustomEvent('appearance:focus-layout-node', { detail: { key: issue.node } }));
            const tabs = root.querySelector(root === editor ? '[data-navigation-node-tabs]' : '[data-page-node-tabs]');
            const tab = tabs?.querySelector(issue.field === 'font_weight' ? '[data-navigation-tab=settings]' : '[data-navigation-tab=content]'); if (tab && !tab.hidden) tab.click();
            const target = [...root.querySelectorAll('[data-layout-node]')].find(node => node.dataset.layoutNode === issue.node);
            const field = [...(target?.querySelectorAll('[data-layout-field]') || [])].find(node => node.dataset.layoutField === issue.field);
            field?.scrollIntoView({ block: 'nearest' }); field?.focus();
        };
        const render = () => {
            const result = collect(); items = result.issues; checkedRoot = result.root;
            open.disabled = !result.root; open.querySelector('[data-preflight-count]').textContent = String(items.length);
            open.classList.toggle('has-issues', items.length > 0); open.setAttribute('aria-label', 'Проверка макета. Замечаний: ' + items.length);
            if (!modal.open) return;
            modal.querySelector('h2').textContent = result.root === editor ? 'Проверка оформления' : 'Проверка страницы';
            status.textContent = items.length ? 'Замечаний: ' + items.length : 'Замечаний в проверенных элементах нет.'; list.replaceChildren();
            const surfaces = { home: 'Главная', catalog: 'Каталог', product: 'Товар', cart: 'Корзина', page: 'Страница', footer: 'Подвал', top: 'Над содержимым', bottom: 'Под содержимым', sidebar: 'Боковая колонка' };
            for (const issue of items) {
                const row = document.createElement('li'); row.dataset.preflightCode = issue.code; row.className = 'is-' + issue.severity;
                const entry = document.createElement(issue.node ? 'button' : 'div');
                if (issue.node) { entry.type = 'button'; entry.addEventListener('click', () => focus(issue)); }
                const message = document.createElement('strong'); message.textContent = issue.message; entry.append(message);
                if (issue.node) { const path = document.createElement('span'); path.textContent = [surfaces[issue.surface] || issue.surface, issue.section, issue.type].join(' / '); entry.append(path); }
                row.append(entry); list.append(row);
            }
        };
        const schedule = () => { clearTimeout(timer); timer = setTimeout(render, 120); };
        listen(open, 'click', () => { modal.showModal(); render(); modal.querySelector('[data-preflight-close]').focus(); });
        listen(modal.querySelector('[data-preflight-close]'), 'click', () => modal.close());
        listen(modal.querySelector('[data-preflight-refresh]'), 'click', render);
        for (const event of ['input', 'change', 'appearance:sections-changed', 'appearance:merchant-page-updated', 'appearance:merchant-page-active']) listen(editor, event, schedule);
        listen(editor.querySelector('[data-appearance-frame]'), 'load', schedule);
        listen(editor, 'appearance:dispose', () => { events.abort(); clearTimeout(timer); });
        if (modal.open) modal.close(); render();
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {}; window.ShopsBoxEditor.preflight = initialize; initialize();
})();
