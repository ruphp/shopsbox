const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(path.resolve(__dirname, '../../public/assets/product-form.js'), 'utf8');
function form({name = '', link = '', auto = 'true'} = {}) {
    const field = value => ({value, handlers: {}, addEventListener(event, callback) {this.handlers[event] = callback;}});
    const title = field(name), slug = {...field(link), maxLength: 140, dataset: {productSlugAuto: auto}};
    vm.runInNewContext(script, {document: {getElementById: id => id === 'product-name' ? title : slug, querySelector: () => null, querySelectorAll: () => []}});
    return {title, slug, rename(value) {title.value = value; title.handlers.input?.({});}, edit(value) {slug.value = value; slug.handlers.input?.({});}};
}
const generated = form();
generated.rename('Ёлка & Чай №1');
assert.equal(generated.slug.value, 'yolka-chay-1');
generated.rename('Crème brûlée');
assert.equal(generated.slug.value, 'creme-brulee');
generated.rename('Щука, йогурт и яблоко');
assert.equal(generated.slug.value, 'shchuka-yogurt-i-yabloko');
generated.rename('щ'.repeat(100));
assert.equal(generated.slug.value.length, 140);
assert.match(generated.slug.value, /^[a-z0-9]+(?:-[a-z0-9]+)*$/);
generated.rename('---');
assert.equal(generated.slug.value, '');
generated.edit('moy-tovar');
generated.rename('Новое название');
assert.equal(generated.slug.value, 'moy-tovar');
const restored = form({name: 'Товар', link: 'saved-link'});
restored.rename('Другой товар');
assert.equal(restored.slug.value, 'saved-link');
const existing = form({name: 'Товар', link: 'existing-link', auto: 'false'});
existing.rename('Переименованный товар');
assert.equal(existing.slug.value, 'existing-link');
console.log('PASS product link transliteration, accents, punctuation, max length, manual, restored and existing values');
(async () => {
    const article = {value: '', dataset: {articleAuto: 'true'}, handlers: {}, addEventListener(type, callback) {this.handlers[type] = callback;}, dispatchEvent(event) {this.handlers[event.type]?.(event);}, focus() {}, select() {}, closest() {return {append() {}};}};
    const saved = {...article, value: 'SAVED-ARTICLE', dataset: {}, handlers: {}};
    const button = {dataset: {articleGenerate: 'article', readyTitle: 'Generate', busyTitle: 'Clear first'}, handlers: {}, addEventListener(type, callback) {this.handlers[type] = callback;}, setAttribute() {}};
    const savedButton = {...button, dataset: {...button.dataset, articleGenerate: 'saved'}, handlers: {}};
    let counter = 100000, release;
    const root = {dataset: {articleEndpoint: '/owner/products/article', articleToken: 'test-csrf', articleError: 'Try again'}};
    vm.runInNewContext(script, {
        document: {getElementById: id => ({article, saved}[id] || null), querySelector: selector => selector === '[data-product-articles]' ? root : null, querySelectorAll: selector => selector === '[data-article-generate]' ? [button, savedButton] : selector === '[data-variant-price-form]' ? [] : [article, saved], createElement: () => ({setAttribute() {}})},
        location: {href: 'https://shopsbox.test/owner/products/new', origin: 'https://shopsbox.test'}, URL, URLSearchParams, AbortController,
        fetch: async (url, options) => {
            assert.equal(options.method, 'POST');assert.equal(options.body.get('_token'), 'test-csrf');
            if (release === 'delay') await new Promise(resolve => {release = resolve;});
            return {ok: true, json: async () => ({article: String(++counter)})};
        }, Event: class {constructor(type) {this.type = type;}}
    });
    await new Promise(setImmediate);
    assert.equal(article.value, '100001');
    await button.handlers.click();
    assert.equal(article.value, '100002');
    assert.equal(saved.value, 'SAVED-ARTICLE');assert.equal(savedButton.disabled, true);
    article.value = 'TEA-250'; article.handlers.input();
    assert.equal(button.disabled, true);await button.handlers.click();assert.equal(article.value, 'TEA-250');
    article.value = ''; article.handlers.input();release = 'delay';
    const pending = button.handlers.click();
    article.value = 'MANUAL-DURING-REQUEST';article.handlers.input();release();await pending;
    assert.equal(article.value, 'MANUAL-DURING-REQUEST', 'Late response must never overwrite user input');
    console.log('PASS numeric allocation request, CSRF, regeneration, manual/saved protection and late-response race');
})().catch(error => {console.error(error);process.exitCode=1;});
