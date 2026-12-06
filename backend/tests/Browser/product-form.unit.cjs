const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(path.resolve(__dirname, '../../public/assets/product-form.js'), 'utf8');
function form({name = '', link = '', auto = 'true'} = {}) {
    const field = value => ({value, handlers: {}, addEventListener(event, callback) {this.handlers[event] = callback;}});
    const title = field(name), slug = {...field(link), maxLength: 140, dataset: {productSlugAuto: auto}};
    vm.runInNewContext(script, {document: {getElementById: id => id === 'product-name' ? title : slug, querySelectorAll: () => []}});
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
const article = {value: '', dataset: {articleAuto: 'true'}, handlers: {}, addEventListener(type, callback) {this.handlers[type] = callback;}, dispatchEvent(event) {this.handlers[event.type]?.(event);}, focus() {}, select() {}};
const saved = {...article, value: 'SAVED-ARTICLE', dataset: {}, handlers: {}};
const button = {dataset: {articleGenerate: 'article', readyTitle: 'Generate', busyTitle: 'Clear first'}, handlers: {}, addEventListener(type, callback) {this.handlers[type] = callback;}};
const savedButton = {...button, dataset: {...button.dataset, articleGenerate: 'saved'}, handlers: {}};
let counter = 0;
vm.runInNewContext(script, {
    document: {getElementById: id => ({article, saved}[id] || null), querySelectorAll: selector => selector === '[data-article-generate]' ? [button, savedButton] : [article, saved]},
    crypto: {getRandomValues(bytes) {bytes.fill(++counter); return bytes;}},
    Event: class {constructor(type) {this.type = type;}}
});
assert.match(article.value, /^ART-[A-F0-9]{16}$/);
const initialArticle = article.value;
button.handlers.click();
assert.notEqual(article.value, initialArticle);
assert.equal(saved.value, 'SAVED-ARTICLE');
assert.equal(savedButton.disabled, true);
article.value = 'MY-ARTICLE'; article.handlers.input();
assert.equal(button.disabled, true);
button.handlers.click();
assert.equal(article.value, 'MY-ARTICLE');
article.value = ''; article.handlers.input(); button.handlers.click();
assert.match(article.value, /^ART-[A-F0-9]{16}$/);
console.log('PASS article automatic generation, explicit regeneration and manual/saved protection');
