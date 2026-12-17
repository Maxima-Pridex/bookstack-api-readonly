const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../assets/badges.js'), 'utf8');
function row(href) {
    const result = {badges: []};
    const link = {href, after: badge => result.badges.push(badge)};
    result.querySelector = query => query === 'a[href]' ? link : result.badges[0];
    return result;
}
const rows = [row('https://example.test/api-tokens/1/1/?context=settings'), row('https://example.test/api-tokens/1/2/?context=settings')];
const document = {baseURI: 'https://example.test/', getElementById: () => ({querySelectorAll: () => rows}), createElement: () => ({dataset: {}})};
const links = [rows[0].querySelector('a[href]').href];
const run = () => vm.runInNewContext(`(() => {${source}})()`, {document, URL, links, label: 'Только чтение'});
run();
assert.equal(rows[0].badges.length, 1);
assert.equal(rows[0].badges[0].textContent, ' · Только чтение');
assert.equal(rows[1].badges.length, 0);
run();
assert.equal(rows[0].badges.length, 1);
console.log('OK: 4 badge checks');
