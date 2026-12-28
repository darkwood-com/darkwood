import { copyFile, cp, mkdir, writeFile } from 'node:fs/promises';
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

// Optional build-time snapshot. Never send visitor IPs or credentials to GitHub.
let stars = null;
try {
    const response = await fetch('https://api.github.com/repos/darkwood-com/darkwood-php-component-flow', {
        signal: AbortSignal.timeout(3000),
    });
    if (response.ok) {
        const repo = await response.json();
        if (repo.private === false && repo.full_name === 'darkwood-com/darkwood-php-component-flow'
            && Number.isSafeInteger(repo.stargazers_count) && repo.stargazers_count >= 0) stars = repo.stargazers_count;
    }
} catch {
    console.warn('Star count unavailable, building the repository link only.');
}
await writeFile(resolve(site, 'data/flow_repository.json'), JSON.stringify({stars}));
