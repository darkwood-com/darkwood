<!doctype html>
<html lang="fr">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>La couronne de lumière · Darkwood #20</title>
<style>
*{box-sizing:border-box}body{margin:0;color:#e8f4f3;background:radial-gradient(ellipse at 30% 45%,#123b42,#08151e 65%);font:17px/1.5 system-ui;min-height:100vh;display:grid;place-items:center}
main{width:min(980px,94%);padding:36px 0}article{display:grid;grid-template-columns:1.15fr 1fr;align-items:center;gap:4%}
small{font:600 13px monospace;letter-spacing:2px;color:#83dfcf}h1{font:normal clamp(38px,5vw,62px)/1.02 Georgia;margin:20px 0}p{color:#b4cdd3}svg{width:100%;display:block}
text{fill:#fff;text-anchor:middle}circle{fill:#17323f;stroke:#61828c;stroke-width:1.4}.on{fill:#ffce72;stroke:#fff4b7;filter:drop-shadow(0 0 7px #ffae3499)}
nav{display:flex;gap:8px;margin:15px 0}button{background:#193744;border:1px solid #446572;border-radius:12px;padding:12px;color:white;font:inherit;cursor:pointer;min-width:45px}button:hover{border-color:white}#play{background:#94e7d4;color:#0c2430;flex:1;font-weight:600}input{width:100%;accent-color:#ffce72;margin:12px 0}
label{display:flex;justify-content:space-between;font:16px monospace}b{color:#ffce72}footer{border-top:1px solid #32515a;padding-top:16px;color:#98c4c6;font-size:15px}
@media(max-width:700px){article{display:flex;flex-direction:column}svg{max-width:320px}main{padding:16px 0}section{width:100%}h1{font-size:36px;margin:10px 0}p{font-size:15px}}
</style>
<main><article>
<svg viewBox="-230 -230 460 460" role="img" aria-label="Couronne de 23 lampes, la première en haut">
<g fill="none" stroke="#39616b"><path d="M0 -182a182 182 0 1 1 0 364a182 182 0 1 1 0 -364"/><path d="M0 -151a151 151 0 1 1 0 302a151 151 0 1 1 0 -302" stroke-dasharray="2 7"/></g>
<g id="lights"></g><text y="-58" font-size="13" letter-spacing="3">ALLUMÉES</text>
<text id="count" y="23" font-size="84" font-family="Georgia"></text>
<text y="57" font-size="16">sur 23 lampes</text><text y="92" font-size="14" style="fill:#94e7d4">Toujours un nombre impair</text>
</svg>
<section><small>DARKWOOD · 20 DÉCEMBRE</small>
<h1>La couronne<br>de lumière</h1>
<p>Chaque lampe regarde son état et celui de ses deux voisines. Si une ou trois de ces lampes sont allumées, elle brillera au prochain instant.</p>
<label for="tick">Instant <b id="index"></b></label>
<input id="tick" type="range" min="0" value="0">
<nav><button id="reset" aria-label="Revenir au début">↺</button><button id="prev" aria-label="Instant précédent">−</button><button id="play">Lecture</button><button id="next" aria-label="Instant suivant">+</button></nav>
<footer id="info"></footer></section></article></main>
<script>
const frames = <?= json_encode($frames, JSON_THROW_ON_ERROR) ?>;
const el = id => document.getElementById(id);
const slider=el('tick'), end=frames.length;
slider.max=end;
frames.push(frames[0]);
const lamps=Array.from({length:23},(_,i)=>{
 const a=2*Math.PI*i/23;
 const c=document.createElementNS('http://www.w3.org/2000/svg','circle');
 c.setAttribute('cx',182*Math.sin(a));c.setAttribute('cy',-182*Math.cos(a));c.setAttribute('r',15);
 el('lights').append(c);return c;
});
let timer;
function show(t){
 slider.value=t;
 let n=0;
 lamps.forEach((c,i)=>{const lit=!!(frames[t]&(1<<i));n+=Number(lit);c.classList.toggle('on',lit)});
 el('count').textContent=n;el('index').textContent=t+' / '+end;
 el('info').textContent=t===end?'Le motif initial est revenu. Un cycle complet vient de se terminer.':'À cet instant, la couronne consomme '+n+' unités d’énergie. Le motif de départ revient à l’instant '+end+'.';
}
function stop(){clearInterval(timer);timer=null;el('play').textContent='Lecture'}
function move(t){stop();show(Math.max(0,Math.min(end,t)))}
slider.oninput=()=>move(+slider.value);
el('prev').onclick=()=>move(+slider.value-1);
el('next').onclick=()=>move(+slider.value+1);
el('reset').onclick=()=>move(0);
el('play').onclick=()=>{
 if(timer)return stop();
 if(+slider.value===end)show(0);
 el('play').textContent='Pause';
 timer=setInterval(()=>{show(+slider.value+1);if(+slider.value===end)stop()},220);
};
show(0);
</script></html>
