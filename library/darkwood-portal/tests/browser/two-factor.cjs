const assert = require('node:assert/strict');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const { chromium, webkit } = require('playwright');

const template = fs.readFileSync(path.resolve(__dirname, '../../templates/common/pages/two_factor_form.html.twig'), 'utf8');
const fixture = template.match(/<form id="two-factor-verification"[\s\S]*?<\/script>/)[0]
    .replace(/action="[^"]+"/, 'action="/2fa_check"')
    .replace('{{ authCodeParameterName }}', '_auth_code')
    .replace('{{ csrfParameterName }}', '_csrf_token')
    .replace('{{ csrf_token(csrfTokenId) }}', 'test-csrf')
    .replace(/{%.*?%}|{{.*?}}/g, '');

(async () => {
    const engine = process.env.BROWSER === 'webkit' ? webkit : chromium;
    const browser = await engine.launch({ executablePath: process.env.BROWSER_PATH });
    const posts = [];
    const server = http.createServer((request, response) => {
        if (request.method === 'POST' && request.url === '/2fa_check') {
            let body = '';
            request.on('data', chunk => body += chunk);
            request.on('end', () => {
                posts.push(body);
                setTimeout(() => response.writeHead(302, { Location: '/authorize' }).end(), 1100);
            });
            return;
        }
        response.writeHead(200, { 'Content-Type': 'text/html' }).end(fixture);
    });
    try {
        await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
        const base = 'http://127.0.0.1:' + server.address().port;
        const page = await browser.newPage();
        await page.goto(base + '/2fa');
        const verify = page.getByText('Verify', { exact: true });
        await page.fill('#otp', '123');
        await verify.click();
        assert.equal(await verify.isEnabled(), true);
        await page.fill('#otp', '012345');
        await page.evaluate(() => {
            setTimeout(() => {
                const form = document.querySelector('form');
                const button = document.querySelector('button');
                sessionStorage.setItem('locked', String(button.disabled));
                form.requestSubmit();
            }, 650);
        });
        await page.press('#otp', 'Enter');
        await page.waitForURL(base + '/authorize');
        assert.equal(await page.evaluate(() => sessionStorage.getItem('locked')), 'true');
        assert.deepEqual(posts, ['_auth_code=012345&_csrf_token=test-csrf']);
        console.log('OK: one POST and redirect preserved');
    } finally {
        server.close();
        await browser.close();
    }
})();
