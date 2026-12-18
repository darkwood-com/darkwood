import { readFileSync } from 'node:fs';
import { strict as assert } from 'node:assert';

const root = new URL('../public/', import.meta.url);
const { entrypoints } = JSON.parse(readFileSync(new URL('build/app/shop/entrypoints.json', root)));
const scripts = entrypoints['app-shop-entry'].js;
assert.ok(scripts.length, 'Missing shop JavaScript');
for (const script of scripts) {
    const source = readFileSync(new URL(script.slice(1), root), 'utf8');
    assert.ok(!/\bjsxDEV\b/.test(source), `Development JSX in production asset ${script}`);
}
