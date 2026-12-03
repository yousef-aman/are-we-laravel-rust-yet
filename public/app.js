const search = document.getElementById('search');
const rows = document.querySelectorAll('tr[data-search]');
const filters = document.querySelectorAll('[data-filter]');
const switches = document.querySelectorAll('[data-switch]');
const titles = { rust: 'Are we Laravel Rust yet?', go: 'Are we Laravel Go yet?' };
let language = 'rust';
let status = '';

function filter() {
    const query = search.value.trim().toLowerCase();

    rows.forEach((row) => {
        const matchesStatus = !status || row.dataset[language] === status;
        const matchesQuery = !query || row.dataset.search.includes(query);
        row.hidden = !(matchesStatus && matchesQuery);
    });
}

function pick(next) {
    status = next;
    filters.forEach((button) => button.classList.toggle('active', button.dataset.filter === status));
    filter();
}

function show(next) {
    language = next === 'go' ? 'go' : 'rust';
    switches.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.switch === language)));
    document.documentElement.dataset.language = language;
    document.title = titles[language];
    pick('');
}

filters.forEach((button) => button.addEventListener('click', () => pick(button.dataset.filter)));

switches.forEach((button) => {
    button.addEventListener('click', () => {
        const hash = button.dataset.switch === 'rust' ? '' : '#' + button.dataset.switch;
        history.replaceState(null, '', location.pathname + location.search + hash);
        show(button.dataset.switch);
    });
});

window.addEventListener('hashchange', () => show(location.hash.slice(1)));
search.addEventListener('input', filter);
show(location.hash.slice(1));

const badgePackage = document.getElementById('badge-package');
const badgeCode = document.getElementById('badge-code');
const badgePreview = document.getElementById('badge-preview');

function badge() {
    const site = 'https://yousef-aman.github.io/are-we-laravel-rust-yet/';
    const url = site + 'badges/' + badgePackage.value + '.svg';
    badgeCode.textContent = '[![Laravel Rust and Go](' + url + ')](' + site + ')';
    badgePreview.src = 'badges/' + badgePackage.value + '.svg';
    badgePreview.alt = 'Badge for ' + badgePackage.value;
    badgePreview.hidden = false;
}

if (badgePackage && badgePackage.value) {
    badgePackage.addEventListener('change', badge);
    badge();
}

const composer = document.getElementById('composer');
const checkResult = document.getElementById('check-result');
const statusMap = JSON.parse(document.getElementById('status-map').textContent);
const statusLabels = { ported: 'Ported', community: 'Community', 'built-in': 'Built in', announced: 'Announced', alternative: 'Alternative', 'not-yet': 'Not yet' };
const coveredStatuses = ['ported', 'community', 'built-in'];
const languageNames = ['Rust', 'Go'];

function add(parent, tag, text, className) {
    const el = document.createElement(tag);
    if (text) el.textContent = text;
    if (className) el.className = className;
    parent.appendChild(el);
    return el;
}

function checkApp() {
    checkResult.replaceChildren();
    checkResult.hidden = false;

    let json;
    try {
        json = JSON.parse(composer.value);
    } catch {
        add(checkResult, 'p', "That isn't valid JSON. Paste the whole composer.json file, without comments.");
        return;
    }

    const names = Object.keys((json && json.require) || {}).map((name) => name.toLowerCase());
    const tracked = names.filter((name) => Object.hasOwn(statusMap, name));

    if (!names.length) {
        add(checkResult, 'p', 'No "require" section found.');
        return;
    }

    if (!tracked.length) {
        add(checkResult, 'p', 'None of your ' + names.length + ' packages are in our list yet. It covers the most used Laravel packages and skips PHP-only tools.');
        return;
    }

    const summary = add(checkResult, 'div', '', 'check-summary');
    languageNames.forEach((label, i) => {
        const ready = tracked.filter((name) => coveredStatuses.includes(statusMap[name][i])).length;
        const card = add(summary, 'div', '', 'check-card');
        add(card, 'span', Math.round(ready / tracked.length * 100) + '%', 'percent');
        add(card, 'p', 'ready for Laravel ' + label + ' (' + ready + ' of ' + tracked.length + ' packages)');
    });

    const missing = tracked.filter((name) => statusMap[name].some((status) => !coveredStatuses.includes(status)));
    if (missing.length) {
        add(checkResult, 'h3', 'Still missing somewhere');
        const list = add(checkResult, 'ul', '', 'recent');
        missing.forEach((name) => {
            const item = add(list, 'li');
            add(item, 'strong', name);
            languageNames.forEach((label, i) => {
                add(item, 'span', ' ' + label + ': ');
                add(item, 'span', statusLabels[statusMap[name][i]], 'status-inline ' + statusMap[name][i]);
            });
        });
    }

    const skipped = names.length - tracked.length;
    if (skipped) {
        add(checkResult, 'p', skipped + ' other requirements (php, extensions, the framework, PHP-only tools or less used packages) were skipped.', 'note');
    }
}

document.getElementById('check-app').addEventListener('click', checkApp);
