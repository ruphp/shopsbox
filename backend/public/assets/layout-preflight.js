(() => {
    const types = { heading: 'Заголовок', text: 'Текст', image: 'Изображение', button: 'Кнопка', products: 'Товары', html: 'HTML', divider: 'Разделитель' };
    const invalid = () => [{ code: 'invalid_document', severity: 'error', message: 'Не удалось прочитать макет. Обновите редактор.', node: '', section: '', surface: '', field: '' }];
    const safeLink = value => {
        if (!value) return true;
        if (value.length > 500 || /[\u0000-\u0020\u007f\\]/.test(value) || value.startsWith('//')) return false;
        if (value.startsWith('/') || /^#[a-zA-Z0-9_-]+$/.test(value)) return true;
        if (!/^https?:\/\//.test(value)) return false;
        try { return Boolean(new URL(value).hostname); } catch { return false; }
    };
    const scan = (document, enabled = null) => {
        if (document?.version !== 1 || !Array.isArray(document.sections) || document.sections.length > 24) return invalid();
        const issues = []; let count = 0;
        for (const section of document.sections) {
            if (!section || !Array.isArray(section.rows)) return invalid();
            if (section.enabled === false || (enabled && !enabled.includes('layout:' + section.id))) continue;
            for (const row of section.rows) {
                if (!row || !Array.isArray(row.columns)) return invalid();
                for (const column of row.columns) {
                    if (!column || !Array.isArray(column.elements)) return invalid();
                    for (const element of column.elements) {
                        if (!element || typeof element.id !== 'string' || !Object.hasOwn(types, element.type) || ++count > 100) return invalid();
                        const text = key => typeof element[key] === 'string' ? element[key].trim() : '';
                        const add = (code, message, field, severity = 'warning') => issues.push({ code, message, field, severity, node: element.id, section: typeof section.label === 'string' && section.label ? section.label : 'Секция', surface: section.surface || 'home', type: types[element.type] });
                        if (['heading', 'text'].includes(element.type) && !text('text')) add('empty_text', element.type === 'heading' ? 'Пустой заголовок.' : 'Пустой текстовый элемент.', 'text');
                        if (element.type === 'image') {
                            if (!text('image_id')) add('empty_image', 'Изображение не выбрано.', 'image_id');
                            else if (!text('alt') && element.decorative !== true) add('missing_alt', 'У изображения нет описания alt.', 'alt');
                        }
                        if (element.type === 'button') {
                            if (!text('label')) add('empty_button', 'У кнопки нет текста.', 'label');
                            if (!safeLink(text('url'))) add('invalid_link', 'Недопустимая ссылка кнопки.', 'url', 'error');
                        }
                        if (element.type === 'html' && !text('html')) add('empty_html', 'HTML-элемент пуст.', 'html');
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
                return { root, issues: scan(document, enabled) };
            } catch { return { root, issues: invalid() }; }
        };
        const focus = issue => {
            const root = scope();
            const exists = root && root === checkedRoot && [...root.querySelectorAll('[data-layout-node]')].some(node => node.dataset.layoutNode === issue.node);
            if (!exists) { status.textContent = 'Макет изменился. Выполните проверку ещё раз.'; return; }
            modal.close(); root.dispatchEvent(new CustomEvent('appearance:focus-layout-node', { detail: { key: issue.node } }));
            const tabs = root.querySelector(root === editor ? '[data-navigation-node-tabs]' : '[data-page-node-tabs]');
            const content = tabs?.querySelector('[data-navigation-tab=content]'); if (content && !content.hidden) content.click();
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
            const surfaces = { home: 'Главная', catalog: 'Каталог', product: 'Товар', page: 'Страница' };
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
