const assert = require('node:assert/strict');
const { once } = require('node:events');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const { serveExport } = require('./serve-export');

test('exports serve local assets and ignore links and malformed paths', async t => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'puzzle-export-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  fs.writeFileSync(path.join(dir, 'index.html'), 'ready');
  fs.mkdirSync(path.join(dir, 'assets'));
  fs.writeFileSync(path.join(dir, 'assets', 'sample file.js'), 'ok');
  fs.symlinkSync('index.html', path.join(dir, 'alias.html'));

  const server = serveExport(dir);
  t.after(() => server.close());
  await once(server, 'listening');
  const base = 'http://127.0.0.1:' + server.address().port;
  assert.equal(await (await fetch(base + '/?lang=fr')).text(), 'ready');
  const asset = await fetch(base + '/assets/sample%20file.js');
  assert.equal(asset.headers.get('content-type'), 'application/javascript');
  assert.equal(await asset.text(), 'ok');
  for (const name of ['alias.html', 'missing', 'assets/', '..%2Findex.html']) {
    assert.equal((await fetch(base + '/' + name)).status, 404);
  }
  assert.equal((await fetch(base + '/%')).status, 400);
});
