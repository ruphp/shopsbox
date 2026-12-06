(() => {
    'use strict';

    const name = document.getElementById('product-name');
    const link = document.getElementById('product-slug');
    if (!name || !link || link.dataset.productSlugAuto !== 'true') return;

    const letters = {
        '\u0430': 'a', '\u0431': 'b', '\u0432': 'v', '\u0433': 'g', '\u0434': 'd',
        '\u0435': 'e', '\u0451': 'yo', '\u0436': 'zh', '\u0437': 'z', '\u0438': 'i',
        '\u0439': 'y', '\u043a': 'k', '\u043b': 'l', '\u043c': 'm', '\u043d': 'n',
        '\u043e': 'o', '\u043f': 'p', '\u0440': 'r', '\u0441': 's', '\u0442': 't',
        '\u0443': 'u', '\u0444': 'f', '\u0445': 'kh', '\u0446': 'ts', '\u0447': 'ch',
        '\u0448': 'sh', '\u0449': 'shch', '\u044a': '', '\u044b': 'y', '\u044c': '',
        '\u044d': 'e', '\u044e': 'yu', '\u044f': 'ya'
    };
    let automatic = link.value.trim() === '';
    const update = () => {
        if (!automatic) return;
        link.value = Array.from(name.value.toLowerCase(), character => letters[character] ?? character)
            .join('').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
            .slice(0, link.maxLength).replace(/-+$/g, '');
    };
    name.addEventListener('input', event => { if (!event.isComposing) update(); });
    name.addEventListener('compositionend', update);
    link.addEventListener('input', () => { automatic = false; });
    update();
})();
