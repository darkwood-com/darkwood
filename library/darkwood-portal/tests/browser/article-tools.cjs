const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const root = path.resolve(__dirname, '../..');
const twig = fs.readFileSync(path.join(root, 'templates/blog/pages/article.html.twig'), 'utf8');
const nav = twig.match(/<nav class="article-tools"[\s\S]*?<\/nav>/)[0].replace(/{{[^}]*}}/g, 'Text');
(async () => {
    const browser = await chromium.launch({executablePath: process.env.ADMIN_BROWSER_PATH});
    try {
        for (const width of [320, 1280]) {
            const page = await browser.newPage({viewport: {width, height: 720}});
            await page.setContent(nav + '<div id="article-text"><h2>First</h2><p style="height:950px">Body</p><h3>Last</h3><div style="height:900px"></div></div><footer>Unrelated</footer>');
            await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {value: {writeText: text => window.copied = text}}));
            await page.addStyleTag({path: path.join(root, 'public/blog/article-tools.css')});
            await page.addScriptTag({path: path.join(root, 'public/blog/article-tools.js')});
            assert.equal(await page.locator('option').count(), 3);
            await page.selectOption('select', '1');
            await page.waitForFunction(() => window.scrollY > 500, null, {timeout: 2000});
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth && document.querySelector('nav').getBoundingClientRect().top < 100));
            await page.click('button');
            assert.equal(await page.evaluate(() => window.copied.replace(/\s+/g,' ')), 'First Body Last');
            await page.evaluate(() => scrollTo(0,0));
            await page.waitForFunction(() => document.querySelector('select').selectedIndex === 1, null, {timeout: 2000});
            await page.close();
            console.log('OK',width);
        }
    } finally { await browser.close(); }
})();
