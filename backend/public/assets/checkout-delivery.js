(() => {
    const form = document.querySelector('[data-checkout-delivery]');
    if (!form) return;
    const method = form.querySelector('[name=delivery_method]');
    const address = form.querySelector('[name=delivery_address]');
    const format = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: form.dataset.currency });
    const render = () => {
        const raw = method.selectedOptions[0].dataset.priceMinor;
        const price = raw === '' ? null : Number(raw);
        document.querySelector('[data-delivery-price]').textContent = price === null ? 'По согласованию' : (price === 0 ? 'Бесплатно' : format.format(price / 100));
        document.querySelector('[data-checkout-total-label]').textContent = price === null ? 'Товары без доставки' : 'Итого';
        document.querySelector('[data-checkout-total]').textContent = format.format((Number(form.dataset.itemsTotal) + (price ?? 0)) / 100);
        form.querySelectorAll('[data-delivery-details]').forEach(node => { node.hidden = node.dataset.deliveryDetails !== method.value; });
        address.required = method.value === 'courier';
        const fixedAddress = method.value === 'pickup' || method.value.startsWith('apiship:');
        address.disabled = fixedAddress;
        address.hidden = fixedAddress;
        form.querySelector('label[for=delivery-address]').hidden = fixedAddress;
    };
    method.addEventListener('change', render);
    render();
    const shipping = document.querySelector('.cart-shipping-form');
    if (shipping) {
        const target = shipping.querySelector('[name=target]');
        const door = shipping.querySelector('[data-shipping-door]');
        const point = shipping.querySelector('[data-shipping-point]');
        const renderTarget = () => {
            const isPoint = target.value === 'point';
            door.hidden = isPoint;
            door.querySelector('textarea').disabled = isPoint;
            point.hidden = !isPoint;
            point.disabled = !isPoint;
        };
        target.addEventListener('change', renderTarget);
        renderTarget();
    }
})();
