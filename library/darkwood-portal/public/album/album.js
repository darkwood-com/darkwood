(()=>{
'use strict';
const app=document.querySelector('#app'),lang=document.documentElement.lang;
const t=(fr,en,de)=>({fr,en,de})[lang]||fr;
const s=JSON.parse(app.dataset.state);
const esc=v=>String(v).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
const groups=Object.groupBy(s.cards,c=>c.id);
const variants=c=>groups[c.id],owned=c=>variants(c).filter(v=>v.acquired);
const cards=s.cards.filter(c=>c.tier===0).map(c=>owned(c).reduce((best,v)=>!best||v.tier>best.tier?v:best,null)||c);
const st=s.stats,got=s.cards.filter(c=>c.acquired),fav=got.find(c=>c.favorite),level=s.levels.filter(x=>x<=st.xp).length;
const rarity=t(['Commune','Peu commune','Rare','Épique','Légendaire','Mythique'],['Common','Uncommon','Rare','Epic','Legendary','Mythic'],['Gewöhnlich','Ungewöhnlich','Selten','Episch','Legendär','Mythisch']);
const tabs=t(['Profil',null,'Collection','Missions','Boutique'],['Profile',null,'Collection','Missions','Shop'],['Profil',null,'Sammlung','Missionen','Shop']);
const colors=['#d0d5d6','#89dc95','#8cc3ff','#d0a6ff','#ffbf6b','#ff9595'],marks=['◇','♧','◆','✧','♛','✵'];
const $=q=>app.querySelector(q),q=new URLSearchParams(location.search);
let tab=Math.min(4,Math.max(0,Number(q.get('tab'))||0)),selected=Number(q.get('item'))||Number(q.get('enemy'))||s.notice?.enemy||fav?.id||got[0]?.id||1;
const title=t('Le grimoire','The grimoire','Das Grimoire'),master=t(['Découvert','Apprenti','Confirmé','Expert','Maître','Légende'],['Discovered','Apprentice','Skilled','Expert','Master','Legend'],['Entdeckt','Lehrling','Geübt','Experte','Meister','Legende']);
const own=t('Possédée','Owned','Im Besitz'),locked=t('À débloquer','Locked','Gesperrt'),details=t('Fiche','Details','Details'),num=n=>String(n).padStart(3,'0');
const opt=(values,labels,id,aria)=>'<select class="form-select" id="'+id+'" aria-label="'+aria+'">'+values.map((v,i)=>'<option value="'+v+'">'+esc(labels[i])+'</option>').join('')+'</select>';
const btn=(a,txt,id='',cls='',disabled=false)=>'<button type="button" class="btn '+(cls==='primary'?'btn-primary':'btn-outline-secondary')+'" data-act="'+a+'" data-id="'+id+'" '+(disabled?'disabled':'')+'>'+txt+'</button>';
const meter=(v,m)=>'<div class="meter" role="progressbar" aria-label="'+t('Progression','Progress','Fortschritt')+'" aria-valuenow="'+Math.min(v,m)+'" aria-valuemin="0" aria-valuemax="'+m+'"><div style="width:'+Math.min(100,v/m*100)+'%"></div></div>';
const info=(a,b)=>'<div class="stat"><small>'+a+'</small><b>'+b+'</b></div>';
function card(c,open=!!c.acquired,button=true){
 const tag=button?'button':'div',uri='/media/enemies/'+encodeURIComponent(c.image_name);
 const tier=open?' data-tier="'+c.tier+'" style="--tier:'+colors[c.tier]+'"':'';
 const label=open?'<span class="rar">'+marks[c.tier]+' '+rarity[c.tier]+'</span>':'';
 return '<'+tag+tier+' class="book-card'+(open?'':' lock')+'" '+(button?'data-act="card" data-id="'+c.card_id+'"':'')+'><span class="flex space">'+label+'<span class="meta">'+(c.favorite?'★ ':'')+'№ '+num(c.position)+'</span></span><span class="art">'+(s.art?'<img loading="lazy" decoding="async" alt="" src="'+uri+'">':'✦')+'</span><span class="name">'+esc(c.title)+'</span><span class="numbers"><span>♥ '+c.life+'</span><span>⚔ '+c.damagemin+'–'+c.damagemax+'</span><span>⛨ '+c.armor+'</span></span><span class="end">'+(button?owned(c).length+' / 6 · '+(open?own:locked):(open?c.xp+' XP':locked))+'</span></'+tag+'>';
}
function post(action,enemy,tier){
 const form=document.querySelector('#command');for(const [name,value] of Object.entries({action,enemy,tier,tab})){const el=document.createElement('input');el.name=name;el.value=value;form.append(el)}form.submit();
}
function modal(html){
 const dlg=$('dialog');dlg.innerHTML='<div class="flex space"><span class="over">Darkwood　 /　 I</span>'+btn('close','×')+'</div><br>'+html;
 dlg.querySelector('button').ariaLabel=t('Fermer','Close','Schließen');if(!dlg.open)dlg.showModal();
}
const playLink='<a class="btn btn-primary" href="'+esc(app.dataset.play||'')+'">'+t('Jouer','Play','Spielen')+' →</a>';
const boosters='<a href="/'+lang+'/darks?shop=1#packs">Boosters →</a>';
function view(c){
 selected=c.id;
 const can=c.acquired,stars=[1,3,5,10,25,50].filter(n=>n<=c.wins).length;
 modal('<div class="book-row">'+card(c,can,false)+'<div><div class="over">'+details+' · '+num(c.position)+'</div><h2>'+esc(c.title)+'</h2><p>'+t('Rang','Rank','Rang')+' '+c.position+' / '+cards.length+' · '+c.xp+' XP · '+c.gold+' '+t('or','gold','Gold')+'</p><p>'+t('Vie · attaque · armure','Health · attack · armor','Leben · Angriff · Rüstung')+'<br>'+c.life+'　/　'+c.damagemin+'–'+c.damagemax+'　/　'+c.armor+'<br>HitLuck　'+c.hitluck+'</p>'+
 (c.acquired?'<p>'+c.acquired+' · '+c.wins+' '+(c.wins===1?t('victoire','win','Sieg'):t('victoires','wins','Siege'))+'<br>'+'★'.repeat(stars)+' '+(stars?master[stars-1]:c.origin)+'</p>':'<p>'+(c.tier?'Boosters':t('À obtenir dans Jouer en vainquant cet ennemi, ou dans un booster.','Defeat this enemy in Play or open a pack.','Besiege diesen Gegner im Spiel oder öffne ein Pack.'))+' '+boosters+'</p>')+
 (can?'<div class="flex">'+btn('favorite',c.favorite?'★ '+t('Favorite','Favorite','Favorit'):'☆ '+t('Choisir comme favorite','Set favorite','Als Favorit wählen'),c.card_id,'',!!c.favorite)+'</div>':c.tier?boosters:playLink)+'</div></div><div class="variants">'+variants(c).map(v=>'<button type="button" class="btn btn-outline-secondary" data-act="card" data-id="'+v.card_id+'" aria-pressed="'+(v.tier===c.tier)+'">'+marks[v.tier]+' '+rarity[v.tier]+' · '+(v.acquired?own:locked)+(v.favorite?' ★':'')+'</button>').join('')+'</div>');
 $('dialog [aria-pressed=true]').focus({preventScroll:true});
}
function album(){
 $('#area').innerHTML='<div class="over">'+t('Bestiaire　 /　 Édition I','Bestiary　 /　 Edition I','Bestiarium　 /　 Edition I')+'</div><div class="flex space"><h1>'+title+'</h1><b id="total"></b></div>'+
 meter(got.length,s.cards.length)+'<p>'+t('Ennemis découverts','Discovered enemies','Entdeckte Gegner')+' · '+cards.filter(c=>c.acquired).length+' / '+cards.length+'</p><div class="variants">'+rarity.map((r,i)=>'<span>'+marks[i]+' '+r+' · '+got.filter(c=>c.tier===i).length+' / '+cards.length+'</span>').join('')+'</div>'+
 '<div class="tools"><input class="form-control" type="search" id="search" aria-label="'+t('Recherche','Search','Suche')+'" placeholder="'+t('Nom ou numéro…','Name or number…','Name oder Nummer…')+'">'+
 opt(['all',0,1,2,3,4,5],[t('Toutes les raretés','All rarities','Alle Seltenheiten'),...rarity],'rar','Rarity')+
 opt(['asc','desc','name','recent'],t(['Rang ↑','Rang ↓','Nom','Acquisition récente'],['Rank ↑','Rank ↓','Name','Recent'],['Rang ↑','Rang ↓','Name','Zuletzt erhalten']),'sort','Sort')+
 opt(['all','got','missing','favorite','complete','partial'],[t('Toutes','All','Alle'),own,locked,'★',t('Complète','Complete','Vollständig'),t('Incomplète','Incomplete','Unvollständig')],'owned','Collection')+'</div><div class="grid" id="cards"></div>';
 const update=()=>{
 const mode=$('#owned').value,tier=$('#rar').value;
 const recent=c=>owned(c).map(v=>v.acquired).sort().at(-1)||'';
 let rows=cards.map(c=>tier!=='all'?variants(c)[+tier]:mode==='favorite'?variants(c).find(v=>v.favorite)||c:c)
 .filter(c=>(c.title.toLowerCase().includes($('#search').value.toLowerCase())||num(c.position).includes($('#search').value))&&
 ({all:true,got:c.acquired,missing:tier==='all'?owned(c).length<6:!c.acquired,favorite:c.favorite,complete:owned(c).length===6,partial:owned(c).length<6})[mode]);
 if($('#sort').value==='recent')rows.sort((a,b)=>recent(b).localeCompare(recent(a)));
 if($('#sort').value==='desc')rows.reverse();if($('#sort').value==='name')rows.sort((a,b)=>a.title.localeCompare(b.title));
 $('#total').textContent=got.length+' / '+s.cards.length+'　·　'+(100*got.length/s.cards.length).toFixed(1)+' %';
 $('#cards').innerHTML=rows.map(c=>card(c)).join('')||'<p>'+t('Aucun résultat','No results','Keine Treffer')+'</p>';
 };$('.tools').oninput=update;update();
}
function render(){
 if((tab===3&&!s.missions)||![0,2,3].includes(tab))tab=0;
 document.querySelectorAll('a[hreflang][href*="/album"]').forEach(link=>{
  const url=new URL(link.href);
  url.searchParams.set('tab',tab);
  link.href=url.href;
 });
 if($('dialog').open)$('dialog').close();
 app.querySelectorAll('nav button').forEach(b=>b.setAttribute('aria-pressed',+b.dataset.id===tab));
 const area=$('#area');
 if(tab===2)return album();
 if(tab===0){
 const rank=t(['Étincelle','Explorateur','Apprenti','Stratège','Gardien','Architecte','Oracle','Maître','Légende','Éternel'],['Spark','Explorer','Apprentice','Strategist','Guardian','Architect','Oracle','Master','Legend','Eternal'],['Funke','Entdecker','Lehrling','Stratege','Wächter','Architekt','Orakel','Meister','Legende','Ewig'])[level-1];
 area.innerHTML='<div class="hero"><div class="panel">'+(fav&&s.art?'<img class="avatar" alt="" src="/media/enemies/'+encodeURIComponent(fav.image_name)+'">':'')+'<div class="over">✦ '+rank+'　 /　'+t('Niveau','Level','Stufe')+' '+level+'</div><h1>'+esc(app.dataset.name)+'</h1><b>'+st.xp+' / '+(s.levels[level]||'∞')+' XP</b>'+meter(st.xp,s.levels[level]||st.xp)+'<div class="flex">'+info(t('Victoires','Wins','Siege'),st.wins)+info(t('Cartes','Cards','Karten'),got.length+'/'+s.cards.length)+info(t('Collection','Collection','Sammlung'),(got.length*100/s.cards.length).toFixed(1)+' %')+'</div><br><p>RPG · '+st.rpg+' XP　 /　'+t('Rang local','Local rank','Lokaler Rang')+' #'+st.rank+'</p><p>'+(st.wins?'✦ '+t('Première victoire','First victory','Erster Sieg'):t('Votre première carte vous attend.','Your first card awaits.','Deine erste Karte wartet.'))+' · '+boosters+'</p>'+playLink+(lang==='fr'?'　<a href="/fr/profil">Compte</a>　<a href="/fr/classement">Classement</a>':'')+'</div><div class="panel"><div class="over">'+(fav?'★ '+t('Favorite','Favorite','Favorit'):t('Collection','Collection','Sammlung'))+'</div><br><div class="book-row">'+(got.length?card(fav||got[0]):boosters)+'</div></div></div>';
 }else{
 const missions=[[t('Première victoire','First win','Erster Sieg'),st.wins,1,'20 XP · 10 ◈'],[t('Victoire du jour','Daily win','Tagessieg'),st.today,1,'10 XP · 2 ◈'],[t('Jours cette semaine','Days this week','Tage dieser Woche'),st.week,3,'30 XP · 5 ◈'],[t('Ennemis vaincus','Enemies defeated','Besiegte Gegner'),cards.filter(c=>c.wins).length,125,'100 XP'],[t('Jours actifs','Active days','Aktive Tage'),st.days%30,30,'100 XP']];
 const remaining=new Date(s.day+'T00:00:00Z');remaining.setUTCDate(remaining.getUTCDate()+1);
 area.innerHTML='<h1>'+tabs[3]+'</h1><p>'+t('La première victoire remplace le gain du jour. Renouvellement à minuit UTC et le lundi.','First win replaces the daily reward. Resets at midnight UTC and on Monday.','Der erste Sieg ersetzt den Tagesbonus. Neustart um Mitternacht UTC und montags.')+'</p><div class="tiles">'+missions.map(([n,v,m,r])=>'<div class="panel"><h3>'+n+'</h3>'+Math.min(v,m)+' / '+m+(v>=m?' ✓':'')+meter(v,m)+'<b>'+r+'</b></div>').join('')+'</div><br><div class="panel"><h3>'+t('Maîtrise des ennemis','Enemy mastery','Gegnerbeherrschung')+'</h3><p>'+t('Victoires par ennemi','Wins per enemy','Siege pro Gegner')+' · 1 / 3 / 5 / 10 / 25 / 50 · +15 XP '+t('dès le 3e combat gagné à chaque palier','per milestone from 3 wins','pro Stufe ab 3 Siegen')+'</p>'+cards.filter(c=>c.wins).map(c=>'<div class="flex space"><b>'+esc(c.title)+'</b><span>'+c.wins+' / '+([3,5,10,25,50].find(n=>n>c.wins)||50)+'</span></div>'+meter(c.wins,[3,5,10,25,50].find(n=>n>c.wins)||50)).join('')+'</div><br><small>'+t('Prochain jour','Next day','Nächster Tag')+' · '+remaining.toISOString().slice(0,10)+' 00:00 UTC</small>';
 }
}
app.innerHTML=('<nav class="book-tabs">'+(s.missions?[0,2,3]:[0,2]).map(i=>btn('nav',tabs[i],i)).join('')+'</nav>')+'<div aria-live="polite" id="note"></div><div id="area"></div><dialog></dialog>';
app.addEventListener('click',e=>{
 const b=e.target.closest('button');if(!b||b.disabled)return;
 const {act:a,id:i}=b.dataset,c=s.cards.find(x=>x.card_id===+i);
 if(a==='close')return $('dialog').close();
 if(a==='card'){view(c);return}
 if(a==='nav'){tab=+i;$('#note').innerHTML='';history.replaceState(null,'','?tab='+tab);render();return}
 if(a==='favorite')post(a,c.id,c.tier);
});
render();
if(s.notice){
 const n=s.notice,c=cards.find(x=>x.id===n.enemy);
 const result={favorite:'★ '+t('Favorite enregistrée','Favorite saved','Favorit gespeichert'),refused:t('Action refusée ou déjà traitée.','Refused or already processed.','Abgelehnt oder bereits bearbeitet.')};
 $('#note').innerHTML='<div class="notice">'+result[n.action]+(c?' · '+esc(c.title):'')+'</div>';
}
if(q.has('enemy')&&cards.some(c=>c.id===selected))view(cards.find(c=>c.id===selected));
})();
