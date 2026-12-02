const search = document.getElementById('search');
const buttons = document.querySelectorAll('[data-filter]');
const rows = document.querySelectorAll('tbody tr');
let status = '';

function filter() {
    const query = search.value.trim().toLowerCase();

    rows.forEach((row) => {
        const matchesStatus = !status || row.dataset.status === status;
        const matchesQuery = !query || row.dataset.search.includes(query);
        row.hidden = !(matchesStatus && matchesQuery);
    });
}

buttons.forEach((button) => {
    button.addEventListener('click', () => {
        status = button.dataset.filter;
        buttons.forEach((other) => other.classList.toggle('active', other === button));
        filter();
    });
});

search.addEventListener('input', filter);
