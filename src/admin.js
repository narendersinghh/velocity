(function(){
'use strict';
const V=window.VELOCITY,$=(s,r)=>(r||document).querySelector(s),$$=(s,r)=>[...(r||document).querySelectorAll(s)];
let on=Object.assign({},V.on),plan=V.plan,report=V.result,busy=false;
const wait=ms=>new Promise(r=>setTimeout(r,ms));
const median=a=>{a=[...a].sort((x,y)=>x-y);return a.length?a[Math.floor(a.length/2)]:0;};
const kb=n=>n>=1048576?(n/1048576).toFixed(1)+' MB':Math.max(1,Math.round(n/1024))+' KB';
const sec=ms=>ms>=1000?(ms/1000).toFixed(1)+' s':Math.round(ms/10)*10+' ms';
const many=(n,one,more)=>n+' '+(n===1?one:more||one+'s');
/* Slow 4G phone, the same profile Google's speed test uses: 1.6 Mbit/s and 150 ms per round trip. */
const NET=200,TRIP=150;
const el=(t,c,x)=>{const e=document.createElement(t);if(c)e.className=c;if(x!==undefined)e.textContent=x;return e;};

async function api(path,data){
	const r=await fetch(V.api+path,{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':V.nonce},body:JSON.stringify(data||{})});
	const j=await r.json().catch(()=>null);
	if(!r.ok||!j)throw new Error(j&&j.message||'The server did not answer correctly ('+r.status+').');
	return j;}

let toastTimer;
function toast(x,bad){
	const t=$('#vl-toast');
	t.textContent=x;
	t.className='vl-toast is-on'+(bad?' is-bad':'');
	clearTimeout(toastTimer);
	toastTimer=setTimeout(()=>t.classList.remove('is-on'),bad?9000:4000);}

/* ---------- Dashboard ---------- */
const failed=()=>[...new Set((report?Object.keys(report.features).filter(k=>report.features[k].risk==='problem'):[]).concat(result?result.issues.filter(x=>x.level==='problem'&&x.feature).map(x=>x.feature):[]))];
const needed=()=>report&&report.features.mobile_cache&&report.features.mobile_cache.level==='high'?['mobile_cache']:[];
const planSet=k=>V.plans[k].filter(f=>!V.blocked[f]&&!failed().includes(f)).concat(needed().filter(f=>!V.blocked[f]));

function planTime(k){
	let ms=0;
	const set=planSet(k);
	for(const f of set){
		const r=report.features[f];
		if(!r||(f==='minify_css'&&set.includes('unused_css'))||(f==='minify_js'&&set.includes('defer_js')))continue;
		ms+=r.ms;}
	return ms;}

function draw(){
	const now=Object.keys(on).sort().join();
	const active=Object.keys(V.plans).find(k=>planSet(k).sort().join()===now);
	$$('.vl-plan').forEach(b=>{
		const k=b.dataset.plan,a=active===k;
		b.setAttribute('aria-pressed',a);
		$('.vl-tag',b).hidden=!report||report.suggest!==k;
		const n=planSet(k).length,ms=report?planTime(k):0;
		$('em',b).textContent=many(n,'feature')+(ms>=50?' · about '+sec(ms)+' faster':'');});
	$$('.vl-row[data-f]').forEach(r=>{
		const k=r.dataset.f,i=$('input',r);
		i.checked=!!on[k];
		i.disabled=!!V.blocked[k]&&!on[k];
		note(r,k);});
	const c=Object.keys(on).length;
	$('#vl-state').textContent=(c?many(c,'feature')+' on. ':'Nothing is switched on yet. ')+(report?'Last analysis: '+new Date(report.time*1000).toLocaleString([],{dateStyle:'medium',timeStyle:'short'})+' ('+report.pages.join(', ')+').':'Run the analysis to see what each option is worth on your site.');
	const w=$('#vl-warn');
	w.replaceChildren(...(report?report.warn:[]).map(x=>el('p','vl-alert',x)));
	const t=$('#vl-top');
	t.hidden=!report||!report.top.length;
	if(!t.hidden)t.replaceChildren(...report.top.map(x=>{const d=el('div');d.append(el('dt','',x[0]),el('dd','',x[1]));return d;}));
	drawHealth();}

const LEVEL={high:'High benefit',medium:'Medium benefit',low:'Small benefit',none:'No benefit here'};
const RISK={safe:'Safe',care:'Check after enabling',problem:'Problem found'};
function note(row,k){
	const n=$('.vl-note',row),r=report&&report.features[k],b=V.blocked[k];
	n.replaceChildren();
	n.hidden=!r&&!b;
	if(b)n.append(el('p','',b));
	if(b&&k==='browser_cache'&&V.nginx){const d=el('details');d.className='vl-rules';d.append(el('summary','','Rules for Nginx'),el('pre','',V.nginx));n.append(d);}
	if(!r)return;
	const c=el('div','vl-chips');
	c.append(el('span','vl-chip is-'+r.level,LEVEL[r.level]));
	if(r.level!=='none'||r.risk==='problem')c.append(el('span','vl-chip is-'+r.risk,RISK[r.risk]));
	if(r.gain)c.append(el('strong','',r.gain));
	n.append(c);
	if(r.level==='none'&&r.risk!=='problem')return;
	if(r.riskText)n.append(el('p','',r.riskText));
	if(r.facts.length){const u=el('ul');r.facts.forEach(f=>u.append(el('li','',f)));n.append(u);}}

let queue=Promise.resolve(),tested=Object.keys(on);
function save(data,done){
	queue=queue.then(async()=>{
		try{
			const r=await api('save',data);
			if(data.on){on=r.on;plan=r.plan;}
			if(data.on&&active().some(k=>!tested.includes(k)))checkSoon();
			tested=active();
			draw();
			const m=Object.values(r.messages);
			if(m.length)toast(m.join(' '),true);else toast(done);}
		catch(e){draw();toast('Not saved. '+e.message,true);}});
	return queue;}

document.addEventListener('change',e=>{
	const r=e.target.closest('.vl-row');
	if(!r)return;
	const k=r.dataset.f,name=$('label',r).textContent;
	if(e.target.checked)on[k]=1;else delete on[k];
	save({on:on,plan:''},name+(e.target.checked?' is on.':' is off.'));});

$$('.vl-plan').forEach(b=>b.addEventListener('click',()=>{
	const k=b.dataset.plan,left=V.plans[k].filter(f=>failed().includes(f)).map(f=>$('label',$('[data-f="'+f+'"]')).textContent);
	on={};
	planSet(k).forEach(f=>on[f]=1);
	draw();
	save({on:on,plan:k},$('b',b).textContent+' plan is on.'+(left.length?' Left off because a check found a problem: '+left.join(', ')+'.':''));}));

$('#vl-purge').addEventListener('click',async()=>{try{await api('purge');toast('Cache cleared.');}catch(e){toast(e.message,true);}});
$('#vl-form').addEventListener('submit',e=>{e.preventDefault();const f=new FormData(e.target);save({skip_urls:f.get('skip_urls'),skip_files:f.get('skip_files'),ttl:+f.get('ttl')||10},'Saved.');});

/* ---------- Analyzer ---------- */
const withArgs=(u,a)=>{const x=new URL(u);x.protocol=location.protocol;for(const k in a)x.searchParams.set(k,a[k]);return x.href;};

async function ttfb(u,opt){
	const t=performance.now(),r=await fetch(u,Object.assign({credentials:'omit',cache:'no-store'},opt)),ms=performance.now()-t;
	const text=await r.text();
	return{ms,text,ok:r.ok,status:r.status,head:r.headers};}

/* Loads a page in a hidden frame and records its layout and script errors at desktop and phone size. */
async function visit(u,after,extra){
	const f=el('iframe');
	f.setAttribute('aria-hidden','true');
	f.tabIndex=-1;
	f.style.cssText='position:fixed;left:-9999px;top:0;width:1280px;height:900px;border:0;opacity:0;pointer-events:none';
	document.body.append(f);
	try{
		await Promise.race([new Promise(r=>{f.onload=r;f.src=u;}),wait(20000)]);
		const w=f.contentWindow;
		let d;
		try{d=w.document;}catch(e){return null;}
		if(!d||!d.body||!w.velocityErrors)return null;
		await wait(700);
		const info=extra?extra(w,d):null;
		if(after){after(w);await wait(1200);}
		$$('img',d).forEach(i=>{i.loading='eager';});
		for(let i=0;i<20&&$$('img',d).some(x=>x.src&&!x.complete);i++)await wait(150);
		const wide=shape(w,d);
		f.style.width='390px';
		f.style.height='844px';
		await wait(350);
		const phone=shape(w,d);
		return{errors:[...new Set(w.velocityErrors)].filter(x=>!/ResizeObserver loop/.test(x)),wide,phone,info};}
	finally{f.remove();}}

function shape(w,d){
	const m=new Map(),skip=/^(SCRIPT|STYLE|LINK|NOSCRIPT|TEMPLATE|META|BR|SOURCE|IFRAME)$/;
	let n=0;
	(function walk(e,path){
		let i=0;
		for(const c of e.children){
			if(skip.test(c.tagName))continue;
			if(++n>2500)return;
			const p=path+'>'+c.tagName+(i++),r=c.getBoundingClientRect(),s=w.getComputedStyle(c);
			m.set(p,[Math.round(r.width),Math.round(r.height),s.display,s.color,s.backgroundColor,s.fontSize,s.fontFamily,s.visibility,s.opacity].join('|'));
			if(c.tagName.toLowerCase()!=='svg')walk(c,p);}})(d.body,'');
	return m;}

function changed(a,b,t,swap){
	let all=0,diff=0;
	for(const [k,v] of a){
		// Replacing a video player removes its buttons. That is the point, not a problem.
		if(b.get(k)!==v||(swap&&!t.has(k)))continue;
		all++;
		if(!same(t.get(k),v))diff++;}
	return all?diff/all:0;}
function same(x,y){
	if(x===y)return true;
	if(!x)return false;
	x=x.split('|');y=y.split('|');
	return x.every((v,i)=>i<2?Math.abs(v-y[i])<=2:v===y[i]);}

/* Things only a real browser knows: what is below the screen and how heavy the page is. */
function look(w,d){
	const res=w.performance.getEntriesByType('resource'),size={};
	let bytes=0,css='';
	res.forEach(r=>{size[r.name]=r.encodedBodySize;bytes+=r.encodedBodySize;if(!css&&/\.css(\?|$)/.test(r.name)&&r.name.startsWith(w.location.origin))css=r.name;});
	const far=$$('img',d).filter(i=>i.loading!=='lazy'&&i.currentSrc&&!i.currentSrc.startsWith('data:')&&i.getBoundingClientRect().top>w.innerHeight+1250);
	const seen=new Set();
	let farBytes=0;
	far.forEach(i=>{if(!seen.has(i.currentSrc)){seen.add(i.currentSrc);farBytes+=size[i.currentSrc]||0;}});
	return{bytes,requests:res.length+1,css,far:far.length,farBytes};}

const signature=h=>$$('body *',new DOMParser().parseFromString(h,'text/html')).filter(e=>e.tagName!=='SCRIPT'&&e.tagName!=='STYLE').map(e=>(e.tagName+'.'+(e.getAttribute('class')||'')).replace(/\d+/g,'0'));
function differ(a,b){
	const c={};
	a.forEach(x=>c[x]=(c[x]||0)+1);
	b.forEach(x=>c[x]=(c[x]||0)-1);
	return Object.values(c).reduce((s,x)=>s+Math.abs(x),0)/Math.max(1,a.length+b.length);}

const RISKY=['minify_css','unused_css','minify_js','defer_js','delay_js','jquery_migrate','dimensions','lazy','lcp','youtube'];

async function analyze(){
	if(busy)return;
	busy=true;
	$('#vl-check').disabled=true;
	const b=$('#vl-scan'),p=$('#vl-prog'),bar=$('i',p),txt=$('p',p);
	b.disabled=true;
	p.hidden=false;
	let done=0,total=1;
	const step=(x,n)=>{done+=n||0;bar.style.width=Math.min(100,done/total*100)+'%';if(x)txt.textContent=x;};
	step('Finding pages to test…');
	try{
		const S=await api('scan');
		V.blocked=S.blocked;
		const pages=S.pages.slice(0,2);
		total=1+pages.length*(3+RISKY.length);
		step('',1);
		const probe=[];
		for(let i=0;i<4;i++)probe.push((await ttfb(withArgs(V.probe,{t:Math.random()}))).ms);
		const P=[];
		for(const [label,url] of pages){
			step('Measuring: '+label+'…');
			const scan=a=>withArgs(url,Object.assign({velocity_scan:S.token,r:Math.random()},a));
			const x={label,url,ms:[]};
			for(let i=0;i<4;i++){const r=await ttfb(scan());if(!r.ok)throw new Error(label+' returned error '+r.status+'.');if(i)x.ms.push(r.ms);}
			await ttfb(url);
			x.live=await ttfb(url);
			const st=await ttfb(scan({velocity_stats:1}));
			try{x.stats=JSON.parse(st.text);}catch(e){throw new Error('The test page could not be read. If a firewall, maintenance or password plugin is active, pause it and try again.');}
			const d1=signature((await ttfb(scan({velocity_ua:'d'}))).text),d2=signature((await ttfb(scan({velocity_ua:'d'}))).text),m=signature((await ttfb(scan({velocity_ua:'m'}))).text);
			x.mobile=differ(d1,m)>.01&&differ(d1,d2)<.002;
			step('Opening: '+label+'…',1);
			x.a=await visit(scan(),null,look);
			step('',1);
			x.b=x.a&&await visit(scan());
			step('',1);
			x.tests={};
			if(x.a&&x.b){
				const list=RISKY.slice(),run=async()=>{
					while(list.length){
						const k=list.shift();
						step('Testing on '+label.toLowerCase()+': '+$('label',$('[data-f="'+k+'"]')).textContent+'…');
						const t=await visit(scan({velocity_try:k}),k==='delay_js'?w=>w.velocityRun&&w.velocityRun():null);
						if(t)x.tests[k]={errors:t.errors.filter(e=>!x.a.errors.includes(e)&&!x.b.errors.includes(e)),wide:changed(x.a.wide,x.b.wide,t.wide,k==='youtube'),phone:changed(x.a.phone,x.b.phone,t.phone,k==='youtube')};
						step('',1);}};
				await Promise.all([run(),run()]);}
			else step('',RISKY.length);
			P.push(x);}
		let asset=null;
		const css=P.map(x=>x.a&&x.a.info.css).find(Boolean);
		if(css)asset=await ttfb(css,{cache:'reload'});
		report=await api('report',judge(S,P,median(probe),asset));
		draw();
		const bad=failed().length;
		toast(bad?'Analysis finished. '+many(bad,'option')+' would cause a problem, see the notes below.':'Analysis finished. See the notes below each feature.');}
	catch(e){toast('The analysis stopped. '+e.message,true);}
	busy=false;
	b.disabled=$('#vl-check').disabled=false;
	p.hidden=true;}

/* Turns the measurements into plain advice. */
function judge(S,P,probe,asset){
	const F={},avg=f=>P.reduce((s,x)=>s+f(x),0)/P.length,sum=f=>P.reduce((s,x)=>s+f(x),0);
	const level=ms=>ms>=300?'high':ms>=80?'medium':ms>=10?'low':'none';
	const where=P.map(x=>x.label.toLowerCase()).join(' and ');
	const tested=P.filter(x=>x.a&&x.b).length;
	const set=(k,level,ms,gain,facts,risk,riskText)=>{
		const t=P.filter(x=>x.tests[k]);
		if(t.length&&risk!=='problem'){
			const errs=[...new Set(t.flatMap(x=>x.tests[k].errors))],worst=Math.max(...t.map(x=>Math.max(x.tests[k].wide,x.tests[k].phone)));
			if(errs.length){risk='problem';riskText='New script error during the test: "'+errs[0].slice(0,140)+'". Keep this off, or exclude the file involved.';}
			else if(worst>.05){risk='problem';riskText='The test page looked different: '+Math.round(worst*100)+'% of its elements changed. Keep this off unless you have checked the page yourself.';}
			else if(worst>.003){risk='care';riskText='Small layout changes in the test ('+(worst*100).toFixed(1)+'% of elements). Look at your pages after turning this on.';}
			else{risk=risk||'safe';riskText='Tested on your '+where+' at desktop and phone size: no script errors and no layout changes.'+(riskText?' '+riskText:'');}}
		else if(RISKY.includes(k)&&!tested){risk='care';riskText='The safety test could not run because your site does not allow itself to be shown in a frame. Check your pages after turning this on.';}
		F[k]={level,ms:Math.round(ms),gain,facts:facts.filter(Boolean),risk:risk||'safe',riskText:riskText||''};};
	const c=f=>avg(x=>x.stats.css[f]),j=f=>avg(x=>x.stats.js[f]);

	const build=avg(x=>Math.max(0,median(x.ms)-probe)),host=P[0].live.head;
	const outside=['cf-cache-status','x-cache','x-litespeed-cache','x-proxy-cache','x-kinsta-cache','x-sg-cache','x-nginx-cache','x-cache-status'].find(h=>/hit/i.test(host.get(h)||''));
	const own=/HIT|STALE/.test(host.get('x-velocity')||'');
	const no=P.filter(x=>x.stats.cache);
	if(outside&&!own)set('page_cache','low',0,'Your server already caches pages',['Found in the response header "'+outside+'".'],'care','Two page caches can show old content. Use only one of them.');
	else set('page_cache',no.length===P.length?'none':level(build),no.length===P.length?0:build,no.length===P.length?'Your pages tell caches not to store them':'About '+sec(build)+' faster on every visit',['WordPress needs '+Math.round(build)+' ms to build a page.',own?'Cached now: '+Math.max(1,Math.round(P[0].live.ms-probe))+' ms.':'',...no.map(x=>x.label+' cannot be cached ('+x.stats.cache+').')],'safe','Logged-in visitors, carts and checkout are never cached.');
	set('warm',build>=80?'medium':'low',0,'The first visitor after an edit does not wait',['Without it, that visitor waits '+Math.round(build)+' ms for the page to be built.'],'safe','Only runs when you edit something. Nothing runs in the background.');
	const zip=asset&&asset.head.get('content-encoding'),cc=asset?asset.head.get('cache-control')||'':'',age=+(cc.match(/max-age=(\d+)/)||[])[1]||0,keeps=age>=604800;
	if(asset){
		const raw=zip?0:(c('now')+j('now'))*2.5/NET;
		set('browser_cache',zip&&keeps?'none':zip?'medium':'high',raw,zip&&keeps?'Your server already does this':!zip?'About '+sec(raw)+' faster on the first visit':'Returning visitors skip about '+kb(c('now')+j('now')),[zip?'Files are sent compressed ('+zip+').':'Files are sent without compression.',keeps?'Browsers keep files for '+Math.round(age/86400)+' days.':'Browsers are not told to keep your files.'],'safe','Standard server rules.');}
	const mob=P.some(x=>x.mobile);
	set('mobile_cache',mob?'high':'none',0,mob?'Needed: your site sends a different page to phones':'Not needed: phones and computers get the same page',[],'safe',mob?'Turn this on together with page caching, or phones could receive the desktop page.':'');

	const mc=c('now')-c('min'),uc=c('used')?Math.max(0,c('now')-c('used')):0,ucMs=uc/NET+(c('used')&&c('files')?TRIP:0);
	set('minify_css',level(mc/NET),mc/NET,mc>200?kb(mc)+' less to download':'Your CSS is already small',[many(Math.round(c('files')),'stylesheet')+' per page, '+kb(c('now'))+' in total.']);
	set('unused_css',c('used')?level(ucMs):'none',c('used')?ucMs:0,c('used')?Math.round(uc/c('now')*100)+'% of your CSS is not used on these pages':'No stylesheets to clean up',c('used')?['CSS per page goes from '+kb(c('now'))+' to '+kb(c('used'))+'.','Shows the page about '+sec(ucMs)+' sooner on a phone.']:[],undefined,'Menus and popups are kept when your scripts mention them. Open them once to be sure.');
	const gf=avg(x=>x.stats.fonts);
	set('google_fonts',gf?'high':'none',gf?TRIP*3:0,gf?'About '+sec(TRIP*3)+' faster, and better for privacy':'You do not load Google Fonts',gf?['Skips the connection to Google before text can appear.']:[],gf?'care':'safe',gf?'Text looks the same. Check that your fonts still appear after the first visit.':'');

	const mj=j('now')-j('min');
	set('minify_js',level(mj/NET),mj/NET,mj>200?kb(mj)+' less to download':'Your scripts are already small',[many(Math.round(j('files')),'script')+' per page, '+kb(j('now'))+' in total.',j('fixed')?many(Math.round(j('fixed')),'script')+' will be left alone because moving it could break it.':'']);
	const bl=j('blocking'),blMs=bl?j('blockingBytes')/NET+TRIP:0;
	set('defer_js',level(blMs),blMs,bl?'Page appears about '+sec(blMs)+' sooner on a phone':'No scripts hold up your page',bl?[many(Math.round(bl),'script')+' must finish before anything is visible.']:[]);
	const third=[...new Set(P.flatMap(x=>x.stats.third))];
	set('delay_js',third.length>2?'high':third.length?'medium':'none',0,third.length?many(third.length,'third-party tool')+' can wait':'No third-party tools found',third.length?['Found: '+third.join(', ')+'.','Visits shorter than 8 seconds without any scroll or tap may not be counted.']:[]);
	const mg=avg(x=>x.stats.migrate);
	set('jquery_migrate',mg?'low':'none',mg/NET,mg?kb(mg)+' less to download':'Your site does not load it',[],undefined,mg?'Only plugins older than 2021 usually need it.':'');

	const far=sum(x=>x.a?x.a.info.far:0),fb=avg(x=>x.a?x.a.info.farBytes:0),fr=sum(x=>x.stats.iframes);
	set('lazy',fb>512000||fr>1?'high':far||fr?'medium':'none',0,far||fr?(fb?kb(fb)+' less on the first load':many(far+fr,'item')+' can wait'):'Images below the screen already wait',[far?many(far,'image')+' far below the screen load immediately now.':'',fr?many(fr,'embed')+' can wait.':'']);
	const lcp=P.filter(x=>x.stats.lcp).length;
	set('lcp',lcp?'medium':'none',0,lcp?'Your main image starts loading first':'Already done, or no large image at the top',lcp?['Applies to '+lcp+' of '+P.length+' tested pages.']:[]);
	const dm=sum(x=>x.stats.dims);
	set('dimensions',dm>2?'medium':dm?'low':'none',0,dm?many(dm,'image')+' will stop pushing the page around':'All images have their size set',[]);
	const yt=sum(x=>x.stats.youtube);
	set('youtube',yt?'high':'none',0,yt?many(yt,'video player')+' will wait for a click':'No YouTube videos on the tested pages',yt?['Visitors click once to load the player and start the video.']:[]);
	const w=S.webp,wp=w?Math.round((1-w.to/w.from)*100):0;
	if(!V.blocked.webp)set('webp',S.images?(w&&wp<10?'low':'medium'):'low',0,w?(wp>0?'A sample image became '+wp+'% smaller':'Your images are already small'):'Smaller files for future uploads',[S.images?many(S.images,'JPEG or PNG image')+' in your library. Existing images are not changed.':''],'safe','Every current browser shows WebP.');

	set('instant',build>=300?'high':'medium',0,'The next page opens up to '+sec(build+TRIP*2)+' sooner',['Works in Chrome and Edge. Other browsers ignore it.'],'safe','Cart, checkout and logout links are skipped.');
	const em=P.some(x=>x.stats.emoji);
	set('emoji',em?'low':'none',em?S.emoji/2.7/NET:0,em?kb(S.emoji/2.7)+' and one script less':'Already removed',[],'safe',em?'Emojis look the same.':'');
	set('watch','medium',0,'You hear about broken pages before your visitors complain',['Adds about 1 KB to a page. Sends nothing while everything works.'],'safe','Stores the error text, page and browser name. No IP address and nothing about the visitor.');
	set('heartbeat','low',0,'Fewer background requests while you edit',['An open editor tab sends about 360 requests an hour now, 60 with this on.'],'safe','Autosave and edit locks keep working.');

	const ok=k=>F[k]&&F[k].risk!=='problem';
	const suggest=ok('unused_css')&&F.unused_css.risk==='safe'&&F.unused_css.level==='high'&&ok('jquery_migrate')?'maximum':'balanced';
	const seen=P.filter(x=>x.a),top=[['Time to build a page',Math.round(build)+' ms']];
	if(seen.length){
		top.push(['Page weight',kb(seen.reduce((s,x)=>s+x.a.info.bytes+x.stats.html,0)/seen.length)]);
		top.push(['Requests per page',String(Math.round(seen.reduce((s,x)=>s+x.a.info.requests,0)/seen.length))]);}
	top.push(['Files that hold up the page',String(Math.round(c('files')+c('outside')+j('blocking')+gf))]);
	const warn=[];
	if(S.others.length)warn.push(S.others.join(' and ')+' is active and does the same job. Use only one performance plugin, otherwise they can undo or break each other\'s work.');
	const errs=[...new Set(P.flatMap(x=>x.a?x.a.errors:[]).filter(e=>!/^Could not load /.test(e)||e.includes('//'+location.host+'/')))];
	if(errs.length)warn.push('Your site already has a script error, before any optimization: "'+errs[0].slice(0,160)+'".');
	return{pages:P.map(x=>x.label),top,features:F,warn,suggest};}

/* ---------- Health check ---------- */
/* Loads each page without Velocity (twice, to learn what changes by itself) and with the current features, then compares.
   A difference must show up twice before it counts. The feature behind it is found by switching halves on and off. */
const UNSEEN=['page_cache','warm','browser_cache','mobile_cache','webp','heartbeat','watch'];
const active=()=>Object.keys(on).filter(k=>!UNSEEN.includes(k));
const label=k=>$('label',$('[data-f="'+k+'"]')).textContent;
const SKIP=/^(SCRIPT|STYLE|LINK|NOSCRIPT|TEMPLATE|META|BR|SOURCE|IFRAME)$/;
/* Same address for the same element on every load, whatever Velocity adds around it. */
function place(e,d){
	let p='';
	for(;e&&e!==d.body;e=e.parentElement){
		let i=0;
		for(let s=e.previousElementSibling;s;s=s.previousElementSibling)if(!SKIP.test(s.tagName))i++;
		p='>'+e.tagName+i+p;}
	return p;}
const seen=(e,w)=>{const r=e.getBoundingClientRect(),s=w.getComputedStyle(e);return r.width>4&&r.height>4&&s.visibility!=='hidden'&&+s.opacity>.05;};
const called=e=>'"'+((e.getAttribute('aria-label')||e.innerText||e.title||e.value||'').trim().replace(/\s+/g,' ').slice(0,40)||e.tagName.toLowerCase())+'"';

/* Is each link and button really the thing you would hit when you click it? */
function links(w,d){
	const m=new Map();
	$$('a[href],button,[role=button],input:not([type=hidden]),select,textarea,summary',d).filter(e=>seen(e,w)).slice(0,150).forEach(e=>{
		let r=e.getBoundingClientRect();
		w.scrollTo({top:r.top+w.scrollY-w.innerHeight/2+r.height/2,behavior:'instant'});
		r=e.getClientRects()[0]||e.getBoundingClientRect();
		const x=r.left+r.width/2,y=r.top+r.height/2;
		if(x<0||x>w.innerWidth||y<0||y>w.innerHeight)return;
		const h=d.elementFromPoint(x,y);
		m.set(place(e,d),{ok:!!h&&(e.contains(h)||!!(h.control&&h.control===e)),name:called(e),to:e.tagName==='A'?e.href.replace(/[?&](velocity_\w+|r)=[^&#]*/g,''):''});});
	w.scrollTo({top:0,behavior:'instant'});
	return m;}

/* Clicks menus, tabs and similar switches. Never links to other pages, forms, carts or consent buttons. */
async function controls(w,d){
	const m=new Map(),never=/cookie|consent|accept|agree|cart|basket|buy|checkout|delete|remove|subscribe|submit|log.?out|like|vote|pay|share|print|download/i;
	w.addEventListener('click',e=>{const a=e.target.closest&&e.target.closest('a[href]');if(a&&!a.getAttribute('href').startsWith('#'))e.preventDefault();},true);
	w.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation();},true);
	w.open=()=>null;
	const list=$$('[aria-expanded],[aria-haspopup=true],[role=tab],summary,button,[data-toggle],[data-bs-toggle],[class*=menu-toggle],[class*=hamburger],[class*=tab-title],[class*=accordion-header]',d).filter(e=>seen(e,w)&&!(e.form&&e.type!=='button')&&!(e.tagName==='A'&&e.hasAttribute('href')&&!e.getAttribute('href').startsWith('#'))&&!never.test(called(e)+' '+e.id+' '+e.getAttribute('class'))).slice(0,10);
	const state=e=>{let n=0;for(const x of $$('body *',d).slice(0,3000)){const r=x.getBoundingClientRect();if(r.width>1&&r.height>1&&w.getComputedStyle(x).visibility!=='hidden')n++;}return{n,k:[e.getAttribute('aria-expanded'),e.getAttribute('class'),d.body.className,e.parentElement&&e.parentElement.className,n].join('|')};};
	for(const e of list){
		if(!e.isConnected||!seen(e,w))continue;
		const key=place(e,d),name=called(e),r=e.getBoundingClientRect(),o={bubbles:true,cancelable:true,view:w,clientX:r.left+r.width/2,clientY:r.top+r.height/2};
		const press=()=>{e.dispatchEvent(new w.PointerEvent('pointerdown',o));e.dispatchEvent(new w.MouseEvent('mousedown',o));e.dispatchEvent(new w.PointerEvent('pointerup',o));e.dispatchEvent(new w.MouseEvent('mouseup',o));e.click();};
		const a=state(e);
		press();
		await wait(m.size?450:800);
		const b=state(e);
		m.set(key,{ok:a.k!==b.k,shown:b.n-a.n,name});
		if(a.k!==b.k&&e.isConnected&&seen(e,w)){press();await wait(350);}}
	return m;}

const showing=()=>document.hidden?new Promise(r=>document.addEventListener('visibilitychange',function f(){if(!document.hidden){document.removeEventListener('visibilitychange',f);r();}})):Promise.resolve();

async function inspect(u,phone){
	for(let go=0;go<3;go++){
		await showing();
		const f=el('iframe');
		let away=false;
		const left=()=>{away=true;};
		document.addEventListener('visibilitychange',left);
		f.setAttribute('aria-hidden','true');
		f.tabIndex=-1;
		// Browsers only measure layout shift in frames that are painted, so it is practically invisible instead of hidden.
		f.style.cssText='position:fixed;left:0;top:0;border:0;opacity:.01;pointer-events:none;z-index:-1;width:'+(phone?'390px;height:844px':'1280px;height:900px');
		document.body.append(f);
		try{
			const ok=await Promise.race([new Promise(r=>{f.onload=()=>r(true);f.src=u;}),wait(20000)]);
			const w=f.contentWindow;
			let d=null;
			try{d=w.document;}catch(e){return null;}
			if(!d||!d.body||!w.velocityErrors)return null;
			if(!ok)return{stuck:true};
			await wait(1500);
			const shift=w.velocityShift,block=w.velocityBlock;
			$$('img',d).forEach(i=>{i.loading='eager';});
			for(let i=0;i<20&&$$('img',d).some(x=>x.src&&!x.complete);i++)await wait(150);
			const map=shape(w,d),hit=links(w,d),press=await controls(w,d);
			if(away)continue;
			return{shift,block,map,links:hit,controls:press,errors:[...new Set(w.velocityErrors)].filter(x=>!/ResizeObserver loop/.test(x))};}
		finally{f.remove();document.removeEventListener('visibilitychange',left);}}
	return null;}

/* What is worse in T than in both loads without Velocity? */
function worse(A,B,T,set){
	const r=[],add=(kind,level,text,msg)=>r.push({kind,level,text,msg});
	if(!T)return r;
	if(T.stuck){add('load','problem','The page did not finish loading within 20 seconds.');return r;}
	const swap=set.includes('youtube');
	T.errors.filter(e=>!A.errors.includes(e)&&!B.errors.includes(e)).forEach(e=>add('js','problem','New script error: '+e,e));
	const c=changed(A.map,B.map,T.map,swap);
	if(c>.05)add('layout','problem','The page looks different: '+Math.round(c*100)+'% of its elements changed size or style.');
	else if(c>.003)add('layout','care','Small layout changes: '+(c*100).toFixed(1)+'% of elements.');
	if(T.shift!==null){
		const s=Math.max(A.shift,B.shift);
		if(T.shift>.25&&T.shift>s+.15)add('shift','problem','The page jumps while loading: layout shift went from '+s.toFixed(2)+' to '+T.shift.toFixed(2)+'.');
		else if(T.shift>.1&&T.shift>s+.05)add('shift','care','The page moves a little while loading: layout shift went from '+s.toFixed(2)+' to '+T.shift.toFixed(2)+'.');}
	if(T.block!==null){
		const s=Math.max(A.block,B.block);
		if(T.block>s*1.5+400)add('freeze','care','Scripts block the page for longer: '+Math.round(s)+' ms before, '+Math.round(T.block)+' ms now.');}
	const dead=[],moved=[];
	for(const [k,a] of A.links){
		const b=B.links.get(k),t=T.links.get(k);
		if(!a.ok||!b||!b.ok||a.name!==b.name)continue;
		if(t?!t.ok:!swap)dead.push(a.name);
		else if(t&&a.to===b.to&&t.to!==a.to)moved.push(a.name);}
	if(dead.length)add('links','problem',many(dead.length,'link or button','links or buttons')+' cannot be clicked: '+[...new Set(dead)].slice(0,3).join(', ')+'.');
	if(moved.length)add('links','problem',many(moved.length,'link')+' leads to a different address: '+[...new Set(moved)].slice(0,3).join(', ')+'.');
	const mute=[],odd=[];
	for(const [k,a] of A.controls){
		const b=B.controls.get(k),t=T.controls.get(k);
		if(!a.ok||!b||!b.ok)continue;
		if(t?!t.ok:!swap)mute.push(a.name);
		else if(t&&a.shown===b.shown&&a.shown>0&&Math.abs(t.shown-a.shown)>Math.max(2,a.shown*.3))odd.push(a.name);}
	if(mute.length)add('controls','problem',many(mute.length,'menu or button does','menus or buttons do')+' not respond to a click: '+[...new Set(mute)].slice(0,3).join(', ')+'.');
	if(odd.length)add('controls','care','Opens something different than before: '+[...new Set(odd)].slice(0,3).join(', ')+'.');
	return r;}

const SUSPECT={js:['defer_js','minify_js','delay_js','jquery_migrate'],controls:['defer_js','unused_css','delay_js'],links:['unused_css','defer_js'],layout:['unused_css','defer_js','minify_css'],shift:['unused_css','defer_js','dimensions'],freeze:['defer_js','delay_js'],load:['defer_js']};
const likely=(kind,set)=>(SUSPECT[kind]||[]).filter(k=>set.includes(k)).concat(set.filter(k=>!(SUSPECT[kind]||[]).includes(k)));

let turn=0,timer=null,checking=false,result=V.health,problems=V.problems,autofix=V.autofix;
/* After a change, wait for more clicks before starting. */
function checkSoon(){
	clearTimeout(timer);
	turn++;
	timer=setTimeout(()=>busy&&!checking?checkSoon():check(),1500);}

async function check(){
	clearTimeout(timer);
	if(!active().length){toast('Turn on a feature or a plan first. Then there is something to check.');return;}
	const me=++turn;
	while(checking||busy)await wait(200);
	if(me!==turn)return;
	checking=busy=true;
	const btn=$('#vl-check'),scanBtn=$('#vl-scan'),p=$('#vl-prog'),bar=$('i',p),txt=$('p',p);
	btn.disabled=scanBtn.disabled=true;
	p.hidden=false;
	const halt=()=>{if(me!==turn)throw{stop:1};};
	let done=0,total=1;
	const step=(x,n)=>{halt();done+=n||0;bar.style.width=Math.min(98,done/total*100)+'%';if(x)txt.textContent=x;};
	try{
		step('Health check: getting ready…');
		const S=await api('scan',{quick:1}),pages=S.pages.slice(0,2),home=new URL(S.pages[0][1]).origin;
		const open=problems.filter(x=>x.type==='js'&&x.by===''&&!x.checked&&x.page);
		[...new Set(open.map(x=>x.page))].slice(0,2).forEach(u=>{if(!pages.some(q=>new URL(q[1]).pathname===u))pages.push([u,home+u]);});
		let set=active();
		const issues=[],rows=[],own=new Set(),proof=new Map(),off=[];
		total=1+pages.length*2*4;
		let blind=0;
		for(const [name,url] of pages){
			const load=(s,phone)=>inspect(withArgs(url,{velocity_scan:S.token,velocity_try:s.join(),velocity_ua:phone?'m':'d',r:Math.random()}),phone);
			for(const phone of [false,true]){
				const where=name+(phone?', phone':', desktop');
				step('Health check: '+where+'…');
				const [A,B]=await Promise.all([load([],phone),load([],phone)]);
				step('',2);
				if(!A||!B||A.stuck||B.stuck){blind++;step('',2);continue;}
				const test=async s=>worse(A,B,await load(s,phone),s);
				A.errors.filter(e=>B.errors.includes(e)&&(!/^Could not load /.test(e)||e.includes('//'+location.host+'/'))).forEach(e=>own.add('Script error: '+e));
				let T=set.length?await load(set,phone):A,found=worse(A,B,T,set);
				step('',1);
				if(found.length){
					// Seen once is not enough. Slow servers and adverts can cause one-time differences.
					const again=await test(set);
					found=found.filter(x=>again.some(y=>y.kind===x.kind&&y.msg===x.msg));}
				let cur=set;
				for(let round=0;round<3&&found.length;round++){
					const x=found[0],is=l=>l.some(y=>y.kind===x.kind&&y.msg===x.msg);
					step('Found something on '+where.toLowerCase()+'. Looking for the feature behind it…');
					// The same fault on an earlier page already has its answer.
					const known=issues.find(y=>y.feature&&y.kind===x.kind&&y.text===x.text&&cur.includes(y.feature));
					let k=known?known.feature:'',next=null,left=k?[]:likely(x.kind,cur);
					// The usual suspect alone, and everything except it. That settles most cases in one step.
					for(const s of left.slice(0,2)){
						halt();
						const [alone,others]=await Promise.all([test([s]),test(cur.filter(y=>y!==s))]);
						if(is(alone)||!is(others)){k=s;next=others;break;}
						left=left.filter(y=>y!==s);}
					while(!k&&left.length>1){
						halt();
						const h=Math.ceil(left.length/2),a=left.slice(0,h),b=left.slice(h),[ra,rb]=await Promise.all([test(a),test(b)]);
						if(is(ra))left=a;else if(is(rb))left=b;else break;}
					if(!k&&left.length===1)k=left[0];
					if(!k){issues.push({...x,feature:'',where,path:new URL(url).pathname});found=found.filter(y=>y!==x);continue;}
					const rest=cur.filter(y=>y!==k);
					next=next||await test(rest);
					// Everything that is gone without this feature was caused by it.
					found.filter(y=>y===x||!next.some(z=>z.kind===y.kind&&z.msg===y.msg)).forEach(y=>issues.push({...y,feature:k,where,path:new URL(url).pathname}));
					const bad=found.some(y=>y.level==='problem'&&issues.some(z=>z.feature===k&&z.msg===y.msg&&z.kind===y.kind));
					found=found.filter(y=>next.some(z=>z.kind===y.kind&&z.msg===y.msg));
					cur=rest;
					if(bad&&autofix){off.push(k);set=set.filter(y=>y!==k);T=await load(set,phone)||T;}}
				step('',1);
				open.filter(x=>x.page===new URL(url).pathname).forEach(x=>proof.set(x.id,A.errors.concat(B.errors).some(e=>e===x.msg||e.includes(x.msg))?'site':proof.get(x.id)||''));
				if(T.stuck)continue;
				// Buttons of a replaced video player are left out.
				const tally=(a,t)=>{const k=[...a].filter(([k,x])=>x.ok&&(t.has(k)||!set.includes('youtube'))).map(x=>x[0]);return k.filter(x=>t.has(x)&&t.get(x).ok).length+' of '+k.length;};
				rows.push([where,String(T.errors.filter(e=>!A.errors.includes(e)).length),T.shift===null?'–':A.shift.toFixed(2)+' → '+T.shift.toFixed(2),tally(A.links,T.links),A.controls.size?tally(A.controls,T.controls):'–',T.block===null?'–':Math.round(A.block)+' → '+Math.round(T.block)+' ms']);}}
		halt();
		if(off.length){
			off.forEach(k=>delete on[k]);
			const r=await api('save',{on,plan:''});
			on=r.on;plan=r.plan;tested=active();}
		const notes=[];
		if(blind===pages.length*2)notes.push('The check could not open your pages. A firewall, maintenance or password plugin may block it.');
		const r=await api('health',{on:Object.keys(on),issues:issues.map(x=>({...x,fixed:off.includes(x.feature)})),rows,own:[...own],note:notes.join(' '),seen:[...proof].map(([id,by])=>({id,by})),conflicts:S.others.length?[S.others.join(', ')+' is active and does the same job as Velocity.']:[]});
		result=r.health;
		problems=r.problems;
		draw();
		const n=new Set(issues.filter(x=>x.level==='problem').map(x=>x.kind+x.text)).size;
		toast(off.length?'Fixed: '+off.map(label).join(', ')+' caused a problem and is now off.':n?'The health check found '+many(n,'problem')+'.':blind===pages.length*2?'The health check could not run.':'Health check finished. No problems found.',!off.length&&(n||blind===pages.length*2));}
	catch(e){if(!e.stop)toast('The health check stopped. '+(e.message||''),true);}
	checking=busy=false;
	btn.disabled=scanBtn.disabled=false;
	p.hidden=true;}

function drawHealth(){
	const h=$('#vl-health');
	h.hidden=!result;
	if(result){
		const bad=result.issues.filter(x=>x.level==='problem'&&!x.fixed).length,fixed=result.issues.filter(x=>x.fixed).length,stale=result.on.slice().sort().join()!==Object.keys(on).sort().join();
		const top=el('div','vl-htop'),blind=!result.rows.length;
		top.append(el('span','vl-chip is-'+(bad?'problem':blind||result.issues.length>fixed?'care':'safe'),bad?'Problem found':blind?'Not checked':fixed?'Fixed automatically':result.issues.length?'Small differences':'No problems found'),el('b','','Health check'),el('span','vl-when',new Date(result.time*1000).toLocaleString([],{dateStyle:'medium',timeStyle:'short'})+(stale?'. You changed features since then.':'')));
		h.replaceChildren(top);
		if(result.note)h.append(el('p','',result.note));
		const groups={};
		result.issues.forEach(x=>(groups[x.feature+x.text.replace(/\d+/g,'')]=groups[x.feature+x.text.replace(/\d+/g,'')]||{...x,where:[]}).where.push(x.where));
		Object.values(groups).forEach(x=>{
			const d=el('div','vl-issue'),t=el('div');
			t.append(el('b','',x.feature?label(x.feature)+(x.fixed?' was turned off':''):'Could not be tied to one feature'),el('p','',x.text+' ('+x.where.join('; ')+')'));
			d.append(t);
			if(x.feature){
				const live=!!on[x.feature],b=el('button','vl-btn vl-line2',live?'Turn it off':'Turn it back on');
				b.type='button';
				b.addEventListener('click',()=>{
					if(live)delete on[x.feature];else on[x.feature]=1;
					draw();
					save({on,plan:''},label(x.feature)+(live?' is off.':' is on.'));});
				d.append(b);}
			h.append(d);});
		if(result.rows.length){
			const w=el('details','vl-rules'),s=el('div','vl-scroll'),t=el('table'),r=el('tr');
			['Page','New errors','Layout shift','Clickable','Menus and buttons respond','Page blocked'].forEach(x=>r.append(el('th','',x)));
			t.append(r);
			result.rows.forEach(x=>{const r=el('tr');x.forEach((y,i)=>r.append(el(i?'td':'th','',y)));t.append(r);});
			s.append(t);
			w.append(el('summary','','What was checked'),s,el('p','vl-sub','Compared with the same page without Velocity. Layout shift below 0.10 is good. Forms, payments, hover menus and logged-in pages are not tested.'));
			h.append(w);}
		if(result.own.length){const w=el('details','vl-rules'),u=el('ul');result.own.forEach(x=>u.append(el('li','',x)));w.append(el('summary','',many(result.own.length,'issue')+' your site also has without Velocity'),u);h.append(w);}}
	const u=$('#vl-problems'),kind={js:'Script error',php:'Crash',conflict:'Plugin conflict',layout:'Layout',shift:'Layout shift',links:'Links',controls:'Menus and buttons',freeze:'Page freezes',load:'Loading'};
	$('#vl-clear').hidden=!problems.length;
	u.replaceChildren(...(problems.length?problems:[null]).map(x=>{
		const li=el('li','vl-row');
		if(!x){li.append(el('p','vl-sub',on.watch?'Nothing recorded so far.':'Nothing recorded. Turn on "'+label('watch')+'" to include errors from real visits.'));return li;}
		const c=el('div','vl-chips');
		c.append(el('span','vl-chip is-'+(x.fixed?'safe':x.by==='velocity'?'problem':x.by==='site'?'low':'care'),x.fixed?'Fixed automatically':x.by==='velocity'?'Caused by Velocity':x.by==='site'?'Not caused by Velocity':x.checked?'Could not be repeated':'Not checked yet'),el('strong','',(kind[x.type]||'Problem')+(x.feature&&$('[data-f="'+x.feature+'"]')?': '+label(x.feature):'')));
		li.append(c,el('p','vl-msg',x.msg),el('p','vl-sub',[x.page&&'Page '+x.page,x.file,x.browser,x.shared&&'reported to the developers','last seen '+new Date(x.last*1000).toLocaleDateString([],{dateStyle:'medium'})].filter(Boolean).join(' · ')));
		if(/^https:\/\/github\.com\//.test(x.issue)){const a=el('a','','Open the GitHub issue');a.href=x.issue;a.target='_blank';a.rel='noopener';li.append(a);}
		return li;}));
	const g=V.github,f=$('#vl-git');
	if(document.activeElement===document.body||!f.contains(document.activeElement)){
		f.repo.value=g.repo;
		f.all.checked=g.all;
		f.autofix.checked=autofix;
		f.share.checked=V.share;
		f.share.disabled=V.shareFixed;
		f.token.placeholder=g.fixed?'Set in wp-config.php':g.hasToken?'Saved. Leave empty to keep it.':'github_pat_…';
		f.token.disabled=f.repo.disabled=g.fixed;}
	let e=$('.vl-giterr',f);
	if(!e){e=el('p','vl-giterr');f.append(e);}
	e.textContent=g.error?'GitHub: '+g.error:g.repo&&g.hasToken?'Connected to '+g.repo+'.':'';
	e.classList.toggle('is-bad',!!g.error);}

$('#vl-check').addEventListener('click',check);
$('#vl-clear').addEventListener('click',async()=>{try{problems=(await api('clear')).problems;result=null;draw();}catch(e){toast(e.message,true);}});
$('#vl-git').addEventListener('submit',async e=>{
	e.preventDefault();
	const f=e.target,b=$('button',f);
	b.disabled=true;
	try{
		autofix=f.autofix.checked;
		V.share=f.share.checked;
		await api('save',{autofix,share:V.share});
		$$('.vl-ask').forEach(x=>x.remove());
		const r=await api('github',{repo:f.repo.value,token:f.token.value,all:f.all.checked});
		V.github=r.github;
		problems=r.problems;
		f.token.value='';
		f.repo.value=r.github.repo;
		draw();
		toast(r.github.error?r.github.error:r.github.repo?'Saved. GitHub is connected.':'Saved.',!!r.github.error);}
	catch(x){toast(x.message,true);}
	b.disabled=false;});

$('#vl-scan').addEventListener('click',analyze);
draw();
// Errors from real visits that nobody has looked at yet are checked as soon as the dashboard opens.
if(problems.some(x=>x.type==='js'&&x.by===''&&!x.checked))checkSoon();})();
