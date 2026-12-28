(() => {
    const get = id => document.getElementById(id);
    const input = get('quantity');
    input.disabled = false;
    input.oninput = () => {
        input.nextElementSibling.value = input.value && input.validity.valid ? input.valueAsNumber * 2 : '–';
    };
    const pool = get('jobs');
    const choices = get('capacity').querySelectorAll('button');
    const [next, reset] = get('advance').querySelectorAll('button');
    let limit, remaining;
    function draw() {
        let free = limit - remaining.filter(n => n > 0).length;
        pool.replaceChildren();
        const counts = {waiting:0, active:0, done:0};
        remaining.forEach((time, i) => {
            if (time === null && free > 0) {
                remaining[i] = time = 3 - i % 3;
                free--;
            }
            const cell = document.createElement('span');
            cell.className = time === null ? 'waiting' : time ? 'active' : 'done';
            counts[cell.className]++;
            cell.textContent = (time === 0 ? '✓' : '') + (i + 1);
            pool.append(cell);
        });
        for (const [state, count] of Object.entries(counts)) get('num-' + state).textContent = count;
        next.disabled = counts.done === remaining.length;
    }
    function start(size) {
        limit = size;
        for (const b of choices) b.setAttribute('aria-pressed', Number(b.dataset.size) === limit);
        remaining = Array(12).fill(null);
        draw();
    }
    choices.forEach(b => b.onclick = () => start(Number(b.dataset.size)));
    next.onclick = () => {
        remaining = remaining.map(n => n ? n - 1 : n);
        draw();
    };
    reset.onclick = () => start(limit);
    start(2);
    get('capacity').hidden = get('advance').hidden = false;
    const run = get('seven-run');
    run.hidden = false;
    run.onclick = () => {
        run.nextElementSibling.firstElementChild.hidden = false;
        run.disabled = true;
    };
    const links = {
        fr:'fr/article/et-si-les-langages-de-programmation-n-etaient-plus-concus-pour-nous',
        de:'de/article/was-wenn-programmiersprachen-nicht-mehr-fur-uns-entwickelt-werden',
    };
    window.addEventListener('load', () => {
        const path = links[document.documentElement.lang];
        if (path) get('blood-story').href = 'https://blog.darkwood.com/' + path;
    });
})();
