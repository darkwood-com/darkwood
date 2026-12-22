<?php $stack = trim(file_get_contents(__DIR__ . '/stack.txt')); ?>
<!doctype html>
<html lang="fr">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>La pile de cadeaux · Darkwood #22</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:radial-gradient(ellipse at 50% 40%,#203f49,#08151f 75%);color:#fff7e6;font:16px/1.45 system-ui;min-height:100vh}
main{width:min(100%,470px);padding:24px 18px;margin:auto}
header{color:#ffd184;font:bold 12px monospace;letter-spacing:2px}
h1{font-size:clamp(25px,7vw,34px);letter-spacing:-1px;margin:6px 0}
p{margin:8px 0 16px;color:#c7dce2}
output,footer{display:flex;justify-content:space-between;gap:12px}
output{border-block:1px solid #ffffff36;padding:10px 0;font-weight:600;color:#93ece2}
#rack{display:grid;gap:5px;margin:15px 0}
button,.row{border:0;border-radius:9px;color:inherit;background:#253e4a;font:600 16px system-ui;min-height:44px}
button{cursor:pointer;flex:1}
.row{display:grid;grid-template-columns:58% auto;align-items:center;padding:3px 6px;gap:8px;background:transparent}
.row b{display:grid;place-items:center;background:linear-gradient(90deg,transparent 16%,#fff5cd 16% 21%,transparent 21% 79%,#fff5cd 79% 84%,transparent 84%),var(--box);color:#09202b;font:bold 21px monospace;border-radius:5px;box-shadow:inset 0 3px #ffffff42,inset 0 -4px #0002;height:39px}
.row span{font-size:14px;color:#d4e4ee}
.row.mark{background:#ffcf7136}
button:hover:not(:disabled){background:#416074}
button:focus-visible{outline:2px solid #ffd184}
button:disabled{opacity:.5;cursor:default}
#result{color:#ffd184;margin:12px 0;font-size:15px;overflow-wrap:anywhere}
</style>
<main>
<header>DARKWOOD  /  22 DÉCEMBRE 2026</header>
<h1>La pile de cadeaux</h1>
<p>Range les cadeaux de 1 en haut à 8 en bas. Choisis une ligne pour retourner toute la pile jusqu’à cette ligne incluse. Chaque cadeau pèse 1 kg.</p>
<output></output>
<div id="rack"></div>
<footer><button id="undo">Annuler</button><button id="reset">Recommencer</button></footer>
<div id="result" role="status"></div>
<p>① Trouve le minimum de gestes.<br>② Rejoue pour soulever le moins de kilos possible.</p>
</main>
<script>
const start=<?= json_encode($stack, JSON_HEX_TAG) ?>.split('');
const rack=document.querySelector('#rack'), undo=document.querySelector('#undo');
const colors=['#ffc369','#8dd5c7','#fa9683','#99bcff','#fdde86','#59c5cf','#e5acdc','#b7d982'];
let boxes=start.slice(), moves=[];
function mark(n){
  rows.forEach((row,i)=>row.classList.toggle('mark',i<n));
}
function flip(n){
  boxes.splice(0,n,...boxes.slice(0,n).reverse());
  render();
}
const rows=start.map((_,i)=>{
  const row=document.createElement(i?'button':'div');
  row.className='row';
  row.innerHTML='<b></b><span>'+(i?'Retourner '+(i+1):'Sommet')+'</span>';
  if(i){
    row.onclick=()=>{moves.push(i+1);flip(i+1)};
    row.onmouseenter=row.onfocus=()=>mark(i+1);
    row.onmouseleave=row.onblur=()=>mark(0);
  }
  rack.append(row);
  return row;
});
function render(){
  const done=boxes.join('')==='12345678';
  rows.forEach((row,i)=>{
    row.firstChild.textContent=boxes[i];
    row.style.setProperty('--box',colors[boxes[i]-1]);
    if(i) row.disabled=done;
  });
  document.querySelector('output').innerHTML='<span>Gestes · '+moves.length+'</span><span>Charge · '+moves.reduce((s,n)=>s+n,0)+' kg</span>';
  undo.disabled=!moves.length;
  document.querySelector('#result').textContent=(done?'Pile rangée ! ':'')+(moves.length?'Prises : '+moves.join(' → '):'Choisis de 2 à 8 cadeaux.');
  if(done) mark(0);
}
undo.onclick=()=>flip(moves.pop());
document.querySelector('#reset').onclick=()=>{moves=[];boxes=start.slice();mark(0);render()};
render();
</script>
</html>
