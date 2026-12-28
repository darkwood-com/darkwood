(() => {
    const log = document.querySelector('.dw-log');
    if (!log) return;
    const links = Array.from(log.querySelectorAll('.dw-log-index a'));
    const articles = Array.from(log.querySelectorAll('article[id]'));
    let current;
    function activate(article) {
        if (!article || current === article) return;
        current?.removeAttribute('data-current');
        current = article;
        current.setAttribute('data-current', '');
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
    let frame, positions = [];
    function update() {
        frame = null;
        if (!positions.length) positions = articles.map(a => a.getBoundingClientRect().top + scrollY);
        const bottom = scrollY + innerHeight >= document.documentElement.scrollHeight - 2;
        const target = location.hash && document.getElementById(location.hash.slice(1));
        if (bottom && target && articles.includes(target) && target.getBoundingClientRect().top >= 0) return activate(target);
        const index = positions.findLastIndex(top => top <= scrollY + 145);
        activate(articles[bottom && scrollY > 0 ? articles.length - 1 : Math.max(0, index)]);
    }
    function schedule() {
        if (!frame) frame = requestAnimationFrame(update);
    }
    function invalidate() {
        positions = [];
        schedule();
    }
    if (window.ResizeObserver) {
        const observer = new ResizeObserver(invalidate);
        [document.body, log, ...articles].forEach(element => observer.observe(element));
    }
    window.addEventListener('resize', invalidate);
    window.addEventListener('scroll', schedule, {passive:true});
    window.addEventListener('pageshow', invalidate);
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
