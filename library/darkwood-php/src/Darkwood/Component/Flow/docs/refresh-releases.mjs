// Run with a full public mirror clone. The offline Hugo build consumes only this projection.
import {execFileSync} from 'node:child_process';
import {writeFileSync} from 'node:fs';

const repo = 'darkwood-com/darkwood-php-component-flow';
const api = endpoint => JSON.parse(execFileSync('gh', ['api', '--paginate', '--slurp', 'repos/'+repo+'/'+endpoint+'?per_page=100'])).flat();
const git = (...args) => execFileSync('git', ['-C', process.argv[2] || '.', ...args], {encoding:'utf8', stdio:['ignore','pipe','pipe']}).trim();
const tags = new Map(api('tags').map(t => [t.name,t.commit.sha]));
const rows = api('releases').filter(r => !r.draft && !r.prerelease && /^v\d+\.\d+\.\d+$/.test(r.tag_name) && r.published_at)
    .map(r => {
        const tag = r.tag_name;
        const commit = tags.get(tag);
        if (!commit || git('rev-parse','refs/tags/'+tag+'^{commit}') !== commit) throw Error('Verify public tag '+tag);
        const row = {
            tag, date:r.published_at.slice(0,10), commit,
            label:(r.body || '').replace(/\r/g,'').split(/^\*{0,2}Full Changelog/m)[0].trim(),
        };
        if (git('ls-tree',commit,'composer.json')) {
            const req = JSON.parse(git('show',commit+':composer.json')).require || {};
            row.compatibility = Object.entries(req)
                .filter(([k]) => ['php','symfony/http-kernel'].includes(k) || k.startsWith('ext-'))
                .map(([k,v]) => (k === 'php' ? 'PHP' : k)+' '+v).join(' · ');
        }
        if (/^#{1,4} breaking changes?\s*$/im.test(row.label)) row.breaking = true;
        for (const asset of r.assets) {
            if (asset.state === 'uploaded' && /^sha256:[a-f0-9]{64}$/.test(asset.digest) && /^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/.test(asset.name)) {
                (row.assets ??= []).push({name:asset.name,sha256:asset.digest.slice(7)});
            }
        }
        return row;
    }).sort((a,b)=>b.tag.localeCompare(a.tag,'en',{numeric:true}));
if (!rows.length) throw Error('Empty release feed');
for (const [i,row] of rows.entries()) {
    const prev = rows[i+1];
    if (!prev || prev.date > row.date || prev.tag.split('.')[0] !== row.tag.split('.')[0]) continue;
    try {
        git('merge-base','--is-ancestor',prev.commit,row.commit);
        if (prev.commit !== row.commit) row.previous = prev.tag;
    } catch (error) {
        if (error.status !== 1) throw error;
    }
}
writeFileSync(new URL('./src/data/flow_releases.json',import.meta.url),JSON.stringify(rows,null,2)+'\n');
