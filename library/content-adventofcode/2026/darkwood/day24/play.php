<?php require __DIR__.'/solve.php'; ?>
<!doctype html>
<html lang="fr">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>La guirlande de minuit · Darkwood #24</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 50% 30%,#213c51,#0b172a 64%,#060f1d);color:#fff3d4;font:16px/1.45 system-ui}
main{width:min(100%,472px);margin:auto;padding:20px 14px;text-align:center}
header{color:#ffd58b;font:bold 12px monospace;letter-spacing:2px}
h1{font:normal clamp(26px,7vw,39px) Georgia,serif;margin:8px 0}
p{margin:8px 0;color:#d4dfef}
output,footer{display:flex;justify-content:space-between;gap:6px;margin:12px 0}
output{color:#89efe0;font-weight:600}
.house{padding:12px;border:1px solid #977545;box-shadow:0 12px 28px #0005,inset 0 0 0 4px #182539;border-radius:20px;background:#0b1524}
#board{position:relative;display:grid;grid-template-columns:repeat(5,1fr);aspect-ratio:1}
button{color:inherit;font:600 15px system-ui;cursor:pointer;background:#243953;border:none;border-radius:10px;min-height:43px;touch-action:manipulation}
button:disabled{opacity:.5;cursor:default}
button:focus-visible{outline:3px solid white;outline-offset:1px}
footer button{flex:1;padding:3px}
#hint{background:#fbd18d;color:#231f1e}
#board button{min-height:0;position:relative;background:transparent;padding:0;display:grid;place-items:center;isolation:isolate}
#board button:before{content:'';position:absolute;inset:10% 12%;background:linear-gradient(115deg,#ffffff12,transparent 55%),#192d44;border:1px solid #446078;border-radius:50% 50% 12% 12%;box-shadow:0 3px #344963;z-index:-1}
#board button.lit:before{background:var(--bulb);border-color:#fff9;box-shadow:0 0 15px color-mix(in srgb,var(--bulb) 35%,transparent)}
#board button.next:before{border:2px dashed #edfaff}
#board button.tip:before{border:3px solid #fff;background:#486b7f}
#board button.here:before{outline:2px solid white;outline-offset:2px}
#board button{font:600 clamp(13px,3vw,16px) system-ui;color:#b8cce1}
#board button.lit{color:#112237;font-size:clamp(16px,4vw,23px)}
#board button.star{color:#ffda8b;font-size:clamp(22px,6vw,35px)}
#board .clock{display:grid;place-items:center;color:#e3ba77}
.clock svg{width:80%;height:80%}
#wire{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
#msg{color:#ffdb94;min-height:3em;font-size:15px}
small{font-size:13px;color:#b7c8db}
.won .clock{filter:drop-shadow(0 0 6px gold)}
@media(prefers-reduced-motion:no-preference){.won .lit:before{animation:glow .7s ease-out backwards;animation-delay:var(--delay)}@keyframes glow{from{filter:brightness(1.7)}to{filter:none}}}
</style>
<main>
<header>DARKWOOD · 24 DÉCEMBRE 2026</header>
<h1>La guirlande de minuit</h1>
<p>Pars de A5. Allume les 24 fenêtres sans diagonale ni retour sur tes pas. Évite l’horloge et termine sur l’étoile en C2.</p>
<output><span id="count"></span><span id="bends"></span></output>
<div class="house"><div id="board"></div></div>
<footer><button id="undo">Annuler</button><button id="hint">Indice</button><button id="reset">Repartir</button></footer>
<p id="msg" role="status"></p>
<small>① Termine la guirlande. ② Réduis le nombre de virages.</small>
</main>
<script>
const map=<?= json_encode($board) ?>;
const routes=<?= json_encode(array_column($solutions,1)) ?>;
const goal=map.indexOf('E'), path=[map.indexOf('S')];
const $=id=>document.getElementById(id);
const label=i=>'ABCDE'[i%5]+(1+Math.floor(i/5));
const distance=(a,b)=>Math.abs(a%5-b%5)+Math.abs(Math.floor(a/5)-Math.floor(b/5));
const legal=i=>distance(i,path.at(-1))===1 && !path.includes(i) && (i!==goal || path.length===23);
const gold='#ffd079',ice='#80eddd';
const cells=[...map].map((s,i)=>{
  if(s==='#'){
    const clock=document.createElement('div');
    clock.className='clock';
    clock.innerHTML='<svg role="img" aria-label="Horloge" viewBox="0 0 60 60" fill="none" stroke="currentColor"><circle cx="30" cy="30" r="26"/><circle cx="30" cy="30" r="22" stroke-width="3" stroke-dasharray="1 10.519"/><path id="hand" stroke-width="3" stroke-linecap="round"/><circle cx="30" cy="30" r="2" fill="currentColor"/></svg>';
    $('board').append(clock);
    return null;
  }
  const b=document.createElement('button');
  b.onclick=()=>{
    if(legal(i)){path.push(i);render();return;}
    render(i===goal?'L’étoile doit être la dernière fenêtre.':path.includes(i)?'Fenêtre déjà allumée. Utilise Annuler pour revenir en arrière.':'Choisis une voisine en pointillés.');
  };
  $('board').append(b);
  return b;
});
const wire=document.createElementNS('http://www.w3.org/2000/svg','svg');
wire.id='wire';wire.setAttribute('viewBox','0 0 100 100');wire.setAttribute('aria-hidden','true');
$('board').append(wire);
function render(message='',tip=-1){
  let bends=0;
  wire.replaceChildren();
  path.forEach((v,n)=>{
    if(!n)return;
    const u=path[n-1];
    if(n>1 && v-u!==u-path[n-2])bends++;
    const seg=document.createElementNS(wire.namespaceURI,'line');
    for(const [j,i,k] of [[1,u,v],[2,v,u]]){
      seg.setAttribute('x'+j,10+20*(i%5)+7*(k%5-i%5));
      seg.setAttribute('y'+j,10+20*Math.floor(i/5)+7*(Math.floor(k/5)-Math.floor(i/5)));
    }
    seg.setAttribute('stroke',n<12?gold:ice);
    seg.setAttribute('stroke-width',1.45);
    wire.append(seg);
  });
  const won=path.length===24;
  $('board').classList.toggle('won',won);
  cells.forEach((b,i)=>{
    if(!b)return;
    const n=path.indexOf(i);
    b.textContent=n>=0?n+1:i===goal?'★':label(i);
    b.className=n>=0?'lit':i===goal?'star':'';
    if(legal(i))b.classList.add('next');
    if(i===tip)b.classList.add('tip');
    if(i===path.at(-1))b.classList.add('here');
    b.style.setProperty('--bulb',n<12?gold:ice);
    b.style.setProperty('--delay',n*.035+'s');
    b.setAttribute('aria-label',label(i)+(n>=0?', allumée en position '+(n+1):i===goal?', étoile':'')+(legal(i)?', accessible':''));
  });
  const angle=path.length*Math.PI/12;
  $('hand').setAttribute('d','M30 17V30L'+(30+18*Math.sin(angle))+' '+(30-18*Math.cos(angle)));
  $('count').textContent=path.length+' / 24 fenêtres';
  $('bends').textContent=bends+' virage'+(bends===1?'':'s');
  $('undo').disabled=path.length===1;
  $('hint').disabled=won;
  if(won)message=bends===<?= $minimum ?>?'Minuit ! Trajet optimal. Joyeux Noël !':'Guirlande terminée ! Peux-tu faire moins de virages ?';
  else if(!cells.some((b,i)=>b&&legal(i)))message='Impasse. Annule un ou plusieurs pas.';
  $('msg').textContent=message||'Choisis une fenêtre en pointillés.';
}
$('undo').onclick=()=>{path.pop();render()};
$('reset').onclick=()=>{path.length=1;render()};
$('hint').onclick=()=>{
  const plan=routes.find(r=>path.every((v,n)=>r[n]===v));
  if(!plan)return render('Aucun trajet complet depuis cette position. Annule un ou plusieurs pas.');
  const next=plan[path.length];
  render('Pour limiter les virages, essaie '+label(next)+'.',next);
};
render();
</script>
</html>
