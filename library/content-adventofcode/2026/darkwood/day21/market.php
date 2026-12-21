<?php $rows = file(__DIR__.'/districts.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES); ?>
<!doctype html>
<html lang="fr">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Les sept étoiles du marché · Darkwood #21</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(ellipse at 70% 40%,#143736,#08131f 75%);color:#fff8e9;font:17px/1.5 system-ui}
main{width:min(980px,94%);display:grid;grid-template-columns:4fr 5fr;gap:5%;align-items:center;padding:30px 0}
h1{font:normal clamp(38px,5vw,63px)/1.04 Georgia;margin:18px 0}small{font:600 13px monospace;letter-spacing:2px;color:#8ce5dc}p{color:#c3d6dc}b{color:#ffd47c}
#board{display:grid;grid-template-columns:5% repeat(7,1fr);gap:2px;align-items:center;text-align:center;color:#c1d9df;font:14px monospace}
button{color:inherit;cursor:pointer;font:inherit;border:1px solid #528080;border-radius:10px;padding:10px 14px;background:#1a3641}
button:focus-visible,button:hover{outline:2px solid white;z-index:2}
#board button{position:relative;display:grid;place-items:center;background:var(--color);border-radius:5px;border:none;aspect-ratio:1;padding:0;color:#ffdc83;font-size:clamp(23px,4vw,40px)}
#board button:before{content:attr(data-zone);position:absolute;top:3%;left:6%;color:#fff;font:11px system-ui}
#board .fixed{color:#fff;cursor:default;box-shadow:inset 0 0 0 2px #fff}
#board .wrong{box-shadow:inset 0 0 0 3px #ff8a87}
nav{display:flex;flex-wrap:wrap;gap:8px}#hint{color:#12272d;background:#a5ead9}
#message{min-height:3em;color:#ffda90}footer{margin-top:14px;font-size:14px;color:#c3d6dc}
@media(max-width:740px){main{display:flex;flex-direction:column;max-width:490px;padding:16px 0}h1{margin:8px 0;font-size:34px}section{width:100%}p{font-size:15px;margin:9px 0}#board button{font-size:26px}#board button:before{font-size:9px}#message{min-height:2em}button{font-size:15px}}
</style>
<main><section><small>DARKWOOD · 21 DÉCEMBRE</small>
<h1>Les sept étoiles du marché</h1>
<p>Posez <b>une étoile par ligne, par colonne et par quartier</b>. Les étoiles ne doivent pas se toucher, même en diagonale.</p>
<p>Les deux étoiles blanches sont fixes. Touchez une case pour ajouter ou retirer une étoile dorée.</p>
<nav><button id="hint">Indice</button><button id="undo">Annuler</button><button id="clear">Rejouer</button></nav>
<p id="message" role="status"></p></section>
<section><div id="board"></div><footer>Chaque quartier a sa couleur et sa lettre. Les contours rouges signalent un conflit.</footer></section></main>
<script>
const grid=<?= json_encode($rows, JSON_THROW_ON_ERROR) ?>;
const colors=['#255663','#764354','#36553c','#574372','#805324','#2a4779','#726037'];
const board=document.querySelector('#board'), msg=document.querySelector('#message');
const fixed=[11,37], cells=[], historyStack=[];
let chosen=new Set(fixed);
const col=i=>i%7, row=i=>Math.floor(i/7), zone=i=>grid[row(i)][col(i)];
const nameOf=i=>'ABCDEFG'[col(i)]+(row(i)+1);
function label(text){const node=document.createElement('span');node.textContent=text;board.append(node)}
label('');for(const c of 'ABCDEFG')label(c);
function conflict(i,j){return row(i)===row(j)||col(i)===col(j)||zone(i)===zone(j)||(Math.abs(row(i)-row(j))===1&&Math.abs(col(i)-col(j))===1)}
function toggle(i){if(chosen.has(i))chosen.delete(i);else chosen.add(i);draw()}
for(let i=0;i<49;i++){
 if(!col(i))label(row(i)+1);
 const b=document.createElement('button');cells.push(b);board.append(b);
 b.dataset.zone=zone(i);b.style.setProperty('--color',colors[zone(i).charCodeAt(0)-65]);
 b.disabled=fixed.includes(i);b.classList.toggle('fixed',b.disabled);
 b.setAttribute('aria-label',nameOf(i)+', quartier '+zone(i)+(b.disabled?', étoile fixe':''));
 b.onclick=()=>{historyStack.push(i);toggle(i)};
}
function draw(){
 let error=false;
 cells.forEach((b,i)=>{
  const on=chosen.has(i),bad=on&&[...chosen].some(j=>j!==i&&conflict(i,j));
  b.textContent=on?'★':'';b.classList.toggle('wrong',bad);b.setAttribute('aria-pressed',String(on));error ||= bad;
 });
 msg.textContent=error?'Deux étoiles sont en conflit.':chosen.size===7?'Bravo ! Les sept quartiers brillent.':chosen.size+' / 7 étoiles en place';
}
function complete(set){
 if(set.size===7)return set;
 const r=grid.findIndex((_,r)=>![...set].some(j=>row(j)===r));
 for(let i=7*r;i<7*r+7;i++){
  if([...set].some(j=>conflict(i,j)))continue;
  const answer=complete(new Set([...set,i]));if(answer)return answer;
 }
}
document.querySelector('#hint').onclick=()=>{
 if(cells.some(b=>b.classList.contains('wrong'))||chosen.size===7)return;
 const solution=complete(chosen);
 msg.textContent=solution?'Essayez la case '+nameOf([...solution].find(i=>!chosen.has(i)))+'.':'Cette disposition mène à une impasse. Revenez en arrière.';
};
document.querySelector('#undo').onclick=()=>{if(historyStack.length)toggle(historyStack.pop())};
document.querySelector('#clear').onclick=()=>{historyStack.length=0;chosen=new Set(fixed);draw()};
draw();
</script></html>
