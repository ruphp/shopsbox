(() => {
    'use strict';
    const cart = document.querySelector('[data-header-cart]');
    const dialog = document.querySelector('[data-quick-order-dialog]');
    const money = (minor, currency) => new Intl.NumberFormat('ru-RU', {style: 'currency', currency}).format(minor / 100);
    const request = async (url, options = {}) => {
        const controller = new AbortController(), timer = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(url, {credentials: 'same-origin', redirect: 'error', ...options, signal: controller.signal, headers: {Accept: 'application/json'}});
            const result = await response.json();
            if (!response.ok) throw Object.assign(new Error(result.error || 'Не удалось выполнить запрос.'), {result, uncertain: response.status >= 500});
            return result;
        } catch (failure) {
            if (failure.name === 'AbortError' || failure instanceof TypeError || failure instanceof SyntaxError) throw Object.assign(new Error('Нет подтверждения от сервера. Повторите отправку.'), {uncertain:true});
            throw failure;
        } finally { clearTimeout(timer); }
    };
    let revision = 0;
    if (cart) {
        const header = cart.closest('header'), banner = document.querySelector('[data-store-cookie-banner]');
        const position = () => {
            const top = innerWidth <= 760 ? Math.max(12, header.getBoundingClientRect().bottom + 8) : cart.querySelector('summary').getBoundingClientRect().bottom + 10;
            const bottom = banner?.classList.contains('is-visible') ? Math.min(innerHeight, banner.getBoundingClientRect().top - 12) : innerHeight - 16;
            cart.style.setProperty('--cart-panel-top', top + 'px'); cart.style.setProperty('--cart-panel-max-height', Math.max(40, Math.min(560, bottom - top)) + 'px');
            if (bottom - top < 40) cart.open = false;
        };
        const observer = new ResizeObserver(position); observer.observe(header); if (banner) { observer.observe(banner); new MutationObserver(position).observe(banner, {attributes:true,attributeFilter:['class']}); }
        window.addEventListener('resize', position); window.addEventListener('scroll', position, {passive:true}); cart.addEventListener('toggle', position);
    }
    const refresh = async () => {
        if (!cart?.dataset.summaryUrl) return;
        const current = ++revision, status = cart.querySelector('[data-header-cart-status]'), retry = cart.querySelector('[data-header-cart-retry]');
        retry.hidden = true;
        try {
            const data = await request(cart.dataset.summaryUrl);
            if (current !== revision) return;
            if (!Array.isArray(data.items) || !Number.isInteger(data.count)) throw new Error('Не удалось обновить корзину.');
            cart.querySelector('[data-header-cart-count]').textContent = data.count;
            cart.querySelector('summary').setAttribute('aria-label', 'Корзина, товаров: ' + data.count);
            cart.querySelector('[data-header-cart-checkout]').hidden = data.count === 0 || data.checkoutAvailable === false;
            const list = cart.querySelector('[data-header-cart-items]'); list.replaceChildren();
            for (const item of data.items) {
                const row = document.createElement('div'), content = document.createElement('div'), link = document.createElement('a'), info = document.createElement('span');
                row.className = 'header-cart-item';
                if (item.image) { const image = document.createElement('img'); image.src = item.image; image.alt = ''; row.append(image); }
                else { const placeholder = document.createElement('img'); placeholder.src = '/assets/editor-icons/camera-off.svg'; placeholder.alt = 'Нет фотографии'; row.append(placeholder); }
                link.href = item.url; link.textContent = item.name; info.textContent = [item.variant, item.quantity + ' шт.', money(item.totalMinor, data.currency)].filter(Boolean).join(' - ');
                content.append(link, info); row.append(content); list.append(row);
            }
            status.textContent = data.couponError || (data.count ? (data.more ? 'Ещё позиций в корзине: ' + data.more : '') : 'Корзина пуста');
            cart.querySelector('[data-header-cart-total]').textContent = data.count ? 'Товары: ' + money(data.totalMinor, data.currency) + (data.discountMinor ? ' (скидка ' + money(data.discountMinor,data.currency) + ')' : '') : '';
            const progress = cart.querySelector('[data-header-delivery-progress]'), offer = data.deliveryProgress;
            if (progress) progress.hidden = !offer;
            if (progress && offer) {
                progress.querySelector('p').textContent = offer.remainingMinor > 0 ? 'До бесплатной доставки курьером магазина ещё ' + money(offer.remainingMinor,data.currency) : 'Доставка курьером магазина бесплатна';
                progress.querySelector('progress').value = offer.percent;
                progress.querySelector('small').textContent = 'Зона: ' + offer.zone + '. По сумме товаров до скидок.';
            }
        } catch (failure) { if (current === revision) { status.textContent = 'Не удалось обновить корзину.'; retry.hidden = false; cart.querySelector('[data-header-delivery-progress]')?.setAttribute('hidden',''); } }
    };
    cart?.querySelector('[data-header-cart-close]').addEventListener('click', () => { cart.open = false; cart.querySelector('summary').focus(); });
    cart?.querySelector('[data-header-cart-retry]').addEventListener('click', refresh);
    cart?.addEventListener('toggle', () => { if (cart.open) refresh(); });
    document.addEventListener('click', event => { if (cart?.open && !cart.contains(event.target)) cart.open = false; });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && cart?.open) { cart.open = false; cart.querySelector('summary').focus(); } });
    document.addEventListener('shopsbox:cart-updated', event => {
        refresh();
        if (!cart || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        cart.classList.remove('is-pulsing'); void cart.offsetWidth; cart.classList.add('is-pulsing');
        const image = event.detail.source?.closest('.product-card')?.querySelector('.product-media > img'), target = cart.getBoundingClientRect();
        if (!image || target.top < 0 || target.bottom > innerHeight) return;
        const box = image.getBoundingClientRect(); if (box.bottom < 0 || box.top > innerHeight) return;
        const ghost = image.cloneNode(); ghost.removeAttribute('srcset'); ghost.removeAttribute('sizes'); ghost.className = 'cart-flight'; ghost.style.left = (box.x + box.width / 2 - 24) + 'px'; ghost.style.top = (box.y + box.height / 2 - 24) + 'px'; document.body.append(ghost);
        const animation = ghost.animate([{transform:'translate(0,0) scale(1)',opacity:.9},{transform:`translate(${target.x + target.width / 2 - box.x - box.width / 2}px,${target.y + target.height / 2 - box.y - box.height / 2}px) scale(.25)`,opacity:.1}],{duration:450,easing:'ease-in'});
        animation.finished.then(() => ghost.remove(), () => ghost.remove());
    });
    refresh(); window.addEventListener('pageshow', event => { if (event.persisted) refresh(); }); window.addEventListener('focus', refresh);
    document.addEventListener('submit', async event => {
        const form = event.target.closest('.add-to-cart'); if (!form || event.defaultPrevented) return;
        event.preventDefault(); if (form.dataset.purchasePreview === '1' || form.dataset.cartBusy === '1') return;
        if (form.elements.variant_id && !form.elements.variant_id.value) return;
        const data = new FormData(form), fingerprint = new URLSearchParams(data).toString();
        if (form.dataset.cartFingerprint !== fingerprint) { form.dataset.cartFingerprint = fingerprint; form.dataset.cartRequestId = crypto.randomUUID(); }
        data.set('request_id', form.dataset.cartRequestId);
        let status = form.querySelector('[data-pdp-cart-status]');
        if (!status) { status = document.createElement('p'); status.dataset.pdpCartStatus = ''; status.setAttribute('role','status'); form.append(status); }
        const controls = [...form.querySelectorAll('button,input,select')].map(control => [control, control.disabled]);
        form.dataset.cartBusy = '1'; controls.forEach(([control]) => control.disabled = true); status.textContent = '';
        try {
            const result = await request(form.action, {method:'POST',body:data});
            if (result.accepted !== true || result.productId !== data.get('product_id') || (result.variantId || '') !== (data.get('variant_id') || '')) throw new Error('Нет подтверждения от сервера. Повторите отправку.');
            delete form.dataset.cartRequestId; delete form.dataset.cartFingerprint; status.textContent = 'Добавлено в корзину';
            document.dispatchEvent(new CustomEvent('shopsbox:cart-updated',{detail:{...result,source:form}}));
        } catch (failure) { status.textContent = failure.message || 'Не удалось добавить товар.'; }
        finally { delete form.dataset.cartBusy; controls.forEach(([control,disabled]) => control.disabled = disabled); }
    });
    if (!dialog) return;
    const content = dialog.querySelector('[data-quick-content]'), error = dialog.querySelector('[data-quick-error]'), retry = dialog.querySelector('[data-quick-refresh]');
    // Keep an uncertain submission intact when retrying or reopening the dialog.
    let source = null, preparing = false, submitting = false, applyingCoupon = false, opener = null, prepareGeneration = 0, pendingCheckout = null;
    const showError = text => { error.textContent = text; error.hidden = !text; if (text && dialog.open) error.scrollIntoView({block:'nearest'}); };
    const close = () => { if (submitting) return; prepareGeneration++; preparing = false; applyingCoupon = false; dialog.close(); opener?.focus(); };
    dialog.querySelector('[data-quick-close]').addEventListener('click', close);
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
    const delivery = () => {
        const form = content.querySelector('form'); if (!form) return;
        const option = form.elements.delivery_method.selectedOptions[0], price = option.dataset.price;
        const address = form.querySelector('[data-quick-address]'); address.hidden = option.value !== 'courier'; form.elements.delivery_address.required = !address.hidden;
        form.querySelector('[data-quick-delivery-info]').textContent = option.dataset.instructions;
        const total = form.querySelector('[data-quick-total]'); total.textContent = (price === '' ? 'Товары без доставки: ' : 'Итого: ') + money(Number(total.dataset.itemsTotal) + Number(price || 0), total.dataset.currency) + (price === '' ? '. Доставку и окончательную сумму магазин согласует до оплаты.' : '');
    };
    const restoreFields = values => {
        if (!values) return;
        for (const name of ['customer_name','customer_phone','customer_email','comment','delivery_address','delivery_method']) {
            const field = content.querySelector('form').elements[name], value = values.get(name) || '';
            if (!field || field.readOnly) continue;
            if (field.tagName === 'SELECT' && ![...field.options].some(option => option.value === value)) { showError('Способ получения изменился. Проверьте новые условия.'); continue; }
            field.value = value;
        }
    };
    const applyCoupon = async (form, action) => {
        if (applyingCoupon || submitting || preparing || pendingCheckout) return;
        applyingCoupon = true; showError(''); form.setAttribute('aria-busy','true');
        let focusCoupon = false;
        const generation = prepareGeneration, data = new FormData();
        for (const name of ['_token','checkout_key','coupon']) data.set(name,form.elements[name].value);
        data.set('action',action);
        const controls = [...form.querySelectorAll('button,[name=coupon]')].map(control => [control,control.disabled]);
        controls.forEach(([control]) => control.disabled = true);
        try {
            const result = await request(form.dataset.couponAction,{method:'POST',body:data});
            if (generation !== prepareGeneration || !dialog.open || !form.isConnected) return;
            if (typeof result.html !== 'string') throw new Error('Не удалось проверить промокод.');
            const values = new FormData(form);
            content.innerHTML = result.html; restoreFields(values); delivery();
            const input = content.querySelector('[name=coupon]');
            if (input.closest('details').open) input.focus(); else content.querySelector('.quick-order-coupon summary').focus();
        } catch (failure) {
            if (generation !== prepareGeneration || !dialog.open || !form.isConnected) return;
            showError(failure.message || 'Не удалось проверить промокод.'); retry.hidden = !failure.result?.refresh;
            focusCoupon = true;
        } finally {
            if (generation === prepareGeneration) applyingCoupon = false;
            controls.forEach(([control,disabled]) => control.disabled = disabled);
            form.removeAttribute('aria-busy');
            if (focusCoupon && form.isConnected && dialog.open && generation === prepareGeneration) form.elements.coupon.focus();
        }
    };
    const prepare = async () => {
        if (!source || preparing || submitting || applyingCoupon) return;
        preparing = true; retry.hidden = true; showError('');
        const generation = ++prepareGeneration;
        const previous = content.querySelector('form'), values = previous ? new FormData(previous) : null;
        content.textContent = 'Загрузка заказа...';
        try {
            const result = await request(opener.dataset.quickUrl, {method: 'POST', body: new FormData(source)});
            if (generation !== prepareGeneration || !dialog.open) return;
            if (typeof result.html !== 'string') throw new Error('Не удалось открыть заказ.');
            // This fragment is generated by the same-origin checkout template, never visitor markup.
            content.innerHTML = result.html;
            restoreFields(values);
            if (values?.get('coupon')) {
                content.querySelector('[name=coupon]').value = values.get('coupon');
                content.querySelector('.quick-order-coupon').open = true;
                showError('Проверьте сумму и примените промокод заново.');
            }
            delivery(); content.querySelector('input:not([type=hidden])')?.focus();
        } catch (failure) {
            if (generation !== prepareGeneration || !dialog.open) return;
            content.replaceChildren(); showError(failure.message || 'Нет связи с сервером.'); retry.hidden = false;
            if (failure.result?.loginUrl) { const link = document.createElement('a'); link.href = failure.result.loginUrl; link.textContent = 'Войти в кабинет покупателя'; content.append(link); }
        } finally { if (generation === prepareGeneration) preparing = false; }
    };
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-quick-order]'); if (!button || !button.dataset.quickUrl || submitting || preparing || applyingCoupon) return;
        if (pendingCheckout) { if (!dialog.open) dialog.showModal(); showError('Предыдущий заказ ещё не подтверждён. Проверьте отправку.'); pendingCheckout.form.querySelector('[type=submit]').focus(); return; }
        const form = button.form;
        if ((form.elements.variant_id && !form.elements.variant_id.value) || Number(form.elements.quantity.value) < 1) {
            const status = form.querySelector('[data-card-purchase-status],[data-variant-error]'); if (status) { status.hidden = false; status.textContent = 'Выберите вариант и количество.'; }
            (form.querySelector('[data-card-variant-options]:not([hidden]) button,[data-variant-controls]:not([hidden]) button') || form.elements.variant_id || form.elements.quantity)?.focus(); return;
        }
        source = form; opener = button; content.replaceChildren(); dialog.showModal(); prepare();
    });
    retry.addEventListener('click', prepare);
    content.addEventListener('click', event => {
        const button = event.target.closest('[data-quick-coupon]');
        if (button) applyCoupon(button.form,button.dataset.quickCoupon);
    });
    content.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.name === 'coupon') { event.preventDefault(); applyCoupon(event.target.form,'apply'); }
    });
    content.addEventListener('change', event => { if (event.target.name === 'delivery_method') delivery(); });
    content.addEventListener('submit', async event => {
        const form = event.target.closest('[data-quick-checkout]'); if (!form) return;
        event.preventDefault(); if (submitting || applyingCoupon) return;
        if (!pendingCheckout && document.activeElement === form.elements.coupon) { applyCoupon(form,'apply'); return; }
        if (!pendingCheckout && form.elements.coupon.value.trim().toUpperCase() !== form.dataset.appliedCoupon) { showError('Примените промокод или очистите поле перед отправкой заказа.'); form.elements.coupon.focus(); return; }
        submitting = true; showError(''); const button = form.querySelector('[type=submit]');
        const attempt = pendingCheckout || {form, data:new FormData(form), controls:[...form.querySelectorAll('input,select,textarea,button')].map(control => [control,control.disabled])};
        attempt.controls.forEach(([control]) => control.disabled = true); button.disabled = true;
        try {
            const result = await request(form.action, {method:'POST',body:attempt.data});
            if (result.accepted !== true || typeof result.url !== 'string' || new URL(result.url, location.href).origin !== location.origin) throw Object.assign(new Error('Нет подтверждения заказа. Повторите отправку.'), {uncertain:true});
            pendingCheckout = null; dialog.close(); location.assign(result.url);
        } catch (failure) {
            showError(failure.message || 'Нет подтверждения заказа. Повторите отправку.'); retry.hidden = !failure.result?.refresh;
            if (failure.uncertain) { pendingCheckout = attempt; button.textContent = 'Проверить отправку'; retry.hidden = true; }
            else { pendingCheckout = null; attempt.controls.forEach(([control,disabled]) => control.disabled = disabled); button.textContent = 'Подтвердить заказ'; form.elements[failure.result?.field]?.focus(); }
        }
        finally { submitting = false; button.disabled = false; }
    });
})();
