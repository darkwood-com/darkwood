// Run after a public release. The offline Hugo build consumes only this projection.
import {execFileSync} from 'node:child_process';
import {writeFileSync} from 'node:fs';
const repo = 'darkwood-com/darkwood-php-component-flow';
const releases = JSON.parse(execFileSync('gh', ['api', '--paginate', '--slurp', 'repos/'+repo+'/releases?per_page=100'])).flat();
const rows = releases.filter(r => !r.draft && !r.prerelease && /^v\d+\.\d+\.\d+$/.test(r.tag_name) && r.published_at)
    .map(r => ({
        tag:r.tag_name, date:r.published_at.slice(0,10),
        label:(r.body || '').replace(/\r/g,'').split(/^\*{0,2}Full Changelog/m)[0].trim(),
    })).sort((a,b)=>b.tag.localeCompare(a.tag,'en',{numeric:true}));
if (!rows.length) throw Error('Empty release feed');
writeFileSync(new URL('./src/data/flow_releases.json',import.meta.url),JSON.stringify(rows,null,2)+'\n');
