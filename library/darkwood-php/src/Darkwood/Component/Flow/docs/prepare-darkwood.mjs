import { copyFile, cp, mkdir } from 'node:fs/promises';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = fileURLToPath(new URL('.', import.meta.url));
const bundle = process.env.DARKWOOD_BUNDLE_DIR ?? resolve(here, '../../../Bundle/DarkwoodBundle');
const site = resolve(here, 'src');

await mkdir(resolve(site, 'data'), { recursive: true });
await copyFile(resolve(bundle, 'data/identity.json'), resolve(site, 'data/darkwood_identity.json'));
for (const directory of ['fonts', 'images', 'js', 'styles']) {
    await cp(resolve(bundle, 'assets', directory), resolve(site, 'static/darkwood', directory), { recursive: true });
}

const skill = 'skills/flow/SKILL.md';
await mkdir(resolve(site, 'static/skills/flow'), { recursive: true });
await copyFile(resolve(here, '..', skill), resolve(site, 'static', skill));

for (const name of ['changelog.css', 'changelog.js']) {
    await copyFile(resolve(bundle, 'templates/components', name), resolve(site, 'static/darkwood', name));
}
