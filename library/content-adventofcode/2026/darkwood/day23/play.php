<?php $grid = implode('', file(__DIR__.'/mosaic.txt', FILE_IGNORE_NEW_LINES)); ?>
<!doctype html>
<html lang="fr">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Le vitrail de Noël · Darkwood #23</title>
<style>
*{box-sizing:border-box}
body{margin:0;color:#fff4d7;background:radial-gradient(ellipse at 50% 30%,#213950,#080f1c 75%);font:16px/1.45 system-ui;min-height:100vh}
main{width:min(100%,480px);margin:auto;padding:20px 14px;text-align:center}
header{font:700 12px monospace;letter-spacing:2px;color:#edc37c}
h1{font:normal clamp(30px,8vw,42px) Georgia,serif;margin:10px 0}
p{margin:10px 0;color:#d4deed}
#glass{background:#0b1524;border:1px solid #977545;box-shadow:0 10px 28px #0005,inset 0 0 0 4px #182539;border-radius:20px;padding:10px;display:grid;grid-template-columns:repeat(6,1fr);gap:4px;position:relative}
button{color:inherit;font:600 15px system-ui;cursor:pointer;background:#243953;border:none;border-radius:10px;min-height:43px;touch-action:manipulation}
button:disabled{opacity:.5;cursor:default}
button:focus-visible{outline:3px solid white;outline-offset:1px;z-index:3}
#glass button{min-width:0;min-height:0;aspect-ratio:1;display:grid;place-items:center;padding:0;position:relative;color:#122232;background:linear-gradient(140deg,#ffffff47,transparent 50%,#0002),var(--tone);font-size:clamp(21px,6vw,32px);border-radius:8px;box-shadow:inset 0 0 0 3px #ffffff38}
.A{--tone:#ffc465}.B{--tone:#5be3cf}.C{--tone:#fa939b}
#glass .pillar{--tone:#2e405b;color:#a6bad1;border-radius:50%;font-size:20px}
#glass .fixed{background:#182e43;color:var(--tone);box-shadow:inset 0 0 0 2px var(--tone)}
#glass .pair{background:#25464c}
#glass .selected,#glass .hint{outline:3px solid white;outline-offset:-4px;z-index:1}
#glass .hint{outline-style:dashed}
.fixed:after{content:'';position:absolute;border-radius:4px;background:#fff3d4;z-index:2}
.right:after,.left:after{height:6px;width:28%;right:-2px}
.left:after{left:-2px}
.up:after,.down:after{width:6px;height:28%;bottom:-2px}
.up:after{top:-2px}
output,footer{display:flex;justify-content:space-between;gap:6px;margin:12px 0}
output{color:#8ce5d6;font-weight:600}
footer button{flex:1;padding:4px}
#hint{background:#fbd18d;color:#231f1e}
#msg{min-height:3em;font-size:15px;color:#ffdea4}
</style>
<main>
<header>DARKWOOD · 23 DÉCEMBRE 2026</header>
<h1>Le vitrail de Noël</h1>
<p>Relie deux cases voisines en ligne ou en colonne. Couvre tout le vitrail en évitant les quatre piliers. Deux symboles identiques rapportent un point.</p>
<output><span id="tiles"></span><span id="score"></span></output>
<div id="glass" aria-label="Vitrail de six lignes et six colonnes"></div>
<footer><button id="undo">Annuler</button><button id="hint">Indice</button><button id="reset">Repartir</button></footer>
<p id="msg" role="status"></p>
</main>
<script>
const grid = <?= json_encode($grid, JSON_HEX_TAG) ?>;
const $ = id => document.getElementById(id);
const signs = {A:'✦',B:'◆',C:'●','#':'✕'};
const names = {A:'étoile',B:'losange',C:'rond','#':'pilier'};
const pos = i => 'ABCDEF'[i%6]+(1+Math.floor(i/6));
const near = (a,b) => Math.abs(a%6-b%6)+Math.abs(Math.floor(a/6)-Math.floor(b/6))===1;
const match = ([a,b]) => Number(grid[a]===grid[b]);
const empty = () => [...grid].map(x=>x==='#');
let moves=[], historyLog=[], selected=null, hint=[];
function best(used){
  const i=used.indexOf(false);
  if(i<0) return {points:0,move:[]};
  let result=null;
  for(const j of [i+1,i+6]){
    if(j>=36 || used[j] || !near(i,j))continue;
    const next=used.slice();
    next[i]=next[j]=true;
    const tail=best(next);
    if(!tail)continue;
    const points=match([i,j])+tail.points;
    if(!result || points>result.points)result={points,move:[i,j]};
  }
  return result;
}
const maximum=best(empty()).points;
const cells=[...grid].map((s,i)=>{
  const b=document.createElement('button');
  b.disabled=s==='#';
  b.textContent=signs[s];
  b.onclick=()=>choose(i);
  $('glass').append(b);
  return b;
});
function choose(i){
  hint=[];
  const old=moves.findIndex(m=>m.includes(i));
  if(old>=0){
    historyLog.push(moves.slice());
    moves.splice(old,1);
    selected=null;
  }else if(selected===i)selected=null;
  else if(selected===null)selected=i;
  else if(near(selected,i)){
    historyLog.push(moves.slice());
    moves.push([selected,i]);
    selected=null;
  }else return render('Choisis une voisine de '+pos(selected)+' ou touche à nouveau la première case.');
  render();
}
function render(message=''){
  const points=moves.reduce((sum,m)=>sum+match(m),0);
  cells.forEach((b,i)=>{
    const pair=moves.find(m=>m.includes(i));
    let label=pos(i)+' '+names[grid[i]];
    b.className=grid[i]==='#'?'pillar':grid[i];
    if(pair){
      const j=pair.find(x=>x!==i);
      b.classList.add('fixed',({'1':'right','-1':'left','6':'down','-6':'up'})[j-i]);
      if(match(pair))b.classList.add('pair');
      label+=', relié à '+pos(j)+', retirer';
    }
    b.classList.toggle('selected',selected===i);
    b.classList.toggle('hint',hint.includes(i));
    b.setAttribute('aria-label',label);
    b.setAttribute('aria-pressed',String(selected===i));
  });
  $('tiles').textContent=moves.length+' / 16 pièces';
  $('score').textContent=points+' point'+(points===1?'':'s');
  $('undo').disabled=!historyLog.length && selected===null;
  if(moves.length===16)message=points===maximum?'Bravo, vitrail parfait ! Tu as atteint le maximum.':'Vitrail complet ! Peux-tu gagner plus de points ?';
  $('msg').textContent=message || (selected===null?'Touche une pièce posée pour la retirer.':pos(selected)+' sélectionnée. Choisis une case voisine.');
}
$('hint').onclick=()=>{
  selected=null;
  const used=empty();
  moves.flat().forEach(i=>used[i]=true);
  const plan=best(used);
  hint=plan?.move||[];
  render(plan?'Essaie '+hint.map(pos).join(' et ')+' pour le meilleur score avec tes pièces.':'Impasse ! Retire une pièce pour pouvoir finir.');
};
$('reset').onclick=()=>{moves=[];historyLog=[];hint=[];selected=null;render()};
$('undo').onclick=()=>{if(selected===null)moves=historyLog.pop()||[];selected=null;hint=[];render()};
render();
</script>
</html>
