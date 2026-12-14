const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const { pipeline } = require('node:stream');

const types = {
  '.html': 'text/html', '.js': 'application/javascript', '.wasm': 'application/wasm',
  '.png': 'image/png', '.jpg': 'image/jpeg', '.pck': 'application/octet-stream',
};

// Serve only files discovered in the local export. Never build paths from requests.
function serveExport(dir) {
  const files = new Map();
  function index(folder, prefix) {
    for (const entry of fs.readdirSync(folder, { withFileTypes: true })) {
      const file = path.join(folder, entry.name);
      const key = prefix + entry.name;
      if (entry.isDirectory()) index(file, key + '/');
      if (entry.isFile()) files.set(key, file);
    }
  }
  index(dir, '/');

  return http.createServer((req, res) => {
    let key;
    try {
      key = decodeURIComponent(req.url.split('?')[0]);
    } catch {
      res.writeHead(400);
      return res.end();
    }
    const file = files.get(key === '/' ? '/index.html' : key);
    if (!file) {
      res.writeHead(404);
      return res.end();
    }
    res.setHeader('Content-Type', types[path.extname(file)] || 'application/octet-stream');
    pipeline(fs.createReadStream(file), res, () => {});
  }).listen(0, '127.0.0.1');
}

module.exports = { serveExport };
