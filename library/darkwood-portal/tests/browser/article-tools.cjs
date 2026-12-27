const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const root = path.resolve(__dirname, '../..');
const twig = fs.readFileSync(path.join(root, 'templates/blog/pages/article.html.twig'), 'utf8');
const url = 'https://blog.darkwood.com/fr/article/exemple';
const nav = twig.match(/<nav class="article-tools"[\s\S]*?<\/nav>/)[0]
    .replace('{{ canonicalUrl }}', url)
    .replace(/{{[^}]*}}/g, 'Text');
(async () => {
    const browser = await chromium.launch({executablePath: process.env.ADMIN_BROWSER_PATH});
    try {
        for (const width of [320, 390, 768, 1024, 1280]) {
            const page = await browser.newPage({viewport: {width, height: 720}});
            page.setDefaultTimeout(2500);
            await page.setContent('<div class="dw-navbar" style="height:94px"></div>' + nav +
                '<div id="article-text"><h2 id="first">First</h2><p style="height:950px">Body</p>' +
                '<div class="dw-embed"><h2>Embed</h2></div><h3>Last</h3><div style="height:900px"></div></div><footer>Unrelated</footer>');
            await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {value: {writeText: text => window.copied = text}}));
            await page.addStyleTag({path: path.join(root, '../darkwood-php/src/Darkwood/Bundle/DarkwoodBundle/assets/styles/tokens.css')});
            await page.addStyleTag({path: path.join(root, 'assets/styles/portal-palettes.css')});
            await page.addStyleTag({path: path.join(root, 'public/blog/article-tools.css')});
            await page.evaluate(() => {
                document.body.className = 'layout';
                document.body.style.setProperty('--theme-nav-link-active-color', '#0a58ca');
            });
            await page.addScriptTag({path: path.join(root, 'public/blog/article-tools.js')});
            const links = page.locator('.reading-toc a');
            assert.equal(await links.count(), 2);
            assert.equal(await links.first().getAttribute('href'), '#first');
            const waitForProgress = (min, max) => page.waitForFunction(([min, max]) => {
                const value = parseFloat(document.querySelector('nav').style.getPropertyValue('--progress'));
                return value >= min && value <= max;
            }, [min, max]);
            await waitForProgress(0, 0);
            assert.equal(await page.locator('nav').evaluate(nav => getComputedStyle(nav).boxShadow), 'none');
            await page.evaluate(() => window.scrollTo(0, 500));
            await waitForProgress(20, 45);
            const colors = new Set();
            for (const palette of ['original', 'light', 'dark', 'sepia']) {
                const gradient = await page.locator('nav').evaluate((nav, palette) => {
                    document.documentElement.dataset.portalPalette = palette;
                    document.documentElement.dataset.theme = palette;
                    return getComputedStyle(nav, '::after').backgroundImage;
                }, palette);
                assert.match(gradient, /^linear-gradient/);
                colors.add(gradient.match(/rgb\([^)]+\)/)[0]);
            }
            assert.equal(colors.size, 4);
            await page.click('.reading-toc summary');
            await page.waitForFunction(() => {
                const percent = parseFloat(document.querySelector('.reading-toc li').style.getPropertyValue('--read'));
                return percent > 20 && percent < 80;
            });
            assert.equal(await links.first().getAttribute('aria-current'), 'location');
            await page.addStyleTag({content: 'html { scroll-padding-top: 85px; }'});
            await links.last().evaluate(a => {
                a.click();
                if (a.getAttribute('aria-current') !== 'location' || document.querySelector('.toc-current').textContent !== 'Last') {
                    throw new Error('The active title must change synchronously');
                }
            });
            await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
            await page.waitForFunction(() => document.querySelector('.toc-current').textContent === 'Last');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth &&
                document.querySelector('nav').getBoundingClientRect().top === 104 &&
                document.querySelector('h3').getBoundingClientRect().top > document.querySelector('nav').getBoundingClientRect().bottom));
            await page.click('.copy-article');
            assert.equal(await page.evaluate(() => window.copied.replace(/\s+/g,' ')), 'First Body Embed Last');
            await page.click('.reading-toc summary');
            await page.click('.reading-share summary');
            await page.waitForFunction(() => !document.querySelector('.reading-toc').open);
            await page.click('.copy-link');
            assert.equal(await page.evaluate(() => window.copied), url);
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('details[open]').count(), 0);
            await page.evaluate(() => scrollTo(0, document.body.scrollHeight));
            await waitForProgress(100, 100);
            await page.evaluate(() => scrollTo(0,0));
            await waitForProgress(0, 0);
            await page.waitForFunction(() => !document.querySelector('li:last-child.read'));
            await page.close();
            console.log('OK',width);
        }
    } finally { await browser.close(); }
})();
