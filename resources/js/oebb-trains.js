const refreshToggle = document.querySelector('[data-oebb-refresh]');

if (refreshToggle) {
    refreshToggle.checked = sessionStorage.getItem('oebb-auto-refresh') === 'true';
    refreshToggle.addEventListener('change', () => {
        sessionStorage.setItem('oebb-auto-refresh', String(refreshToggle.checked));
    });

    setInterval(() => {
        const editing = document.activeElement?.matches('input:not([type="checkbox"]), textarea, select');

        if (refreshToggle.checked && !document.hidden && !editing) {
            window.location.reload();
        }
    }, 60_000);
}
