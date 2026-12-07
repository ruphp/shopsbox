(() => {
    const gallery = document.querySelector('[data-product-gallery]');
    const configElement = gallery?.querySelector('[data-gallery-config]');
    if (!configElement) return;
    const config = JSON.parse(configElement.textContent);
    const select = document.querySelector('select[name=variant_id]');
    const main = gallery.querySelector('[data-gallery-main]');
    const thumbnails = gallery.querySelector('.product-gallery-thumbnails');
    const zoom = gallery.querySelector('[data-gallery-zoom]');
    const lightboxImage = gallery.querySelector('[data-lightbox-image]');
    const buttons = [...document.querySelectorAll('[data-variant-choice]')];
    const price = document.querySelector('[data-variant-price]');
    const picker = select?.closest('[data-variant-picker]');
    const controls = picker?.querySelector('[data-variant-controls]');
    const summary = picker?.querySelector('[data-variant-summary]');
    const error = picker?.querySelector('[data-variant-error]');
    const money = value => new Intl.NumberFormat('ru-RU', {style: 'currency', currency: config.currency}).format(value);
    const variantPrice = variant => Math.max(0, Number(variant ? variant.price : config.price));
    const prices = Object.values(config.variants).map(variantPrice);
    const showImage = (url, button) => {
        if (url) main.src = url; else main.removeAttribute('src');
        main.hidden = !url;
        gallery.querySelector('[data-gallery-placeholder]').hidden = !!url;
        gallery.querySelector('[data-gallery-expand]').hidden = !url;
        zoom.hidden = !url;
        gallery.classList.remove('is-zooming');
        if (url) { zoom.style.backgroundImage = `url(${JSON.stringify(main.src)})`; lightboxImage.src = main.src; }
        else lightboxImage.removeAttribute('src');
        lightboxImage.alt = main.alt;
        thumbnails.querySelectorAll('button').forEach(item => {
            const active = item === button; item.classList.toggle('is-active', active); item.setAttribute('aria-pressed', String(active));
        });
    };
    const render = () => {
        const variant = config.variants[select?.value] || null;
        let images = config.images;
        if (variant?.images.length && variant.mode !== 'shared') images = variant.mode === 'replace' ? variant.images : [...config.images, ...variant.images];
        images = [...new Set(images)];
        main.alt = config.name + (variant ? ' - ' + variant.name : '');
        thumbnails.replaceChildren();
        images.forEach((url, index) => {
            const button = document.createElement('button'); button.type = 'button'; button.className = 'product-gallery-thumbnail'; button.dataset.galleryImage = url;
            button.setAttribute('aria-label', 'Показать фотографию ' + (index + 1));
            const img = document.createElement('img'); img.src = url; img.alt = ''; button.append(img);
            button.addEventListener('click', () => showImage(url, button)); thumbnails.append(button);
        });
        thumbnails.hidden = images.length < 2;
        showImage(images[0], thumbnails.firstElementChild);
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.variantChoice === select?.value)));
        if (summary) {
            summary.hidden = !variant || picker.dataset.pickerMode === 'cards';
            summary.textContent = variant ? [variant.name, variant.sku ? 'Артикул: ' + variant.sku : ''].filter(Boolean).join(' · ') : '';
        }
        if (error && variant) error.hidden = true;
        if (price) price.textContent = config.unavailable ? 'Нет доступных вариантов' : variant ? money(variantPrice(variant)) : prices.length ? (Math.min(...prices) !== Math.max(...prices) ? 'от ' : '') + money(Math.min(...prices)) : money(variantPrice(null));
    };
    buttons.forEach(button => button.addEventListener('click', () => {
        if (!select) return;
        select.value = button.dataset.variantChoice; select.dispatchEvent(new Event('change', { bubbles: true }));
    }));
    select?.addEventListener('change', render);
    if (controls && select) {
        controls.hidden = false;
        picker.querySelector('[data-variant-native]').hidden = true;
        select.required = false;
        select.form?.addEventListener('submit', event => {
            if (config.variants[select.value]) return;
            event.preventDefault();
            if (error) error.hidden = false;
            buttons[0]?.focus();
        });
    }
    window.addEventListener('pageshow', render);
    render();
})();
