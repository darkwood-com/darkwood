const texts = {
  fr: ['Une page à allumer', 'Touchez les trois étoiles pour réveiller la forêt.', 'Une idée', 'Le temps', 'Le partage', 'Une question griffonnée dans la marge. Parfois, il ne faut rien de plus pour commencer.', 'Un après-midi à soi, sans regarder l’heure. Même les sapins prennent leur temps.', 'Une lumière à la fenêtre. Quelqu’un a gardé une place pour vous.', 'Joyeux Noël !', 'Merci de faire vivre ces pages en les lisant. Je vous souhaite du temps pour les idées qui vous amusent et pour les gens qui vous manquent. — Mathieu', 'Garder ma carte', 'Rejouer'],
  en: ['Light up the page', 'Tap the three stars to wake the forest.', 'An idea', 'Time', 'Sharing', 'A question scribbled in the margin. Sometimes that’s all it takes to begin.', 'A whole afternoon to yourself, with no clock in sight. Even the fir trees take their time.', 'A light in the window. Someone has saved you a seat.', 'Merry Christmas!', 'Thank you for bringing these pages to life by reading them. I wish you time for the ideas you enjoy and the people you miss. — Mathieu', 'Save my card', 'Play again'],
  de: ['Eine Seite voller Licht', 'Tippe auf die drei Sterne, um den Wald zu wecken.', 'Eine Idee', 'Zeit', 'Gemeinsam', 'Eine Frage, an den Rand gekritzelt. Manchmal braucht es gar nicht mehr, um anzufangen.', 'Ein Nachmittag ganz für dich, ohne auf die Uhr zu schauen. Auch die Tannen lassen sich Zeit.', 'Licht im Fenster. Jemand hat dir einen Platz freigehalten.', 'Frohe Weihnachten!', 'Danke, dass du diese Seiten mit Leben füllst, indem du sie liest. Ich wünsche dir Zeit für die Ideen, die dir Freude machen, und für die Menschen, die dir fehlen. — Mathieu', 'Karte speichern', 'Noch einmal']
};
const byId = id => document.getElementById(id);
const language = document.querySelector('select');
const query = new URLSearchParams(location.search).get('lang') || navigator.language.slice(0, 2);
language.value = Object.hasOwn(texts, query) ? query : 'fr';
const points = [[210, 305], [500, 94], [770, 418]];
const lit = new Set();
let last = -1;

