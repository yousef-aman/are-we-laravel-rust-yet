const search = document.getElementById('search');
const rows = document.querySelectorAll('tbody tr');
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
    language = next in titles ? next : 'rust';
    document.querySelectorAll('[data-lang]').forEach((el) => { el.hidden = el.dataset.lang !== language; });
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
