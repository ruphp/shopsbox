(() => {
    document.querySelectorAll('[data-lead-popup]').forEach(popup => {
        if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
        const trigger=popup.querySelector('[data-lead-open]'),fallback=popup.querySelector('[data-lead-fallback]');
        const content=popup.querySelector('[data-lead-dialog-content]'),close=popup.querySelector('[data-lead-close]');
        const dialog=document.createElement('dialog');
        dialog.id=trigger.getAttribute('aria-controls'); dialog.className='store-lead-dialog';
        dialog.dataset.leadDialog='';dialog.setAttribute('aria-labelledby',dialog.id+'-title');
        dialog.append(content);popup.append(dialog);fallback.hidden=true;close.hidden=false;trigger.hidden=false;
        popup.classList.add('is-enhanced');
        trigger.addEventListener('click',event=>{
            event.preventDefault();
            if (document.querySelector('dialog[open]')) return;
            dialog.showModal();trigger.setAttribute('aria-expanded','true');
            dialog.querySelector('input:not([type=hidden]):not([name=website]):not(:disabled)')?.focus();
        });
        close.addEventListener('click',()=>dialog.close());
        dialog.addEventListener('click',event=>{
            const box=dialog.getBoundingClientRect();
            if(event.target===dialog && (event.clientX<box.left || event.clientX>box.right || event.clientY<box.top || event.clientY>box.bottom)) dialog.close();
        });
        dialog.addEventListener('close',()=>{trigger.setAttribute('aria-expanded','false');trigger.focus({preventScroll:true});});
        if (!popup.hasAttribute('data-store-contact-widget')) return;
        const banner=document.querySelector('[data-store-cookie-banner]'),cart=document.querySelector('[data-header-cart]');
        const position=()=>{
            const occupied=banner?.classList.contains('is-visible') ? banner.getBoundingClientRect().height+16 : 0;
            popup.style.setProperty('--store-lead-cookie-space',occupied+'px');
            trigger.hidden=innerHeight-occupied<100 || !!cart?.open;
        };
        if(banner) {
            new ResizeObserver(position).observe(banner);
            new MutationObserver(position).observe(banner,{attributes:true,attributeFilter:['class']});
        }
        cart?.addEventListener('toggle',position);window.addEventListener('resize',position);position();
    });
    document.querySelectorAll('[data-store-lead-form]').forEach(form => {
        let busy = false, pending = null;
        const submit = form.querySelector('button[type=submit]');
        const status = form.querySelector('[data-lead-status]');
        const originalLabel = submit.textContent;
        const fields = [...form.querySelectorAll('input,textarea')];
        const show = (message, error = false) => {
            status.textContent = message;
            status.hidden = false;
            status.classList.toggle('is-error', error);
            status.setAttribute('role', error ? 'alert' : 'status');
        };
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.dataset.preview === '1') return;
            if (busy) return;
            if (!pending && !form.reportValidity()) return;
            pending ||= new URLSearchParams(new FormData(form));
            busy = true;
            submit.disabled = true;
            submit.textContent = 'Отправка...';
            show('Отправка...');
            form.setAttribute('aria-busy', 'true');
            fields.forEach(field => { field.disabled = true; });
            form.dispatchEvent(new CustomEvent('shopsbox:lead-state',{detail:{locked:true,accepted:false}}));
            let confirmed = false;
            let accepted = false;
            try {
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 15000);
                let response;
                try { response = await fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded'}, body: pending.toString(), signal: controller.signal}); }
                finally { clearTimeout(timer); }
                const result = await response.json();
                if (response.ok && result.accepted === true && /^[a-f0-9]{32,64}$/.test(result.receipt || '')) {
                    confirmed = true;
                    accepted = true;
                    pending = null;
                    form.reset();
                    form.elements.receipt.value = form.elements.receipt.defaultValue = result.receipt;
                    show(result.message || 'Обращение передано магазину.');
                } else if ([403, 422, 429].includes(response.status) && result.accepted === false) {
                    confirmed = true;
                    pending = null;
                    show(result.message || 'Проверьте поля и повторите отправку.', true);
                } else throw new Error('Unconfirmed submission');
            } catch {
                show('Не удалось подтвердить отправку. Повторите проверку, чтобы не создать дубликат.', true);
            } finally {
                busy = false;
                submit.disabled = false;
                submit.textContent = pending ? 'Проверить отправку' : originalLabel;
                form.removeAttribute('aria-busy');
                if (confirmed) fields.forEach(field => { field.disabled = false; });
                form.dispatchEvent(new CustomEvent('shopsbox:lead-state',{detail:{locked:pending!==null,accepted}}));
            }
        });
    });
})();
