(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const lifecycle = new AbortController(); let pending;
        const el = (tag, className = '', text = '') => { const node = document.createElement(tag); node.className = className; node.textContent = text; return node; };
        const catalog = () => {
            if (!pending) {
                const url = new URL(editor.dataset.sectionLibraryUrl, location.href); url.searchParams.set('catalog','ready');
                pending = fetch(url, {credentials:'same-origin',headers:{Accept:'application/json'},signal:lifecycle.signal}).then(async response => {
                    const data = await response.json();
                    if (!response.ok || response.redirected || data.version !== 1 || !Array.isArray(data.items) || !Array.isArray(data.themes) || !Array.isArray(data.styles)) throw new Error('Не удалось открыть библиотеку секций.');
                    return data;
                }).catch(error => { pending = null; throw error; });
            }
            return pending;
        };
        const nativePages = new Map();
        const nativePage = url => {
            if (!nativePages.has(url)) nativePages.set(url, fetch(url, {credentials:'same-origin',signal:lifecycle.signal}).then(response => {
                if (!response.ok || response.redirected) throw new Error('Превью недоступно');
                return response.text();
            }).catch(error => { nativePages.delete(url); throw error; }));
            return nativePages.get(url);
        };
        const preview = (section, item = null, registerCleanup = () => {}) => {
            const box = el('div','ready-section-preview'); box.setAttribute('aria-hidden','true');
            if (item?.preview?.url && item.preview.section_id) {
                const url = new URL(item.preview.url, location.origin);
                if (url.origin !== location.origin || !url.pathname.startsWith('/templates/demo/')) return box;
                let disposed = false, height = 900;
                const frame = el('iframe'); frame.title = 'Предпросмотр секции'; frame.loading = 'lazy'; frame.tabIndex = -1;
                frame.setAttribute('sandbox','allow-same-origin'); frame.setAttribute('scrolling','no'); frame.referrerPolicy = 'no-referrer';
                frame.dataset.readyNativePreview = 'loading';
                box.style.position = 'relative';
                Object.assign(frame.style,{position:'absolute',border:'0',width:'1440px',height:height+'px',maxWidth:'none',left:'50%',top:'50%',transformOrigin:'center'});
                const fit = () => { frame.style.transform = 'translate(-50%,-50%) scale('+Math.min(box.clientWidth/1440,box.clientHeight/height)+')'; };
                const observer = new ResizeObserver(fit); observer.observe(box);
                registerCleanup(() => { disposed = true; observer.disconnect(); });
                frame.addEventListener('load',async () => {
                    if (disposed || !frame.contentDocument) return;
                    const doc = frame.contentDocument;
                    const target = doc.querySelector('[data-layout-section]');
                    if (!target) return;
                    await doc.fonts?.ready;
                    const backgroundUrls = [section.background_image_url,...section.rows.flatMap(row=>row.columns.map(column=>column.background_image_url))].filter(Boolean);
                    const backgrounds = backgroundUrls.map(url => { const image = doc.createElement('img'); image.src = new URL(url,location.href).href; return image; });
                    await Promise.all([...doc.images,...backgrounds].map(image => image.decode().catch(() => {})));
                    if (disposed) return;
                    doc.body.style.transform = '';
                    const bounds = target.getBoundingClientRect();
                    if (target.dataset.sectionHeight === 'viewport') target.style.minHeight = bounds.height+'px';
                    height = Math.max(1,Math.ceil(bounds.height));
                    doc.body.style.transform = 'translateY('+(-bounds.top)+'px)';
                    frame.style.height = height+'px'; fit();
                    frame.contentWindow.requestAnimationFrame(() => { if (!disposed) frame.dataset.readyNativePreview = 'ready'; });
                },{once:true});
                nativePage(url.href).then(html => {
                    if (disposed) return;
                    const doc = new DOMParser().parseFromString(html,'text/html');
                    const target = [...doc.querySelectorAll('[data-layout-section]')].find(node => node.dataset.layoutSection === item.preview.section_id);
                    if (!target) throw new Error('Превью недоступно');
                    let content = target.cloneNode(true);
                    for (let parent = target.parentElement; parent && parent !== doc.body; parent = parent.parentElement) {
                        const wrapper = parent.cloneNode(false); wrapper.append(content); content = wrapper;
                    }
                    doc.body.replaceChildren(content);
                    doc.querySelectorAll('script,base,meta[http-equiv="refresh"]').forEach(node => node.remove());
                    doc.querySelectorAll('img').forEach(image => image.loading = 'eager');
                    const reset = doc.createElement('style'); reset.textContent = 'html,body{margin:0!important;overflow:hidden!important}'; doc.head.append(reset);
                    frame.srcdoc = '<!doctype html>'+doc.documentElement.outerHTML; box.append(frame); fit();
                }).catch(error => {
                    if (disposed || error.name === 'AbortError') return;
                    observer.disconnect(); box.replaceChildren(el('span','ready-section-status','Превью недоступно'));
                });
                return box;
            }
            const content = el('div','ready-section-preview-content');
            for (const row of section.rows) {
                const line = el('div','ready-section-preview-row'); line.style.gridTemplateColumns = row.columns.map(column=>column.span+'fr').join(' ');
                for (const column of row.columns) {
                    const cell = el('div');
                    for (const item of column.elements) {
                        if (item.type === 'image') { const image = el('img'); image.src = item.image_url || '/assets/editor-icons/camera-off.svg'; image.alt = ''; image.loading = 'lazy'; cell.append(image); }
                        else if (['heading','text'].includes(item.type)) cell.append(el(item.type === 'heading' ? 'strong' : 'p','',item.text));
                        else if (item.type === 'button') cell.append(el('span','ready-preview-button',item.label));
                        else if (item.type === 'form' || item.type === 'quiz') cell.append(el('strong','',item.title),el('div','ready-preview-field','Имя'),el('div','ready-preview-field','Контакт'),el('span','ready-preview-button',item.submit_label));
                        else if (item.type === 'promotion') cell.append(el('strong','',item.title),el('p','',item.text),el('span','ready-preview-button',item.button_label));
                        else if (item.type === 'products') cell.append(el('strong','','Товарная подборка'));
                    }
                    line.append(cell);
                }
                content.append(line);
            }
            box.append(content); return box;
        };
        const mount = (host, target, after = '', inserted = () => {}, initialMode = 'sections') => {
            const events = new AbortController(); let disposed = false, data;
            let previewCleanups = [];
            const clearPreviews = () => { previewCleanups.forEach(cleanup => cleanup()); previewCleanups = []; };
            let mode=initialMode;
            host.replaceChildren(); host.classList.add('ready-section-library'); host.dataset.readyLibrary = '';
            const filters = el('div','ready-section-filters'), theme = el('select'), style = el('select');
            theme.dataset.readyTheme = ''; style.dataset.readyStyle = '';
            for (const [label,control] of [['Тематика',theme],['Оформление',style]]) { const field = el('label'); control.setAttribute('aria-label',label); field.append(el('span','',label),control); filters.append(field); }
            const archive = el('input'), archiveLabel = el('label','active-check');
            archive.type = 'checkbox'; archive.dataset.readyArchive = ''; archive.disabled = true;
            archiveLabel.append(archive,document.createTextNode(' Архив'));
            const browseable = item => archive.checked || item.archived !== true;
            const status = el('p','ready-section-status'), grid = el('div','landing-section-presets');status.setAttribute('role','status');status.dataset.readySectionsStatus = '';grid.dataset.readySections = '';
            const tabs=el('div','layout-picker-tabs');tabs.setAttribute('role','tablist');tabs.setAttribute('aria-label','Вид заготовок');
            for(const [key,label] of [['pages','Целые страницы'],['sections','Секции']]){const tab=el('button','',label);tab.type='button';tab.setAttribute('role','tab');tab.dataset.readyTab=key;tab.setAttribute('aria-selected',key===mode);tab.addEventListener('click',()=>{mode=key;tabs.querySelectorAll('button').forEach(button=>button.setAttribute('aria-selected',button===tab));if(mode==='pages'){if(!theme.value||theme.value==='common')theme.value='flowers';styles();style.value='';}if(data)render();},{signal:events.signal});tabs.append(tab);}
            host.append(tabs,filters,archiveLabel,status,grid);status.textContent = 'Загрузка...';
            const render = () => {
                clearPreviews();
                grid.replaceChildren(); status.textContent = '';
                if(mode==='pages'){
                    const visible=data.styles.filter(item=>browseable(item)&&(!theme.value||item.theme===theme.value)&&(!style.value||item.id===style.value));
                    if(!visible.length)status.textContent='Готовых страниц для этого фильтра пока нет.';
                    for(const item of visible){
                        const card=el('article','landing-section-preset ready-page-preset');card.dataset.readyPage=item.id;
                        if(item.archived === true)card.dataset.readyArchived = '';
                        const photo=el('img','ready-page-preview');photo.src='/assets/system-media/kit-previews/'+item.theme+'/'+item.id+'.webp';photo.alt='Главная страница: '+item.name;photo.loading='lazy';
                        const apply=el('button','button button-secondary','Открыть заготовку');apply.type='button';
                        apply.addEventListener('click',()=>{
                            if(!confirm('Открыть исходное оформление «'+item.name+'» вместо текущего макета в редакторе? Товары, заказы и страницы магазина не изменятся. Публичная витрина изменится только после публикации.'))return;
                            const url=new URL('/owner/store/appearance',location.origin);url.searchParams.set('kit',item.theme);url.searchParams.set('kit_style',item.id);
                            inserted();
                            const api=window.ShopsBoxEditor,leave=()=>api.requestEditorExit(null,url.href);
                            if(api.merchantPages?.active())api.merchantPages.leave(leave);else leave();
                        },{signal:events.signal});card.append(photo,el('strong','',item.name),el('small','',(data.themes.find(theme=>theme.id===item.theme)?.name || '')+' - исходная страница'+(item.archived === true?' - Архив':'')),apply);grid.append(card);
                    }
                    return;
                }
                const visible = data.items.filter(item=>browseable(item)&&(!theme.value || item.theme===theme.value)&&(!style.value || item.style===style.value));
                if (!visible.length) status.textContent = 'Заготовок пока нет.';
                for (const item of visible) {
                    const card = el('article','landing-section-preset');card.dataset.readyPreset = item.id;
                    if(item.archived === true)card.dataset.readyArchived = '';
                    const add = el('button','button button-secondary','Добавить');add.type = 'button';add.dataset.readySection = item.id;add.setAttribute('aria-label','Добавить: '+item.title);
                    add.addEventListener('click',()=>{
                        if (disposed || !target.isConnected) return;
                        let result;target.addEventListener('appearance:section-inserted',event=>{result=event.detail;},{once:true});
                        target.dispatchEvent(new CustomEvent('appearance:insert-layout-section',{detail:{section:item.section,after,preset:item.id}}));
                        if (result?.success) inserted();
                        else if (!disposed) status.textContent = result?.message || 'Не удалось добавить секцию.';
                    },{signal:events.signal});
                    card.append(preview(item.section,item,cleanup=>previewCleanups.push(cleanup)),el('strong','',item.title),el('small','',item.style_name+(item.archived === true?' - Архив':'')),add);grid.append(card);
                }
            };
            const styles = (selected = '') => { style.replaceChildren(new Option('Все оформления','')); const list=data.styles.filter(item=>browseable(item)&&(!theme.value || item.theme===theme.value));list.forEach(item=>style.append(new Option(item.name+(item.archived === true?' - Архив':''),item.id)));style.disabled=list.length===0;style.value=list.some(item=>item.id===selected)?selected:'';return list; };
            const load = () => catalog().then(result=>{
                if (disposed) return; data=result;
                theme.replaceChildren(new Option('Все тематики',''),...data.themes.map(item=>new Option(item.name,item.id)));
                theme.value='flowers'; const available=styles(); style.value=mode==='pages'?'':available[0]?.id || '';archive.disabled=false;render();
            }).catch(error=>{
                if (disposed || error.name==='AbortError') return;
                status.textContent=error.message || 'Нет связи с сервером.';const retry=el('button','button button-secondary','Повторить');retry.type='button';retry.addEventListener('click',()=>{retry.remove();load();},{signal:events.signal});grid.replaceChildren(retry);
            });
            archive.addEventListener('change',()=>{if(data){styles(style.value);render();}},{signal:events.signal});
            theme.addEventListener('change',()=>{styles();render();},{signal:events.signal});style.addEventListener('change',render,{signal:events.signal});load();
            return () => { disposed=true;events.abort();clearPreviews();host.classList.remove('ready-section-library');delete host.dataset.readyLibrary; };
        };
        let currentDialog;
        const open = (target, after = '', mode = 'sections') => {
            currentDialog?.close();
            const previous = document.activeElement;
            const dialog = el('dialog','appearance-block-dialog ready-library-dialog'); dialog.dataset.readyLibraryDialog = '';
            dialog.setAttribute('aria-label','Библиотека');
            const head = el('div','appearance-block-dialog-head'), title = el('h2','','Библиотека');
            const close = el('button','icon-button'); close.type='button';close.setAttribute('aria-label','Закрыть библиотеку');close.title='Закрыть библиотеку';
            const cross = el('img');cross.src='/assets/editor-icons/x.svg';cross.alt='';close.append(cross);head.append(title,close);
            const body = el('div','ready-library-body'),host=el('div');
            body.tabIndex=0;body.setAttribute('role','region');body.setAttribute('aria-label','Содержимое библиотеки');
            body.append(host);dialog.append(head,body);document.body.append(dialog);currentDialog=dialog;
            close.addEventListener('click',()=>dialog.close());dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close();});
            const disposeView=mount(host,target,after,()=>dialog.close(),mode);
            dialog.addEventListener('close',()=>{disposeView();dialog.remove();if(currentDialog===dialog)currentDialog=null;if(previous?.isConnected&&!currentDialog)previous.focus({preventScroll:true});},{once:true});
            dialog.showModal();
        };
        window.ShopsBoxEditor.readySectionLibrary = { mount, open, catalog, preview, original:async id=>{const data=await catalog();const item=data.items.find(item=>item.id===id);if(!item)throw new Error('Исходная секция недоступна.');return structuredClone(item.section);} };
        editor.addEventListener('appearance:dispose',()=>{currentDialog?.close();lifecycle.abort();},{once:true});
    };
    window.ShopsBoxEditor=window.ShopsBoxEditor||{};window.ShopsBoxEditor.readySections=initialize;initialize();
})();
