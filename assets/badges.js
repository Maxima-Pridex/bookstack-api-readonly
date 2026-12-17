const list = document.getElementById('api_tokens');
if (!list) return;
const paths = new Set(links.map(link => new URL(link, document.baseURI).href));
for (const row of list.querySelectorAll('.item-list-row')) {
    const link = row.querySelector('a[href]');
    if (!link || !paths.has(link.href) || row.querySelector('[data-api-readonly]')) continue;
    const badge = document.createElement('span');
    badge.dataset.apiReadonly = '1';
    badge.className = 'text-pos small';
    badge.textContent = ' · ' + label;
    link.after(badge);
}
