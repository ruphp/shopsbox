(() => {
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.structure = (section, wrapper, settings) => {
        const {target, focus, highlight, sortables, scope, page = false, required = false, singleSection = false} = settings;
        const locked = key => (singleSection && key === section.id) || required && (key === section.id || key.startsWith(section.id + '-'));
        target.dataset.structureId ||= crypto.randomUUID();
        const make = (tag, cls = '', text = '') => { const node=document.createElement(tag);node.className=cls;node.textContent=text;return node; };
        const icon = name => { const image=make('img');image.src='/assets/editor-icons/'+name+'.svg';image.alt='';return image; };
        const command = (name,label,run,cls='') => {
            const button=make('button','icon-button '+cls);button.type='button';button.title=label;button.setAttribute('aria-label',label);button.append(icon(name));
            button.addEventListener('click',event=>{event.stopPropagation();run();});return button;
        };
        const send = (action,key,extra={}) => target.dispatchEvent(new CustomEvent('appearance:layout-command',{detail:{action,key,...extra}}));
        const tools = (kind,key,canCopy = true) => {
            const bar=make('div','structure-tools');
            bar.append(command('locate-fixed','Показать в предпросмотре',()=>highlight(kind,key,true)),command('pencil','Редактировать',()=>focus(key)));
            if (!locked(key)) {
                if (canCopy) bar.append(command('copy','Копировать',()=>send('copy',key)));
                bar.append(command('trash-2','Удалить',()=>send('delete',key)));
            }
            return bar;
        };
        const hover = (node,kind,key) => {
            node.addEventListener('mouseenter',()=>highlight(kind,key));node.addEventListener('mouseleave',()=>highlight('',''));
            node.addEventListener('focusin',()=>highlight(kind,key));node.addEventListener('focusout',()=>highlight('',''));
        };
        const addElement = (column,after='') => command('plus','Добавить элемент',()=>target.dispatchEvent(new CustomEvent('appearance:add-layout-element',{detail:{column,after}})),'structure-insert');
        const labels={heading:'Заголовок',text:'Текст',image:'Изображение',button:'Кнопка',products:'Товары',categories:'Категории',accordion:'Аккордеон',form:'Форма обращения',quiz:'Квиз-подбор',promotion:'Акция с промокодом',html:'HTML',divider:'Разделитель'};
        const icons={heading:'heading',text:'type',image:'image',button:'mouse-pointer-2',products:'shopping-bag',categories:'grid-2x2',accordion:'list',form:'message-circle',quiz:'layers',promotion:'ticket-percent',html:'code',divider:'minus'};
        Object.assign(labels,{list:'Список',quotation:'Цитата',alert:'Уведомление',code:'Код',icon:'Иконка',description_list:'Список описаний',table:'Таблица'});
        Object.assign(icons,{list:'list',quotation:'type',alert:'message-circle',code:'code',icon:'heart',description_list:'list',table:'grid-2x2'});
        Object.assign(labels,{panel:'Панель',overlay:'Изображение с наложением',grid:'Сетка карточек',gallery:'Галерея'});
        Object.assign(icons,{panel:'panel-left',overlay:'image',grid:'grid-2x2',gallery:'image'});
        Object.assign(labels,{contacts:'Контакты магазина',footer_menu:'Меню'});
        Object.assign(icons,{contacts:'smartphone',footer_menu:'list'});
        Object.assign(labels,{catalog:'Каталог товаров',product:'Товар и покупка',cart:'Корзина и оформление заказа'});
        Object.assign(icons,{catalog:'shopping-bag',product:'shopping-bag',cart:'shopping-cart'});
        const headerModules = window.ShopsBoxEditor.layoutHeaderModules || {};
        Object.entries(headerModules).forEach(([type,[label,icon]]) => { labels[type] = label; icons[type] = icon; });
        wrapper.classList.add('has-structure');
        const heading=wrapper.querySelector('.navigation-tree-heading');
        if (heading) heading.firstElementChild.after(tools('section',section.id));
        const rows=make('div','structure-rows');rows.dataset.structureRows=section.id;
        section.rows.forEach(row=>{
            const rowBox=make('div','structure-row');rowBox.dataset.structureRow=row.id;
            if (locked(row.id)) rowBox.dataset.structureLocked = '';
            const rowHead=make('div','structure-row-head');
            rowHead.append(tools('row',row.id));hover(rowHead,'row',row.id);rowBox.append(rowHead);
            const grid=make('div','navigation-tree-columns');grid.style.setProperty('--tree-columns',row.columns.map(column=>'minmax(0, '+column.span+'fr)').join(' '));
            row.columns.forEach((column,c)=>{
                const box=make('div','navigation-tree-column');box.dataset.structureColumn=column.id;
                if(page)box.dataset.pageColumn=column.id;else box.dataset.navigationColumn=column.id;
                const colHead=command('columns-2','Настройки колонки '+(c+1),()=>focus(column.id),'structure-column-head');hover(colHead,'column',column.id);box.append(colHead);
                const list=make('div','structure-elements');list.dataset.structureElements=column.id;
                column.elements.forEach(node=>{
                    const item=make('div','structure-element');item.dataset.structureElement=node.id;
                    if (locked(node.id)) item.dataset.structureLocked = '';
                    if(page)item.dataset.pageElement=node.id;else item.dataset.navigationElement=node.id;
                    const label = labels[node.type] || 'Элемент';
                    const title=make('button','navigation-item structure-element-handle');title.type='button';title.append(icon(icons[node.type] || 'layers'),make('span','',label));title.title=node.text || node.label || node.title || label;title.addEventListener('click',()=>focus(node.id));
                    item.append(title,tools('element',node.id,node.type!=='catalog' && !Object.hasOwn(headerModules,node.type)));
                    if (node!==column.elements.at(-1)) item.append(addElement(column.id,node.id));
                    hover(item,'element',node.id);list.append(item);
                });
                box.append(list,addElement(column.id));grid.append(box);
                sortables.push(new Sortable(list,{group:'structure-elements-'+target.dataset.structureId,draggable:'[data-structure-element]:not([data-structure-locked])',handle:'.structure-element-handle',animation:150,fallbackOnBody:true,onStart:()=>target.dispatchEvent(new Event('appearance:drag-start')),onMove:event=>event.to===event.from || event.to.children.length<12,onEnd:()=>queueMicrotask(()=>{
                    const columns=[...scope.querySelectorAll('[data-structure-elements]')].map(list=>({id:list.dataset.structureElements,elements:[...list.children].map(node=>node.dataset.structureElement)}));
                    target.dispatchEvent(new CustomEvent('appearance:layout-order',{detail:{columns}}));target.dispatchEvent(new Event('appearance:drag-end'));
                })}));
            });
            const handle=command('grip-vertical','Настройки и перенос контейнера',()=>focus(row.id),'structure-row-handle');
            hover(handle,'row',row.id);
            rowBox.append(grid,handle,command('plus','Добавить пустой контейнер',()=>send('add-row',row.id),'structure-add-row'));
            rows.append(rowBox);
        });
        wrapper.append(rows);
        wrapper.addEventListener('pointerdown',event=>{
            if (event.pointerType!=='touch') return;
            scope.querySelectorAll('.structure-touch-active').forEach(node=>node.classList.remove('structure-touch-active'));
            wrapper.classList.add('structure-touch-active');
            event.target.closest('.structure-row')?.classList.add('structure-touch-active');
            event.target.closest('.navigation-tree-column')?.classList.add('structure-touch-active');
            event.target.closest('.structure-element')?.classList.add('structure-touch-active');
        });
        sortables.push(new Sortable(rows,{group:'structure-rows-'+target.dataset.structureId,draggable:'[data-structure-row]:not([data-structure-locked])',handle:'.structure-row-handle',animation:150,fallbackOnBody:true,onStart:()=>target.dispatchEvent(new Event('appearance:drag-start')),onMove:event=>event.to===event.from || event.to.children.length<6,onEnd:()=>queueMicrotask(()=>{
            const rows=[...scope.querySelectorAll('[data-structure-rows]')].map(list=>({id:list.dataset.structureRows,rows:[...list.children].map(node=>node.dataset.structureRow)}));
            target.dispatchEvent(new CustomEvent('appearance:layout-order',{detail:{rows}}));target.dispatchEvent(new Event('appearance:drag-end'));
        })}));
    };
})();
