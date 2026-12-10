(() => {
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.structure = (section, wrapper, settings) => {
        const {target, focus, highlight, sortables, scope, page = false} = settings;
        target.dataset.structureId ||= crypto.randomUUID();
        const make = (tag, cls = '', text = '') => { const node=document.createElement(tag);node.className=cls;node.textContent=text;return node; };
        const icon = name => { const image=make('img');image.src='/assets/editor-icons/'+name+'.svg';image.alt='';return image; };
        const command = (name,label,run,cls='') => {
            const button=make('button','icon-button '+cls);button.type='button';button.title=label;button.setAttribute('aria-label',label);button.append(icon(name));
            button.addEventListener('click',event=>{event.stopPropagation();run();});return button;
        };
        const send = (action,key,extra={}) => target.dispatchEvent(new CustomEvent('appearance:layout-command',{detail:{action,key,...extra}}));
        const tools = (kind,key) => {
            const bar=make('div','structure-tools');
            bar.append(command('locate-fixed','Показать в предпросмотре',()=>highlight(kind,key,true)),command('pencil','Редактировать',()=>focus(key)),command('copy','Копировать',()=>send('copy',key)),command('trash-2','Удалить',()=>send('delete',key)));
            return bar;
        };
        const hover = (node,kind,key) => {
            node.addEventListener('mouseenter',()=>highlight(kind,key));node.addEventListener('mouseleave',()=>highlight('',''));
            node.addEventListener('focusin',()=>highlight(kind,key));node.addEventListener('focusout',()=>highlight('',''));
        };
        const addElement = (column,before='') => command('plus','Добавить элемент',()=>target.dispatchEvent(new CustomEvent('appearance:add-layout-element',{detail:{column,before}})),'structure-insert');
        const labels={heading:'Заголовок',text:'Текст',image:'Изображение',button:'Кнопка',products:'Товары',categories:'Категории',accordion:'Аккордеон',form:'Форма обращения',quiz:'Квиз-подбор',promotion:'Акция с промокодом',html:'HTML',divider:'Разделитель'};
        const icons={heading:'heading',text:'type',image:'image',button:'mouse-pointer-2',products:'shopping-bag',categories:'grid-2x2',accordion:'list',form:'message-circle',quiz:'layers',promotion:'ticket-percent',html:'code',divider:'minus'};
        Object.assign(labels,{list:'Список',quotation:'Цитата',alert:'Уведомление',code:'Код',icon:'Иконка',description_list:'Список описаний',table:'Таблица'});
        Object.assign(icons,{list:'list',quotation:'type',alert:'message-circle',code:'code',icon:'heart',description_list:'list',table:'grid-2x2'});
        Object.assign(labels,{panel:'Панель',overlay:'Изображение с наложением',grid:'Сетка карточек',gallery:'Галерея'});
        Object.assign(icons,{panel:'panel-left',overlay:'image',grid:'grid-2x2',gallery:'image'});
        Object.assign(labels,{contacts:'Контакты магазина'});
        Object.assign(icons,{contacts:'smartphone'});
        wrapper.querySelector('.navigation-tree-heading')?.append(tools('section',section.id));
        const rows=make('div','structure-rows');rows.dataset.structureRows=section.id;
        section.rows.forEach((row,index)=>{
            const rowBox=make('div','structure-row');rowBox.dataset.structureRow=row.id;
            const rowHead=make('div','structure-row-head');
            const edit=command('grip-vertical','Строка '+(index+1),()=>focus(row.id),'structure-row-handle');rowHead.append(edit,make('span','','Строка '+(index+1)),tools('row',row.id));hover(rowHead,'row',row.id);rowBox.append(rowHead);
            const grid=make('div','navigation-tree-columns');grid.style.setProperty('--tree-columns',row.columns.length);
            row.columns.forEach((column,c)=>{
                const box=make('div','navigation-tree-column');box.dataset.structureColumn=column.id;
                if(page)box.dataset.pageColumn=column.id;else box.dataset.navigationColumn=column.id;
                const colHead=command('columns-2','Настройки колонки '+(c+1),()=>focus(column.id),'structure-column-head');hover(colHead,'column',column.id);box.append(colHead);
                const list=make('div','structure-elements');list.dataset.structureElements=column.id;
                column.elements.forEach(node=>{
                    const item=make('div','structure-element');item.dataset.structureElement=node.id;
                    if(page)item.dataset.pageElement=node.id;else item.dataset.navigationElement=node.id;
                    const title=make('button','navigation-item structure-element-handle');title.type='button';title.append(icon(icons[node.type]),make('span','',labels[node.type] || 'Элемент'));title.title=node.text || node.label || node.title || labels[node.type];title.addEventListener('click',()=>focus(node.id));
                    item.append(title,tools('element',node.id),addElement(column.id,node.id));hover(item,'element',node.id);list.append(item);
                });
                box.append(list,addElement(column.id));grid.append(box);
                sortables.push(new Sortable(list,{group:'structure-elements-'+target.dataset.structureId,draggable:'[data-structure-element]',handle:'.structure-element-handle',animation:150,fallbackOnBody:true,onStart:()=>target.dispatchEvent(new Event('appearance:drag-start')),onMove:event=>event.to===event.from || event.to.children.length<12,onEnd:()=>queueMicrotask(()=>{
                    const columns=[...scope.querySelectorAll('[data-structure-elements]')].map(list=>({id:list.dataset.structureElements,elements:[...list.children].map(node=>node.dataset.structureElement)}));
                    target.dispatchEvent(new CustomEvent('appearance:layout-order',{detail:{columns}}));target.dispatchEvent(new Event('appearance:drag-end'));
                })}));
            });rowBox.append(grid);rows.append(rowBox);
        });
        wrapper.append(rows,command('plus','Добавить пустую строку',()=>send('add-row',section.id),'structure-add-row'));
        sortables.push(new Sortable(rows,{group:'structure-rows-'+target.dataset.structureId,draggable:'[data-structure-row]',handle:'.structure-row-handle',animation:150,fallbackOnBody:true,onStart:()=>target.dispatchEvent(new Event('appearance:drag-start')),onMove:event=>event.to===event.from || event.to.children.length<6,onEnd:()=>queueMicrotask(()=>{
            const rows=[...scope.querySelectorAll('[data-structure-rows]')].map(list=>({id:list.dataset.structureRows,rows:[...list.children].map(node=>node.dataset.structureRow)}));
            target.dispatchEvent(new CustomEvent('appearance:layout-order',{detail:{rows}}));target.dispatchEvent(new Event('appearance:drag-end'));
        })}));
    };
})();
