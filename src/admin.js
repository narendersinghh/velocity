/* The dashboard: navigation, switches, options, modes and the media library. Analysis and health check are in check.js. */
(function(){
'use strict';
const D=window.VELOCITY,$=(s,r)=>(r||document).querySelector(s),$$=(s,r)=>[...(r||document).querySelectorAll(s)];
const V=window.VelocityApp=Object.assign({busy:false,report:D.result},D,{on:Object.assign({},D.on),$,$$});
const wait=V.wait=ms=>new Promise(r=>setTimeout(r,ms));
const many=V.many=(n,one,more)=>n+' '+(n===1?one:more||one+'s');
const kb=V.kb=n=>n>=1073741824?(n/1073741824).toFixed(1)+' GB':n>=1048576?(n/1048576).toFixed(1)+' MB':Math.max(1,Math.round(n/1024))+' KB';
const sec=V.sec=ms=>ms>=1000?(ms/1000).toFixed(1)+' s':Math.round(ms/10)*10+' ms';
const when=V.when=t=>new Date(t*1000).toLocaleString([],{dateStyle:'medium',timeStyle:'short'});
const el=V.el=(t,c,...x)=>{const e=document.createElement(t);if(c)e.className=c;x.forEach(y=>y!==undefined&&y!==null&&e.append(y));return e;};
const button=V.button=(text,cls,fn)=>{const b=el('button',cls||'vl-btn vl-line2',text);b.type='button';b.addEventListener('click',fn);return b;};
const row=k=>$('.vl-row[data-f="'+k+'"]');
const label=V.label=k=>{const r=row(k);return r?$('label',r).textContent:k;};

const api=V.api=async(path,data)=>{
	const r=await fetch(D.api+path,{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':D.nonce},body:JSON.stringify(data||{})});
	const j=await r.json().catch(()=>null);
	if(!r.ok||!j)throw new Error(j&&j.message||'The server did not answer correctly ('+r.status+').');
	return j;};

let toastTimer;
const toast=V.toast=(x,bad)=>{
	const t=$('#vl-toast');
	t.textContent=x;
	t.className='vl-toast is-on'+(bad?' is-bad':'');
	clearTimeout(toastTimer);
	toastTimer=setTimeout(()=>t.classList.remove('is-on'),bad?9000:4000);};

/* ---------- Navigation ---------- */
const views=$$('[data-view]').map(s=>s.dataset.view);
let view='overview';
function go(v,feature){
	if(!views.includes(v))v='overview';
	view=v;
	$('#vl-find').value='';
	$('#vl-none').hidden=true;
	$$('.vl-row[hidden]').forEach(r=>{r.hidden=false;});
	$$('[data-view]').forEach(s=>{s.hidden=s.dataset.view!==v;});
	$$('.vl-nav a').forEach(a=>{
		const now=a.dataset.go===v;
		if(now){a.setAttribute('aria-current','page');a.parentNode.parentNode.scrollTo({left:a.offsetLeft-40});}
		else a.removeAttribute('aria-current');});
	if(location.hash.slice(1)!==v)history.replaceState(null,'','#'+v);
	if(v==='health'&&!V.drawHealth&&V.draw)V.load().catch(()=>{});
	if(!feature)return;
	const r=feature==='webp-library'?$('#vl-webp'):row(feature);
	if(feature!=='webp-library')open(r,true);
	r.scrollIntoView({block:'center'});
	r.classList.add('is-found');
	setTimeout(()=>r.classList.remove('is-found'),1800);}
V.go=go;
V.show=k=>go(row(k).closest('[data-view]').dataset.view,k);
document.addEventListener('click',e=>{
	const a=e.target.closest('[data-go]');
	if(!a)return;
	e.preventDefault();
	go(a.dataset.go);
	if($('#velocity').getBoundingClientRect().top<-200)$('.vl-body').scrollIntoView();});
addEventListener('hashchange',()=>go(location.hash.slice(1)));

$('#vl-find').addEventListener('input',e=>{
	const q=e.target.value.trim().toLowerCase();
	if(!q){go(view);return;}
	let n=0;
	$$('[data-view]').forEach(s=>{
		let any=0;
		$$('.vl-row[data-f]',s).forEach(r=>{
			const hit=(r.textContent+' '+$$('textarea',r).map(t=>t.value).join(' ')).toLowerCase().includes(q);
			r.hidden=!hit;
			any+=hit;});
		s.hidden=!any;
		n+=any;});
	$$('.vl-nav a').forEach(a=>a.removeAttribute('aria-current'));
	$('#vl-none').hidden=!!n;});

function open(r,yes){
	const b=$('[data-open]',r),p=$('.vl-panel',r);
	if(b.hidden)return;
	if(r.dataset.f==='webp'){$('#vl-webp').scrollIntoView({behavior:'smooth',block:'start'});return;}
	p.hidden=!yes;
	b.setAttribute('aria-expanded',yes);
	b.classList.toggle('is-open',yes);}
document.addEventListener('click',e=>{const b=e.target.closest('[data-open]');if(b)open(b.closest('.vl-row'),b.getAttribute('aria-expanded')!=='true');});

/* ---------- What is on ---------- */
const problem=k=>!!(V.report&&V.report.features[k]&&V.report.features[k].risk==='problem')||!!(V.health&&V.health.issues.some(x=>x.level==='problem'&&x.feature===k&&x.fixed!==2&&!x.fix));
const needed=()=>V.report&&V.report.features.mobile_cache&&V.report.features.mobile_cache.level==='high'?['mobile_cache']:[];
const setOf=k=>k==='custom'?V.custom.filter(f=>!V.blocked[f]):V.modes[k].filter(f=>!V.blocked[f]&&!problem(f)).concat(needed().filter(f=>!V.blocked[f]));
const key=l=>l.slice().sort().join();
function mode(){
	const now=Object.keys(V.on);
	if(!now.length)return '';
	return V.mode!=='custom'&&Object.keys(V.modes).find(k=>k!=='custom'&&key(setOf(k))===key(now))||'custom';}
V.current=mode;

function saved(k){
	let ms=0;
	const set=setOf(k);
	for(const f of set){
		const r=V.report.features[f];
		if(!r||(f==='minify_css'&&set.includes('unused_css'))||(f==='minify_js'&&set.includes('defer_js')))continue;
		ms+=r.ms;}
	return ms;}

const LEVEL={high:'High benefit',medium:'Medium benefit',low:'Small benefit',none:'No benefit here'},RISK={safe:'Safe',care:'Check after enabling',problem:'Problem found'};
const chip=V.chip=(kind,text)=>el('span','vl-chip is-'+kind,text);
function chips(k){
	const r=V.report&&V.report.features[k],c=[];
	if(V.blocked[k])c.push(chip('low','Not available'));
	if(!r)return c;
	if(!V.blocked[k])c.push(chip(r.level,LEVEL[r.level]));
	if(r.level!=='none'||r.risk==='problem')c.push(chip(r.risk,RISK[r.risk]));
	if(r.gain)c.push(el('span','vl-gain',r.gain));
	return c;}

function changes(k){
	const o=V.opt[k],d=V.defaults[k];
	return o?Object.keys(d).filter(x=>x!=='urls'&&String(o[x])!==String(d[x])).length:0;}

function drawRow(r){
	const k=r.dataset.f,i=$('input[role=switch]',r),x=V.report&&V.report.features[k],b=$('[data-open]',r),n=$('.vl-note',r),f=$('.vl-facts',r),c=changes(k);
	i.checked=!!V.on[k];
	i.disabled=!!V.blocked[k]&&!V.on[k];
	r.classList.toggle('is-on',!!V.on[k]);
	$('.vl-chips',r).replaceChildren(...chips(k));
	b.hidden=!V.opt[k]&&!(x&&(x.facts.length||x.riskText));
	b.textContent=k==='webp'?'Settings below':V.opt[k]?'Options'+(c?' ('+c+' changed)':''):'Details';
	const reset=$('[data-reset]',r);
	if(reset)reset.hidden=!c;
	const list=x&&x.level!=='none'?x.facts:[];
	f.replaceChildren(...(x&&x.riskText&&x.risk!=='problem'&&x.level!=='none'?[el('p','',x.riskText)]:[]),...(list.length?[el('ul','',...list.map(y=>el('li','',y)))]:[]));
	n.replaceChildren();
	if(V.blocked[k])n.append(el('p','',V.blocked[k]));
	if(V.blocked[k]&&k==='browser_cache'&&V.nginx)n.append(el('details','',el('summary','','Rules for Nginx'),el('pre','',V.nginx)));
	if(x&&x.risk==='problem'&&x.riskText)n.append(el('p','',x.riskText));
	n.hidden=!n.childNodes.length;
	n.classList.toggle('is-bad',!!x&&x.risk==='problem');}

function draw(){
	const now=mode(),count=Object.keys(V.on).length;
	$$('.vl-mode').forEach(b=>{
		const k=b.dataset.mode,n=k==='custom'?(now===k?count:V.custom.length):setOf(k).length,ms=V.report&&k!=='custom'?saved(k):0;
		b.setAttribute('aria-pressed',now===k);
		$('.vl-tag',b).hidden=!V.report||V.report.suggest!==k;
		$('em',b).textContent=k==='custom'?(now===k?many(n,'feature')+' · Change':n?many(n,'feature')+' saved':'Choose features'):many(n,'feature')+(ms>=50?' · about '+sec(ms)+' faster':'');});
	$$('.vl-row[data-f]').forEach(drawRow);
	$$('.vl-nav a').forEach(a=>{
		const rows=$$('[data-view="'+a.dataset.go+'"] .vl-row[data-f]'),b=$('b',a);
		b.textContent=rows.length?rows.filter(r=>V.on[r.dataset.f]).length+'/'+rows.length:'';
		if(rows.length)b.setAttribute('aria-label',b.textContent.replace('/',' of ')+' on');});
	$('#vl-state').textContent=(count?many(count,'feature')+' on'+(now?' · '+$('.vl-mode[data-mode='+now+'] b').textContent+' mode':'')+'. ':'Nothing is switched on yet. ');
	$('#vl-warn').replaceChildren(...(V.report?V.report.warn:[]).map(x=>el('p','vl-alert',x)));
	$('#vl-top').replaceChildren(...(V.report&&V.report.top.length?V.report.top.map(x=>el('div','',el('dt','',x[0]),el('dd','',x[1]))):[]));
	$('#vl-top').hidden=!V.report||!V.report.top.length;
	$('#vl-speed').textContent=V.report?'Last analysis '+when(V.report.time)+'. Every feature shows what it is worth on your site.':'Not measured yet. Opens your pages, measures them and tests what every feature is worth here. It takes about a minute and changes nothing.';
	next();
	brief();
	if(V.drawHealth)V.drawHealth();}
V.draw=draw;

/* The features that would help most and are still off. */
function next(){
	const n=$('#vl-next'),F=V.report?V.report.features:{},w={high:2,medium:1};
	const l=Object.keys(F).filter(k=>!V.on[k]&&!V.blocked[k]&&w[F[k].level]&&F[k].risk!=='problem'&&!problem(k)&&row(k)).sort((a,b)=>w[F[b].level]-w[F[a].level]||F[b].ms-F[a].ms).slice(0,4);
	n.hidden=!l.length;
	if(l.length)n.replaceChildren(el('h2','','What would help most now'),el('ul','vl-list',...l.map(k=>{
		const s=el('button','vl-link vl-strong',label(k));
		s.type='button';
		s.addEventListener('click',()=>V.show(k));
		return el('li','vl-row',el('div','vl-line',el('div','',s,el('div','vl-chips',...chips(k))),button('Turn on','',()=>{V.on[k]=1;store(label(k)+' is on.');})));})));}

function brief(){
	const h=V.health,b=$('#vl-brief'),left=h?h.issues.filter(x=>x.level==='problem'&&!x.fixed).length:0,fixed=h?h.issues.filter(x=>x.fixed).length:0,open=V.problems.filter(x=>x.by!=='site'&&!x.fixed).length;
	b.replaceChildren(h?chip(left?'problem':h.rows.length?'safe':'care',left?many(left,'problem')+' found':!h.rows.length?'Could not run':fixed?'Fixed automatically':'No problems found'):chip('low','Not checked yet'),
		el('p','vl-sub',h?'Last run '+when(h.time)+'. '+(open?many(open,'recorded problem')+' to look at.':'No open problems recorded.'):'Compares your pages with and without Velocity and shows pictures of anything that changed. It also runs after you change features.'));
	$('#vl-see').hidden=!h;}

/* ---------- Saving ---------- */
let queue=Promise.resolve();
const NOTESTED=['page_cache','warm','browser_cache','mobile_cache','webp','heartbeat','watch'];
V.active=()=>Object.keys(V.on).filter(k=>!NOTESTED.includes(k));
let tested=V.active();
V.tested=()=>{tested=V.active();};
const save=V.save=(data,done)=>queue=queue.then(async()=>{
	try{
		const r=await api('save',data);
		if(data.on){
			V.on=r.on;V.mode=r.mode;V.custom=r.custom;
			if(V.active().some(k=>!tested.includes(k)))soon();
			tested=V.active();}
		V.opt=r.opt;
		fill();
		draw();
		const m=Object.values(r.messages);
		if(m.length)toast(m.join(' '),true);else if(done)toast(done);}
	catch(e){fill();draw();toast('Not saved. '+e.message,true);}});
function store(text,m){
	if(m!==undefined)V.mode=m;
	else{V.mode='';if(mode()==='custom')V.mode='custom';}
	if(V.mode==='custom')V.custom=Object.keys(V.on);
	draw();
	return save({on:V.on,mode:V.mode||mode()},text);}
V.store=store;

/* Puts stored values into the fields, except the one somebody is typing in. */
function fill(){
	$$('[data-o]').forEach(i=>{
		if(i===document.activeElement&&i.tagName==='TEXTAREA')return;
		const [f,k]=i.dataset.o.split('.'),v=V.opt[f][k],u=$('[data-unit]',i.parentNode);
		if(i.type==='checkbox')i.checked=!!v;
		else if(u){
			// Twenty-four hours are shown as one day, unless the owner prefers hours.
			if(v%24)u.value='1';
			i.value=v/u.value;}
		else i.value=v;
		if(i.type==='range')$('output',i.parentNode).textContent=v+'%';});}

document.addEventListener('input',e=>{if(e.target.type==='range')$('output',e.target.parentNode).textContent=e.target.value+'%';});
document.addEventListener('change',e=>{
	const t=e.target;
	if(t.matches('input[role=switch]')){
		const k=t.closest('.vl-row').dataset.f;
		if(t.checked)V.on[k]=1;else delete V.on[k];
		store(label(k)+(t.checked?' is on.':' is off.'));
		return;}
	const i=t.matches('[data-unit]')?$('[data-o]',t.parentNode):t;
	if(i.dataset.o){
		const [f,k]=i.dataset.o.split('.'),u=$('[data-unit]',i.parentNode);
		if(i.type==='number'&&(i.value===''||!i.checkValidity()&&i.validity.badInput)){fill();return;}
		const v=i.type==='checkbox'?i.checked:u?i.value*u.value:i.type==='number'||i.type==='range'?+i.value:i.value;
		save({opt:{[f]:{[k]:v}}},'Saved.').then(()=>{
			if(f==='webp')recount();
			if(V.on[f]&&!NOTESTED.includes(f))soon();});}
	else if(i.dataset.s){
		const v=i.type==='checkbox'?i.checked:i.value;
		if(i.dataset.s==='autofix')V.autofix=v;
		if(i.dataset.s==='share')$$('.vl-ask').forEach(x=>x.remove());
		save({[i.dataset.s]:v},'Saved.');}
	else if(i.name==='vl-urls')save({opt:{webp:{urls:i.value}}}).then(recount);
	else if(i.closest('#vl-pick'))tally();});
document.addEventListener('click',e=>{
	const b=e.target.closest('[data-reset]');
	if(b)save({opt:{[b.closest('.vl-row').dataset.f]:null}},'The recommended values are back.');});
$('#vl-purge').addEventListener('click',async()=>{try{await api('purge');toast('Cache cleared.');}catch(e){toast(e.message,true);}});

/* ---------- Modes ---------- */
$$('.vl-mode').forEach(b=>b.addEventListener('click',()=>{
	const k=b.dataset.mode;
	if(k==='custom'){pick();return;}
	const left=V.modes[k].filter(problem).map(label);
	V.on={};
	setOf(k).forEach(f=>V.on[f]=1);
	store($('b',b).textContent+' mode is on.'+(left.length?' Left off because a check found a problem: '+left.join(', ')+'.':''),k);}));

const boxes=()=>$$('#vl-pick input[type=checkbox]');
const tally=()=>{const n=boxes().filter(i=>i.checked).length;$('#vl-count').textContent=many(n,'feature')+' selected';};
function pick(){
	// Starts from the last own selection, or from what is on now.
	const l=mode()==='custom'||!V.custom.length?Object.keys(V.on):V.custom;
	boxes().forEach(i=>{i.checked=l.includes(i.value);$('.vl-chips',i.parentNode).replaceChildren(...chips(i.value));});
	tally();
	$('#vl-pick').returnValue='';
	$('#vl-pick').showModal();
	$('.vl-choices').scrollTop=0;}
$$('[data-fill]').forEach(b=>b.addEventListener('click',()=>{
	const how=b.dataset.fill,F=V.report?V.report.features:null;
	boxes().forEach(i=>{const k=i.value;i.checked=!i.disabled&&(how==='all'||how==='best'&&!problem(k)&&(F&&F[k]?F[k].level!=='none':V.modes.balanced.includes(k)));});
	tally();}));
$('#vl-pick').addEventListener('close',e=>{
	if(e.target.returnValue!=='yes')return;
	V.on={};
	boxes().forEach(i=>{if(i.checked)V.on[i.value]=1;});
	store('Your own selection is on.','custom');});
$$('dialog.vl-pick,dialog.vl-zoom').forEach(d=>d.addEventListener('click',e=>{if(e.target===d)d.close();}));

/* ---------- Images in the media library ---------- */
let running=false,stop=false;
function library(){
	const m=V.media,box=$('#vl-lib');
	if(!m||!box)return;
	const s=m.status,o=V.opt.webp,done=s.total-s.pending,less=s.before>s.after?s.before-s.after:0,fact=(a,b)=>el('div','',el('dt','',a),el('dd','',b));
	box.replaceChildren(el('dl','vl-top',fact('Images','' +s.total),fact('Converted',''+s.done),fact('Waiting',''+s.pending),fact('Saved',less?kb(less)+' ('+Math.round(less/s.before*100)+'%)':'–')));
	const c=$('#vl-convert'),n=$('#vl-lib-note'),notes=[];
	c.textContent=running?'Working…':s.pending?'Convert '+many(s.pending,'image'):s.links?'Update the links':'Everything is converted';
	c.disabled=running||!s.pending&&!s.links;
	$('#vl-stop').hidden=!running;
	$('#vl-undo').hidden=running||!s.done&&!s.changed&&!s.skipped;
	$$('[name=vl-urls]').forEach(i=>{i.disabled=running||i.value==='keep'&&s.changed>0;i.checked=i.value===o.urls;});
	if(s.error)notes.push(el('p','vl-alert',s.error));
	if(s.changed&&o.urls==='change')notes.push(el('p','vl-sub','To go back to the old addresses, use Undo first.'));
	if(s.skipped)notes.push(el('p','vl-sub',many(s.skipped,'image')+' stayed as before, because WebP would not be smaller or the file could not be read.'));
	if(o.urls==='keep'&&!m.rules)notes.push(el('details','vl-alert',el('summary','','Your server needs these lines to send the WebP files'),el('p','','Ask your hosting company to add them to the Nginx configuration. Until then visitors get the original images. If that is not possible, choose "Change to the new WebP addresses".'),el('pre','',m.nginx)));
	if(V.mediaNote)notes.push(V.mediaNote);
	n.replaceChildren(...notes);}

/* Other settings mean that other images still have to be converted. */
async function recount(){
	try{V.media.status=await api('media');}catch(e){toast(e.message,true);}
	library();}

async function steps(list,words){
	if(running||V.busy){toast('Something else is still running. Please wait a moment.');return;}
	const p=$('#vl-prog'),bar=$('i',p),txt=$('p',p),bad=[];
	running=V.busy=true;stop=false;V.mediaNote=null;
	library();
	p.hidden=false;
	let ok=false,warning='';
	try{
		for(const [i,a] of list.entries()){
			let cursor='',first=null,fails=0;
			for(;!stop;){
				let r;
				try{r=await api('media',{do:a,cursor});fails=0;}
				// A crash on one image is skipped by the next call.
				catch(e){if(++fails>3)throw e;await wait(1500*fails);continue;}
				V.media.status=r.status;
				cursor=r.cursor;
				warning=r.warning||warning;
				(r.failed||[]).forEach(x=>bad.push(x));
				const s=r.status;
				if(first===null)first=s.pending+(r.worked||0);
				bar.style.width=(a==='convert'&&first?Math.min(100,(first-s.pending)/first*100):Math.min(95,20+i*30))+'%';
				txt.textContent=a==='convert'?'Converting images: '+(s.total-s.pending)+' of '+s.total+'. You can keep working in another tab, but leave this one open.':words[a];
				library();
				if(r.finished){
					if(s.error&&(a==='convert'||s.changed))throw new Error(s.error);
					// Addresses from an earlier choice are put right as well.
					if(a==='convert'&&s.links&&!list.includes('links'))list.push('links');
					break;}}
			if(stop)break;}
		ok=!stop;
		toast(stop?'Paused. You can continue at any time.':warning||(list.includes('undo')?'All images are back to the originals.':'Your images are converted.'),!!warning);}
	catch(e){toast('The conversion stopped. '+e.message+' You can continue at any time.',true);}
	running=V.busy=false;
	p.hidden=true;
	if(bad.length)V.mediaNote=el('details','vl-alert',el('summary','',many(bad.length,'image')+' could not be converted'),el('ul','',...bad.slice(0,50).map(x=>el('li','',x.name+': '+x.why))));
	library();
	return ok;}

/* Asks for one converted image the way a browser does, to see whether the WebP file really arrives. */
async function delivered(){
	const u=V.media.status.sample;
	if(!u)return true;
	try{const r=await fetch(u,{headers:{Accept:'image/webp,image/*'},cache:'no-store'});return /webp/.test(r.headers.get('content-type')||'');}catch(e){return true;}}

if($('#vl-convert')){
	$('#vl-convert').addEventListener('click',async()=>{
		const change=V.opt.webp.urls==='change';
		if(change&&!confirm('Velocity will now convert your images and update every link to them in your database. The original files stay, and you can undo it. Do you have a recent database backup?'))return;
		if(await steps(change?['convert','links']:['convert'],{links:'Updating the links in your content…'})&&!change&&!await delivered()){
			V.mediaNote=el('p','vl-alert','The WebP files are ready, but your server still sends the original images. A CDN or a missing server rule can cause this. Clear the CDN cache, or choose "Change to the new WebP addresses".');
			library();}});
	$('#vl-stop').addEventListener('click',()=>{stop=true;$('#vl-stop').hidden=true;});
	$('#vl-undo').addEventListener('click',()=>{if(confirm('Delete all WebP files made here and go back to the original images'+(V.media.status.changed?' and addresses':'')+'?'))steps(['undo_links','undo'],{undo_links:'Putting the old links back…',undo:'Deleting the WebP files…'});});}
addEventListener('beforeunload',e=>{if(running)e.preventDefault();});

/* ---------- Analysis and health check ---------- */
let loading;
const load=()=>loading=loading||new Promise((ok,no)=>{const s=el('script');s.src=V.check;s.onload=ok;s.onerror=()=>{loading=null;no(new Error('A part of the dashboard could not be loaded. Reload this page.'));};document.head.append(s);}).then(()=>V.drawHealth());
V.load=load;
const run=V.run=async what=>{try{await load();await V[what==='check'?'checkup':what]();}catch(e){toast(e.message,true);}};
$('#vl-see').addEventListener('click',()=>go('health'));
$$('[data-run]').forEach(b=>b.addEventListener('click',()=>run(b.dataset.run)));
$('#vl-clear').addEventListener('click',async()=>{try{V.problems=(await api('clear')).problems;V.health=null;draw();}catch(e){toast(e.message,true);}});

let timer;
/* After a change, wait for more clicks before starting. */
function soon(){
	clearTimeout(timer);
	if(V.halt)V.halt();
	timer=setTimeout(()=>V.busy&&!V.checking?soon():V.active().length&&run('check'),1500);}
V.soon=soon;
V.zoom=(src,alt)=>{const d=$('#vl-zoom'),i=$('img',d);i.src=src;i.alt=alt;d.showModal();};

go(location.hash.slice(1)||'overview');
fill();
draw();
library();
if(V.health||V.problems.length||view==='health')load().catch(()=>{});
// Errors from real visits that nobody has looked at yet are checked as soon as the dashboard opens.
if(V.problems.some(x=>x.type==='js'&&x.by===''&&!x.checked))soon();})();
