(()=>{
'use strict';
const app=document.querySelector('#app'),demo=false,lang=document.documentElement.lang;
const t=(fr,en,de)=>({fr,en,de})[lang]||fr;
const s=JSON.parse(app.dataset.state);
const esc=v=>String(v).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
const cards=s.cards,st=s.stats,got=cards.filter(c=>c.acquired),fav=got.find(c=>c.favorite),level=demo?0:s.levels.filter(x=>x<=st.xp).length;
const rarity=t(['Commune','Peu commune','Rare','Épique','Légendaire','Mythique'],['Common','Uncommon','Rare','Epic','Legendary','Mythic'],['Gewöhnlich','Ungewöhnlich','Selten','Episch','Legendär','Mythisch']);
const finish=['original',...Object.keys(s.prices)],names=t(['Originale','Bronze','Argent','Or','Holographique','Animée','Prestige'],['Original','Bronze','Silver','Gold','Holographic','Animated','Prestige'],['Original','Bronze','Silber','Gold','Holografisch','Animiert','Prestige']);

const tabs=t(['Profil',null,'Collection','Missions','Boutique'],['Profile',null,'Collection','Missions','Shop'],['Profil',null,'Sammlung','Missionen','Shop']);
const colors=['#d0d5d6','#89dc95','#8cc3ff','#d0a6ff','#ffbf6b','#ff9595'],marks=['◇','♧','◆','✧','♛','✵'];
const $=q=>app.querySelector(q),q=new URLSearchParams(location.search);
let tab=demo?2:Math.min(4,Math.max(0,Number(q.get('tab'))||0)),selected=Number(q.get('item'))||Number(q.get('enemy'))||s.notice?.enemy||fav?.id||got[0]?.id||1;
const theme=t(['Original','Clair','Sombre','Sépia'],['Original','Light','Dark','Sepia'],['Original','Hell','Dunkel','Sepia']);
const title=t('Le grimoire','The grimoire','Das Grimoire'),master=t(['Découvert','Apprenti','Confirmé','Expert','Maître','Légende'],['Discovered','Apprentice','Skilled','Expert','Master','Legend'],['Entdeckt','Lehrling','Geübt','Experte','Meister','Legende']);
const label=t('Finition','Finish','Veredelung'),own=t('Possédée','Owned','Im Besitz'),locked=t('À débloquer','Locked','Gesperrt'),buy=t('Acquérir','Acquire','Erwerben'),equip=t('Équiper','Equip','Ausrüsten'),wallet=t('Portefeuille','Wallet','Geldbörse'),details=t('Fiche','Details','Details'),num=n=>String(n).padStart(3,'0');
const opt=(values,labels,id,aria)=>'<select class="form-select" id="'+id+'" aria-label="'+aria+'">'+values.map((v,i)=>'<option value="'+v+'">'+esc(labels[i])+'</option>').join('')+'</select>';
const btn=(a,txt,id='',cls='',disabled=false)=>'<button type="button" class="btn '+(cls==='primary'?'btn-primary':'btn-outline-secondary')+'" data-act="'+a+'" data-id="'+id+'" '+(disabled?'disabled':'')+'>'+txt+'</button>';
const meter=(v,m)=>'<div class="meter" role="progressbar" aria-label="'+t('Progression','Progress','Fortschritt')+'" aria-valuenow="'+Math.min(v,m)+'" aria-valuemin="0" aria-valuemax="'+m+'"><div style="width:'+Math.min(100,v/m*100)+'%"></div></div>';
const info=(a,b)=>'<div class="stat"><small>'+a+'</small><b>'+b+'</b></div>';
function card(c,f=c.finish||'original',open=demo||!!c.acquired,button=true){
 const tag=button?'button':'div',uri=(demo?'Prototypes/enemies/':'/media/enemies/')+encodeURIComponent(c.image_name);
 return '<'+tag+' class="book-card '+f+(open?'':' lock')+'" style="--tier:'+colors[c.tier]+'" '+(button?'data-act="card" data-id="'+c.id+'"':'')+'><span class="flex space"><span class="rar">'+marks[c.tier]+' '+rarity[c.tier]+'</span><span class="meta">'+(c.favorite?'★ ':'')+'№ '+num(c.position)+'</span></span><span class="art">'+(s.art?'<img loading="lazy" decoding="async" alt="" src="'+uri+'">':'✦')+'</span><span class="name">'+esc(c.title)+'</span><span class="numbers"><span>♥ '+c.life+'</span><span>⚔ '+c.damagemin+'–'+c.damagemax+'</span><span>⛨ '+c.armor+'</span></span><span class="end">'+(open?names[finish.indexOf(f)]+' · '+c.xp+' XP':locked)+'</span></'+tag+'>';
}
function post(action,enemy,finish=''){
 const form=document.querySelector('#command');for(const [name,value] of Object.entries({action,enemy,finish,tab})){const el=document.createElement('input');el.name=name;el.value=value;form.append(el)}form.submit();
}
function modal(html){
 const dlg=$('dialog');dlg.innerHTML='<div class="flex space"><span class="over">Darkwood　 /　 I</span>'+btn('close','×')+'</div><br>'+html;
 dlg.querySelector('button').ariaLabel=t('Fermer','Close','Schließen');if(!dlg.open)dlg.showModal();
}
const playLink='<a class="btn btn-primary" href="'+esc(app.dataset.play||'')+'">'+t('Jouer','Play','Spielen')+' →</a>';
const boosters='<a href="/'+lang+'/darks?shop=1#packs">Boosters →</a>';
function view(c){
 selected=c.id;
 const can=demo||c.acquired,stars=[1,3,5,10,25,50].filter(n=>n<=c.wins).length;
 modal('<div class="book-row">'+card(c,demo?$('#finish').value:c.finish||'original',can,false)+'<div><div class="over">'+details+' · '+num(c.position)+'</div><h2>'+esc(c.title)+'</h2><p>'+t('Rang','Rank','Rang')+' '+c.position+' / '+cards.length+' · '+c.xp+' XP · '+c.gold+' '+t('or','gold','Gold')+'</p><p>'+t('Vie · attaque · armure','Health · attack · armor','Leben · Angriff · Rüstung')+'<br>'+c.life+'　/　'+c.damagemin+'–'+c.damagemax+'　/　'+c.armor+'<br>HitLuck　'+c.hitluck+'</p>'+
 (c.acquired?'<p>'+c.acquired+' · '+c.wins+' '+(c.wins===1?t('victoire','win','Sieg'):t('victoires','wins','Siege'))+'<br>'+'★'.repeat(stars)+' '+(stars?master[stars-1]:c.origin)+'</p>':'<p>'+t('À obtenir dans Jouer en vainquant cet ennemi, ou dans un booster.','Defeat this enemy in Play or open a pack.','Besiege diesen Gegner im Spiel oder öffne ein Pack.')+' '+boosters+'</p>')+
 (demo?'<p>'+c.width+' × '+c.height+' px · ID '+c.id+'</p>':can?'<div class="flex">'+btn('favorite',c.favorite?'★ '+t('Favorite','Favorite','Favorit'):'☆ '+t('Choisir comme favorite','Set favorite','Als Favorit wählen'),c.id,'',!!c.favorite)+(s.cosmetics?btn('shop',tabs[4],c.id,'primary'):'')+'</div>':playLink)+'</div></div>');
}
function album(){
 $('#area').innerHTML='<div class="over">'+t('Bestiaire　 /　 Édition I','Bestiary　 /　 Edition I','Bestiarium　 /　 Edition I')+'</div><div class="flex space"><h1>'+title+'</h1><b id="total"></b></div>'+
 (demo?'<p>125 portraits originaux · Ordre croissant des XP · Raretés proposées, édition figée. Les familles ne sont pas renseignées dans le jeu.</p>':meter(got.length,cards.length))+
 '<div class="tools"><input class="form-control" type="search" id="search" aria-label="'+t('Recherche','Search','Suche')+'" placeholder="'+t('Nom ou numéro…','Name or number…','Name oder Nummer…')+'">'+
 opt(['all',0,1,2,3,4,5],[t('Toutes les raretés','All rarities','Alle Seltenheiten'),...rarity],'rar','Rarity')+
 opt(['asc','desc','name'],t(['Rang ↑','Rang ↓','Nom'],['Rank ↑','Rank ↓','Name'],['Rang ↑','Rang ↓','Name']),'sort','Sort')+
 (demo?opt(['unknown'],['Famille · non renseignée'],'family','Famille')+opt(finish,names.map(x=>'✦ '+x),'finish',label)+opt(['jewel','print'],['Cadre · Reliure','Cadre · Gravure'],'style','Style')+'<input type="number" min="1" max="125" id="min" value="1" aria-label="Rang minimum" style="max-width:85px"> – <input type="number" min="1" max="125" id="max" value="125" aria-label="Rang maximum" style="max-width:85px">':opt(['all','got','missing','favorite'],[t('Toutes','All','Alle'),own,locked,'★'],'owned','Collection'))+'</div><div class="grid" id="cards"></div>';
 const update=()=>{
 let rows=cards.filter(c=>(c.title.toLowerCase().includes($('#search').value.toLowerCase())||num(c.position).includes($('#search').value))&&($('#rar').value==='all'||c.tier===+$('#rar').value)&&(demo?c.position>=+$('#min').value&&c.position<=+$('#max').value:({all:true,got:c.acquired,missing:!c.acquired,favorite:c.favorite})[$('#owned').value]));
 if($('#sort').value==='desc')rows.reverse();if($('#sort').value==='name')rows.sort((a,b)=>a.title.localeCompare(b.title));
 if(demo)document.body.dataset.style=$('#style').value;
 $('#total').textContent=(demo?rows.length:got.length)+' / '+cards.length+'　·　'+(demo?'Rangs':(100*got.length/cards.length).toFixed(1)+' %');
 $('#cards').innerHTML=rows.map(c=>card(c,demo?$('#finish').value:c.finish||'original')).join('')||'<p>'+t('Aucun résultat','No results','Keine Treffer')+'</p>';
 };$('.tools').oninput=update;update();
}
function shop(){
 const c=got.find(x=>x.id===selected)||got[0];
 $('#area').innerHTML='<p>'+t('Finitions par carte, sans effet sur la puissance.','One card per finish. No combat bonus.','Je Karte, ohne Kampfvorteil.')+'</p>'+(c?'<div class="panel book-row"><div id="preview"></div><div>'+opt(got.map(x=>x.id),got.map(x=>x.title),'which',tabs[2])+'<h2 style="margin-top:16px">'+label+'</h2><div class="flex" id="variants"></div><p id="cost"></p><div id="purchase"></div></div></div>':boosters);
 if(!c)return;
 selected=c.id;$('#which').value=c.id;$('#which').onchange=e=>{selected=+e.target.value;shop()};
 function preview(f){
 const has=f==='original'||s.items.some(x=>x.enemy===c.id&&x.finish===f),active=(c.finish||'original')===f;
 $('#preview').innerHTML=card(c,f,true,false);
 $('#variants').innerHTML=finish.map((k,i)=>k==='aura'&&!s.items.some(x=>x.enemy===c.id&&x.finish===k)?'':btn('preview',names[i]+(i&&k!=='aura'?' · '+s.prices[k]+' ◈':''),k,k===f?'primary':'')).join('');
 $('#cost').textContent=(has?own:label+' · '+s.prices[f]+' Darks')+'　/　'+s.balance+' Darks';
 $('#purchase').innerHTML=btn(has?'equip':'buy',active?t('Équipée','Equipped','Ausgerüstet'):has?equip:s.balance<s.prices[f]?t('Solde insuffisant','Not enough Darks','Guthaben reicht nicht'):buy,f,'primary',active||(!has&&s.balance<s.prices[f]));
 }
 $('#variants').onclick=e=>{if(e.target.dataset.act==='preview')preview(e.target.dataset.id)};
 preview(s.notice?.action==='buy'?(s.notice.finish||'original'):c.finish||'original');
}
function render(){
 if((tab===3&&!s.missions)||(tab===4&&!s.cosmetics)||![0,2,3,4].includes(tab))tab=0;
 document.querySelectorAll('a[hreflang][href*="/album"]').forEach(link=>{
  const url=new URL(link.href);
  url.searchParams.set('tab',tab);
  if(tab===4)url.searchParams.set('item',selected);
  link.href=url.href;
 });
 if($('dialog').open)$('dialog').close();
 app.querySelectorAll('nav button').forEach(b=>b.setAttribute('aria-pressed',+b.dataset.id===tab));
 const area=$('#area');
 if(tab===2)return album();if(tab===4)return shop();
 if(tab===0){
 const rank=t(['Étincelle','Explorateur','Apprenti','Stratège','Gardien','Architecte','Oracle','Maître','Légende','Éternel'],['Spark','Explorer','Apprentice','Strategist','Guardian','Architect','Oracle','Master','Legend','Eternal'],['Funke','Entdecker','Lehrling','Stratege','Wächter','Architekt','Orakel','Meister','Legende','Ewig'])[level-1];
 area.innerHTML='<div class="hero"><div class="panel">'+(fav&&s.art?'<img class="avatar" alt="" src="/media/enemies/'+encodeURIComponent(fav.image_name)+'">':'')+'<div class="over">✦ '+rank+'　 /　'+t('Niveau','Level','Stufe')+' '+level+'</div><h1>'+esc(app.dataset.name)+'</h1><b>'+st.xp+' / '+(s.levels[level]||'∞')+' XP</b>'+meter(st.xp,s.levels[level]||st.xp)+'<div class="flex">'+info(t('Victoires','Wins','Siege'),st.wins)+info(t('Cartes','Cards','Karten'),got.length+'/'+cards.length)+info(t('Collection','Collection','Sammlung'),(got.length*100/cards.length).toFixed(1)+' %')+'</div><br><p>RPG · '+st.rpg+' XP　 /　'+t('Rang local','Local rank','Lokaler Rang')+' #'+st.rank+'</p><p>'+(st.wins?'✦ '+t('Première victoire','First victory','Erster Sieg'):t('Votre première carte vous attend.','Your first card awaits.','Deine erste Karte wartet.'))+' · '+boosters+'</p>'+playLink+(got.length?' '+btn('shop',t('Finitions','Finishes','Stile'),(fav||got[0]).id):'')+(lang==='fr'?'　<a href="/fr/profil">Compte</a>　<a href="/fr/classement">Classement</a>':'')+'</div><div class="panel"><div class="over">'+(fav?'★ '+t('Favorite','Favorite','Favorit'):t('Collection','Collection','Sammlung'))+'</div><br><div class="book-row">'+(got.length?card(fav||got[0],(fav||got[0]).finish||'original',true):boosters)+'</div></div></div>';
 }else{
 const missions=[[t('Première victoire','First win','Erster Sieg'),st.wins,1,'20 XP · 10 ◈'],[t('Victoire du jour','Daily win','Tagessieg'),st.today,1,'10 XP · 2 ◈'],[t('Jours cette semaine','Days this week','Tage dieser Woche'),st.week,3,'30 XP · 5 ◈'],[t('Ennemis vaincus','Enemies defeated','Besiegte Gegner'),cards.filter(c=>c.wins).length,125,'100 XP'],[t('Jours actifs','Active days','Aktive Tage'),st.days%30,30,'100 XP']];
 const remaining=new Date(s.day+'T00:00:00Z');remaining.setUTCDate(remaining.getUTCDate()+1);
 area.innerHTML='<h1>'+tabs[3]+'</h1><p>'+t('La première victoire remplace le gain du jour. Renouvellement à minuit UTC et le lundi.','First win replaces the daily reward. Resets at midnight UTC and on Monday.','Der erste Sieg ersetzt den Tagesbonus. Neustart um Mitternacht UTC und montags.')+'</p><div class="tiles">'+missions.map(([n,v,m,r])=>'<div class="panel"><h3>'+n+'</h3>'+Math.min(v,m)+' / '+m+(v>=m?' ✓':'')+meter(v,m)+'<b>'+r+'</b></div>').join('')+'</div><br><div class="panel"><h3>'+t('Maîtrise des ennemis','Enemy mastery','Gegnerbeherrschung')+'</h3><p>'+t('Victoires par ennemi','Wins per enemy','Siege pro Gegner')+' · 1 / 3 / 5 / 10 / 25 / 50 · +15 XP '+t('dès le 3e combat gagné à chaque palier','per milestone from 3 wins','pro Stufe ab 3 Siegen')+'</p>'+cards.filter(c=>c.wins).map(c=>'<div class="flex space"><b>'+esc(c.title)+'</b><span>'+c.wins+' / '+([3,5,10,25,50].find(n=>n>c.wins)||50)+'</span></div>'+meter(c.wins,[3,5,10,25,50].find(n=>n>c.wins)||50)).join('')+'</div><br><small>'+t('Prochain jour','Next day','Nächster Tag')+' · '+remaining.toISOString().slice(0,10)+' 00:00 UTC</small>';
 }
}
app.innerHTML=(tab===4?'':'<nav class="book-tabs">'+(s.missions?[0,2,3]:[0,2]).map(i=>btn('nav',tabs[i],i)).join('')+'</nav>')+'<div aria-live="polite" id="note"></div><div id="area"></div><dialog></dialog>';
app.addEventListener('click',e=>{
 const b=e.target.closest('button');if(!b||b.disabled)return;
 const {act:a,id:i}=b.dataset,c=cards.find(x=>x.id===+i);
 if(a==='close')return $('dialog').close();
 if(a==='card')return view(c);
 if(a==='shop'||(a==='nav'&&+i===4)){location.href='?tab=4&item='+(c?.id||selected);return}
 if(a==='nav'){tab=+i;$('#note').innerHTML='';history.replaceState(null,'','?tab='+tab);render();return}
 if(a==='buy')return modal('<h2>'+esc(cards.find(x=>x.id===selected).title)+' · '+names[finish.indexOf(i)]+'</h2><p>'+s.prices[i]+' Darks　 /　'+s.balance+' → '+(s.balance-s.prices[i])+'</p>'+btn('confirm',t('Confirmer','Confirm','Bestätigen'),i,'primary'));
 if(['equip','confirm'].includes(a))post(a==='equip'?'equip':'buy',selected,i);
 if(a==='favorite')post(a,+i);
});
render();
if(s.notice){
 const n=s.notice,c=cards.find(x=>x.id===n.enemy);
 const result={buy:t('Finition acquise','Finish acquired','Veredelung erworben'),equip:t('Équipement enregistré','Equipped','Ausgerüstet'),favorite:'★ '+t('Favorite enregistrée','Favorite saved','Favorit gespeichert'),refused:t('Action refusée ou déjà traitée.','Refused or already processed.','Abgelehnt oder bereits bearbeitet.')};
 $('#note').innerHTML='<div class="notice">'+result[n.action]+(c?' · '+esc(c.title):'')+'</div>';
}
if(!demo&&q.has('enemy')&&cards.some(c=>c.id===selected))view(cards.find(c=>c.id===selected));

})();