function illustration() {
  let seed = 41;
  const random = () => (seed = seed * 16807 % 2147483647) / 2147483647;
  const many = (n, fn) => Array.from({length:n}, (_, i) => fn(i)).join('');
  const star = (x,y,r) => `<path transform="translate(${x} ${y}) scale(${r})" fill="#fff4ba" d="M0 -1Q.08 -.08 .72 0Q.08 .08 0 1Q-.08 .08 -.72 0Q-.08 -.08 0 -1"/>`;
  const glow = (x,y,r) => `<circle cx="${x}" cy="${y}" r="${r}" fill="url(#glow)"/>`;
  const tree = (x,y,h,color) => `<g transform="translate(${x} ${y}) scale(${h/100})">
    <path d="M-2 0V-22H2V0" fill="#503338"/>
    ${many(6,i=>`<g transform="translate(0 ${-100+i*11}) scale(${.46+i*.14})"><path d="M0 0Q-7 19 -23 27L-13 26L-18 30L0 27L19 30L13 26L23 27Q8 16 0 0" fill="${color}"/><path d="M0 0Q-5 15 -18 23L-6 19L-10 23L3 17L14 20Q5 12 0 0" fill="#d2ebeb"/></g>`)}
  </g>`;
  const side = 'M500 501Q364 423 45 479L94 616Q323 571 500 654Z';
  const page = `<path d="${side}" fill="#b13d34" stroke="#fdad58" stroke-width="8" transform="translate(0 16)"/>
    ${many(6,i=>`<path d="${side}" fill="url(#paper)" stroke="#bb804d" stroke-width="2" transform="translate(0 ${10-i*5})"/>`)}
    <path d="M496 477Q316 374 56 458L104 585Q355 538 496 634" fill="#ecf7f1"/>`;
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 700" aria-hidden="true">
  <defs>
    <radialGradient id="glow"><stop stop-color="#fffdd5"/><stop offset=".18" stop-color="#ffcb5c" stop-opacity=".85"/><stop offset="1" stop-color="#ffad3f" stop-opacity="0"/></radialGradient>
    <linearGradient id="paper"><stop stop-color="#f9dd90"/><stop offset=".7" stop-color="#fff3cd"/><stop offset="1" stop-color="#c88a50"/></linearGradient>
  </defs>
  <ellipse cx="500" cy="605" rx="450" ry="70" fill="#001022" opacity=".5"/>
  ${many(45,()=>star(65+random()*870,20+random()*380,2+random()*8))}
  ${glow(694,163,130)}<circle cx="694" cy="163" r="63" fill="#fff0bc"/>
  ${page}<g transform="translate(1000 0) scale(-1 1)">${page}</g>
  <path d="M142 456L345 196L475 335L573 235L610 261L681 211L862 467Z" fill="#527e92"/>
  <path d="M250 318L345 196L427 284L361 246L388 301L324 249Z M580 302L681 211L767 335L672 247L649 286L658 247Z" fill="#c2e9ec"/>
  ${many(38,i=>tree(145+i*19,451+random()*32,75+random()*116,'#255367'))}
  <path d="M94 483Q310 427 500 479Q672 410 892 473L850 566Q656 536 500 612Q310 527 112 563" fill="#c6e4ea"/>
  <path d="M112 546Q260 475 430 524T867 502L849 564Q670 536 500 618Q297 549 112 573" fill="#f3faf5"/>
  <path d="M751 467Q826 483 676 506T596 559L506 610Q482 540 620 514T739 463" fill="#8abdcf"/>
  ${tree(210,508,203,'#0a3846')}${tree(129,548,121,'#145467')}
  ${tree(300,525,128,'#19645e')}${tree(859,504,242,'#0b394a')}${tree(903,536,126,'#136059')}
  <path d="M638 470V388L691 337H782L831 395V470Z" fill="#963e2f"/>
  <path d="M638 470V389L691 337L741 393V470Z" fill="#d56840"/>
  <path d="M627 395L690 328H785L846 395H739L690 348L644 397Z" fill="#492d35"/>
  <path d="M621 390L687 317H788L850 388H743L690 339L638 392Z" fill="#fff8de"/>
  <path d="M669 470V418H705V470" fill="#482c34"/>
  ${[770,806].map(x=>`<rect x="${x-12}" y="412" width="23" height="32" fill="${lit.has(2)?'#ffe282':'#152b36'}" stroke="#f7b76c" stroke-width="4"/>`).join('')}
  ${tree(500,545,451,'#07534e')}
  ${many(5,i=>many(5+i*2,j=>{
    const f=j/(4+i*2),x=500+(f-.5)*(69+i*26),y=202+i*62+Math.sin(f*Math.PI)*21;
    return (lit.has(1)?glow(x,y,20):'')+`<circle cx="${x}" cy="${y}" r="5" fill="${lit.has(1)?'#fff5a2':'#a34c3d'}"/>`;
  }))}
  ${lit.has(0)?many(19,()=>{const x=150+random()*200,y=337+random()*208;return glow(x,y,29)+star(x,y,8)}):''}
  ${lit.has(2)?glow(775,429,102)+glow(806,429,61):''}
  ${points.map(([x,y],i)=>lit.has(i)?glow(x,y,104)+star(x,y,42):'').join('')}
  ${many(85,()=>`<circle class="flake" style="animation-delay:-${random()*4}s" cx="${55+random()*890}" cy="${random()*515}" r="${1+random()*2.2}" fill="#fff"/>`)}
  </svg>`;
}

function render() {
  const t = texts[language.value];
  document.documentElement.lang = language.value;
  document.title = t[0] + ' · Darkwood 2026';
  document.querySelector('h1').textContent = t[0];
  byId('art').innerHTML = illustration();
  const complete = lit.size === 3;
  byId('step').textContent = complete ? t[8] : (last < 0 ? '' : t[last+2]+' · ')+lit.size+' / 3';
  byId('note').textContent = complete ? t[9] : last < 0 ? t[1] : t[last+5];
  byId('save').textContent = t[10];
  byId('again').textContent = t[11];
  byId('tools').hidden = !complete;
  document.querySelectorAll('.light').forEach((b,i)=>{
    b.disabled = lit.has(i);
    b.setAttribute('aria-label', t[2+i]);
  });
}
points.forEach(([x,y],i)=>{
  const button = document.createElement('button');
  button.className = 'light';
  button.textContent = '✦';
  button.style.left = x/10+'%';
  button.style.top = y/7+'%';
  button.onclick = () => {
    last = i;
    lit.add(i);
    render();
    if (lit.size === 3) byId('save').focus();
  };
  byId('book').append(button);
});
language.onchange = render;
byId('again').onclick = () => {
  lit.clear();
  last = -1;
  render();
  document.querySelector('.light').focus();
};
byId('save').onclick = async () => {
  const img = new Image();
  img.src = 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(illustration().replace('<svg ', '<svg width="1600" height="1120" '));
  await img.decode();
  const canvas = document.createElement('canvas');
  canvas.width = 1600;
  canvas.height = 1400;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#0a2436';
  ctx.fillRect(0,0,1600,1400);
  ctx.drawImage(img,0,0);
  ctx.fillStyle = '#ffe4a3';
  ctx.textAlign = 'center';
  ctx.font = '92px Georgia, serif';
  ctx.fillText(texts[language.value][8],800,1210);
  ctx.font = '40px sans-serif';
  ctx.fillText('D A R K W O O D    ·    2 0 2 6',800,1310);
  const a = document.createElement('a');
  a.download = 'Darkwood-2026.png';
  a.href = canvas.toDataURL();
  a.click();
};
render();
