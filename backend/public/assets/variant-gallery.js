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
    const optionButtons = [...document.querySelectorAll('[data-variant-option]')];
    let selectedOptions = {};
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
        selectedOptions = {};
        optionButtons.forEach(button => {
            const active = variant?.options.includes(button.dataset.variantOption) || false;
            button.setAttribute('aria-pressed', String(active));
            if (active) selectedOptions[button.dataset.variantGroup] = button.dataset.variantOption;
        });
        if (price) price.textContent = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: config.currency }).format(Number(config.price) + Number(variant?.adjustment || 0));
    };
    buttons.forEach(button => button.addEventListener('click', () => {
        if (!select) return;
        select.value = button.dataset.variantChoice; select.dispatchEvent(new Event('change', { bubbles: true }));
    }));
    select?.addEventListener('change', render);
    optionButtons.forEach(button => {
        button.disabled = !Object.values(config.variants).some(variant => variant.options.includes(button.dataset.variantOption));
        button.addEventListener('click', () => {
            const pending = { ...selectedOptions, [button.dataset.variantGroup]: button.dataset.variantOption };
            let matches = Object.entries(config.variants).filter(([, variant]) => Object.values(pending).every(value => variant.options.includes(value)));
            if (!matches.length) {
                Object.keys(pending).forEach(group => { if (group !== button.dataset.variantGroup) delete pending[group]; });
                matches = Object.entries(config.variants).filter(([, variant]) => variant.options.includes(button.dataset.variantOption));
            }
            select.value = matches.length === 1 ? matches[0][0] : '';
            select.dispatchEvent(new Event('change', { bubbles: true }));
            if (matches.length !== 1) {
                selectedOptions = pending;
                optionButtons.forEach(item => item.setAttribute('aria-pressed', String(pending[item.dataset.variantGroup] === item.dataset.variantOption)));
            }
        });
    });
    window.addEventListener('pageshow', render);
    render();
})();
