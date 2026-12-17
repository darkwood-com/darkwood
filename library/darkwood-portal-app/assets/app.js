const sync = document.getElementById('sync');
if (sync.hasAttribute('data-auto')) {
    setTimeout(() => sync.requestSubmit(sync.querySelector('button')), 180);
}
sync.addEventListener('submit', event => {
    if (sync.getAttribute('aria-busy') === 'true') {
        event.preventDefault();
        return;
    }
    sync.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () => sync.removeAttribute('aria-busy'));
