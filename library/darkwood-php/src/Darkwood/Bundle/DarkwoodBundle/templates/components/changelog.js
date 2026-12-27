(() => {
    const log = document.querySelector('.dw-log');
    if (!log) return;
    const links = Array.from(log.querySelectorAll('.dw-log-index a'));
    const articles = Array.from(log.querySelectorAll('article[id]'));
    function activate(article) {
        if (!article) return;
        for (const link of links) {
            if (link.hash === '#' + article.id) {
                if (link.hasAttribute('aria-current')) continue;
                link.setAttribute('aria-current', 'location');
                const list = link.parentElement;
                if (link.getBoundingClientRect().top < list.getBoundingClientRect().top || link.getBoundingClientRect().bottom > list.getBoundingClientRect().bottom) {
                    list.scrollTop += link.getBoundingClientRect().top - list.getBoundingClientRect().top;
                }
            } else link.removeAttribute('aria-current');
        }
    }
    const follow = () => activate(articles.find(a => '#' + a.id === location.hash) || articles[0]);
    follow();
    window.addEventListener('hashchange', follow);
    for (const link of links) link.addEventListener('click', () => activate(document.getElementById(link.hash.slice(1))));
    let frame;
    window.addEventListener('scroll', () => {
        if (frame) return;
        frame = requestAnimationFrame(() => {
            frame = null;
            const target = articles.find(a => '#' + a.id === location.hash);
            if (target && scrollY + innerHeight >= document.documentElement.scrollHeight - 2 && target.getBoundingClientRect().top >= 0) return activate(target);
            activate(articles.filter(a => a.getBoundingClientRect().top <= 145).pop() || articles[0]);
        });
    }, {passive:true});
    for (const button of log.querySelectorAll('button[data-copy]')) {
        if (!navigator.clipboard) continue;
        button.hidden = false;
        button.addEventListener('click', async () => {
            const code = button.previousElementSibling;
            try {
                await navigator.clipboard.writeText(code.textContent);
                button.nextElementSibling.textContent = button.dataset.copy;
            } catch {
                getSelection().selectAllChildren(code);
                button.nextElementSibling.textContent = button.dataset.manual;
            }
        });
    }
})();
