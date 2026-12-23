/** Collects anonymous problem reports of the Velocity plugin and opens one GitHub issue per problem. Everybody can send to it, so nothing in a report is trusted. */
const MAX=16384,DAY=86400,PER_DAY=10,PER_NET=500,ALONE=3,STALE=300,PAUSE=1800;
const TYPES=new Map(Object.entries({js:'Script error',php:'PHP error',layout:'Layout change',shift:'Layout shift',links:'Link or button does not work',controls:'Menu or button does not respond',load:'Page does not load'}));
// Version 0.1.0 also sends these. They are measurements and hints, not faults.
const OLD=['freeze','conflict'];
const FEATURES=new Map(Object.entries({page_cache:'Page caching',warm:'Rebuild after edits',browser_cache:'Browser caching and compression',mobile_cache:'Separate mobile cache',minify_css:'Minify CSS',unused_css:'Remove unused CSS',google_fonts:'Host Google Fonts here',minify_js:'Minify JavaScript',defer_js:'Load JavaScript after the page',delay_js:'Delay third-party scripts',jquery_migrate:'Remove jQuery Migrate',lazy:'Lazy load images and embeds',lcp:'Load the main image first',dimensions:'Add missing image sizes',youtube:'Click-to-play YouTube',webp:'Create WebP for new uploads',watch:'Watch for problems',instant:'Faster next page',emoji:'Remove emoji script',heartbeat:'Slow down Heartbeat'}));
const enc=new TextEncoder();
// The salt never changes, so one read per running copy of the Worker is enough.
let key;

const reply=(s,error,h)=>Response.json(error?{ok:false,error}:{ok:true},{status:s,headers:{'Cache-Control':'no-store',...h}});
const log=(message,x)=>console.error(JSON.stringify({message,...x}));
const hex=(b,n)=>[...new Uint8Array(b)].map(x=>x.toString(16).padStart(2,'0')).join('').slice(0,n);
const label=k=>FEATURES.get(k)||k;

/* ---------- Reading a report ---------- */
/** Stops at the limit instead of trusting the length the sender claims. */
async function read(q){
	if(+q.headers.get('content-length')>MAX)return null;
	const all=new Uint8Array(MAX);
	let n=0;
	if(q.body)for await(const c of q.body){
		if(n+c.length>MAX)return null;
		all.set(c,n);
		n+=c.length;}
	return all.subarray(0,n);}

/** Text without control, direction and invisible characters, or null when it is not acceptable. */
function str(v,n){
	if(typeof v!=='string')return null;
	v=v.replace(/[\p{Cc}\p{Zl}\p{Zp}]+/gu,' ').replace(/[\p{Cf}\p{Cs}]/gu,'').replace(/[\w.+-]{1,64}@[\w-]+\.[\w.-]+/g,'[email]').trim();
	return [...v].length>n?null:v;}

const version=(v,r)=>typeof v==='string'&&v.length<31&&r.test(v)?v:null;

/* ---------- What is worth an issue ---------- */
const OWN=/wp-content\/plugins\/velocity(?:-(?:main|[\d.]+))?\//i,OTHER=/wp-content\/(?:(?:mu-)?plugins|themes)\//i;
// The whole message says only that the connection failed, or says nothing at all.
const EMPTY=/^(?:uncaught )?(?:\(in promise\) )?(?:\w*(?:error|exception): )*(?:script error|failed to fetch|load failed|network ?error|network request failed|networkerror when attempting to fetch resource|the network connection was lost|the internet connection appears to be offline|could not connect to the server|the request timed out|timeout(?: of \d+ ?ms)?(?: exceeded)?|cancell?ed|undefined|null|\[object \w+\])\.?(?: \([^()]*\))?$/i;
// Browser extensions, requests that were stopped, rules of the browser such as "no sound before a click", and files of other websites that did not arrive.
const NOISE=/extension:\/\/|webkit-masked-url:|extension context invalidated|receiving end does not exist|message (?:port|channel) closed before a response|object not found matching id|resizeobserver loop|\b(?:AbortError|NotAllowedError)\b|net::err_|^could not load (?:a file$|(?:https?:)?\/\/(?!\S*\[site\]))/i;
/** Issues are for faults somebody can fix: a crash inside Velocity, or a fault proven to come from one feature, with the file, style or element behind it. Rows of the database can be checked too. */
function real(x){
	if(!x.proven||!TYPES.has(x.type)||/^(?:php )?(?:warning|notice|deprecated):/i.test(x.msg))return false;
	if(x.type==='php')return OWN.test(x.file);
	if(!x.feature||/^(?:(?:element|missing styles):)?$/i.test(x.file))return false;
	return x.type==='js'?!EMPTY.test(x.msg)&&!NOISE.test(x.msg)&&!NOISE.test(x.file):x.file!=='Inline script';}

/* ---------- Checking a report ---------- */
const isFeature=k=>typeof k==='string'&&/^[a-z_]{1,30}$/.test(k);
/** 0.2.0 as one number. A test version counts as older than its release. */
const number=v=>{
	const p=v.split('-')[0].split('.');
	return [0,1,2,3].reduce((n,i)=>n*1000+(+p[i]||0),0)*2+(v.includes('-')?0:1);};

function item(e){
	if(!e||typeof e!=='object'||(!TYPES.has(e.type)&&!OLD.includes(e.type))||(e.by!==''&&e.by!=='velocity')||(e.feature!==''&&!isFeature(e.feature))||(e.fixed!==0&&e.fixed!==1)||(e.label!==undefined&&str(e.label,80)===null))return null;
	const x={type:e.type,msg:str(e.msg,300),file:str(e.file,200),page:str(e.page,80),browser:str(e.browser,80),feature:e.feature,proven:e.by?1:0,fixed:e.fixed};
	return x.msg&&x.file!==null&&x.page!==null&&x.browser!==null?x:null;}

function parse(raw){
	let d;
	try{d=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(raw));}catch{return null;}
	if(!d||d.v!==1||typeof d.site!=='string'||!/^[0-9a-f]{16,40}$/.test(d.site)||![d.features,d.plugins,d.items].every(Array.isArray)||d.items.length>10)return null;
	const env=/^\d{1,3}(\.\d{1,3}){1,3}([-+][\w.+-]+)?$/,plugins=d.plugins.slice(0,60).map(p=>str(p,80));
	// The version ends up in a comment as plain text, so its form is narrower.
	const r={site:d.site,ver:version(d.velocity,/^\d{1,3}(\.\d{1,3}){1,3}(-[a-z]{1,10}\.?\d{0,3})?$/),wp:version(d.wp,env),php:version(d.php,env),theme:str(d.theme,80),items:d.items.map(item).filter(Boolean)};
	if(!r.ver||!r.wp||!r.php||r.theme===null||plugins.includes(null)||!r.items.length)return null;
	// Older versions of the plugin send everything they find. The rest is accepted and forgotten, so they do not send it again.
	r.items=r.items.filter(real);
	r.features=[...new Set(d.features.filter(isFeature))].slice(0,40).sort().join();
	// Names only, because versions would split the counts.
	r.plugins=JSON.stringify([...new Set(plugins.filter(p=>p&&!/^(\d+ not on|Velocity) /.test(p)).map(p=>p.replace(/ v?\d[\w.+-]*$/,'').slice(0,40)))].slice(0,40));
	return r;}

/* ---------- Which problem, which network ---------- */
const flat=s=>s.replace(/\b(?=[a-f]*\d)[0-9a-f]{8,}\b/g,'#').replace(/\d+(?:[.,]\d+)*/g,'#').replace(/\s+/g,' ').trim();

/** The same problem gets the same id on every site: no addresses, numbers, versions, line numbers or quoted names. */
async function problemId(x){
	const msg=x.msg.toLowerCase().replace(/(?:https?:)?\/\/[^\s\/"'<>]+|\[site\]/g,'').replace(/\?[\w.-]+=[^\s"')]*/g,'').replace(/"[^"]*"|“[^”]*”|‘[^’]*’|`[^`]*`|(?<!\w)'[^']*'(?!\w)/g,'"…"');
	const file=x.file.toLowerCase().replace(/[?#].*$/,'').replace(/(?::\d+)+$/,'').replace(/^(?:https?:)?\/\/[^\/]+|^\[site\]/,'').replace(/^.*?(wp-(?:content|includes|admin)\/)/,'$1');
	return hex(await crypto.subtle.digest('SHA-256',enc.encode(x.type+'\n'+flat(msg)+'\n'+flat(file))),20);}

/** Start of an address: /24 for IPv4, n*16 bits for IPv6. */
function prefix(ip,n){
	if(!ip.includes(':'))return ip.split('.').slice(0,3).join('.');
	const [a,b]=ip.toLowerCase().split('::'),h=a?a.split(':'):[],t=b?b.split(':'):[];
	while(b!==undefined&&h.length+t.length<8)h.push('0');
	return h.concat(t).slice(0,n).map(x=>parseInt(x,16).toString(16)).join(':');}

async function network(db,ip){
	if(!key){
		const r=await db.batch([db.prepare("INSERT OR IGNORE INTO meta(k,v) VALUES('salt',?)").bind(hex(crypto.getRandomValues(new Uint8Array(32)))),db.prepare("SELECT v FROM meta WHERE k='salt'")]);
		key=await crypto.subtle.importKey('raw',enc.encode(r[1].results[0].v),{name:'HMAC',hash:'SHA-256'},false,['sign']);}
	return hex(await crypto.subtle.sign('HMAC',key,enc.encode(prefix(ip,3))),16);}

/* ---------- Storing ---------- */
const UPSERT=`INSERT INTO problems(id,type,msg,file,page,browser,feature,proven,fixed,first,last)
	SELECT value->>'id',value->>'type',value->>'msg',value->>'file',value->>'page',value->>'browser',value->>'feature',1,value->>'fixed',?4,?4 FROM json_each(?1) WHERE true
	ON CONFLICT(id) DO UPDATE SET last=excluded.last,proven=1,
	sites=sites+NOT EXISTS(SELECT 1 FROM sightings WHERE problem=excluded.id AND site=?2),
	nets=nets+(NOT EXISTS(SELECT 1 FROM sightings WHERE problem=excluded.id AND site=?2) AND NOT EXISTS(SELECT 1 FROM sightings WHERE problem=excluded.id AND net=?3)),
	fixed=fixed+(excluded.fixed AND NOT EXISTS(SELECT 1 FROM sightings s WHERE s.problem=excluded.id AND s.site=?2 AND s.fixed=1)),
	feature=CASE feature WHEN '' THEN excluded.feature ELSE feature END,
	page=CASE page WHEN '' THEN excluded.page ELSE page END,browser=CASE browser WHEN '' THEN excluded.browser ELSE browser END`;
// The network of the first report stays, so one site that moves around never counts as several networks.
const SIGHT=`INSERT INTO sightings(problem,site,net,ver,vnum,wp,php,theme,features,plugins,proven,fixed,last)
	SELECT value->>'id',?2,?3,?4,?5,?6,?7,?8,?9,?10,1,value->>'fixed',?11 FROM json_each(?1) WHERE true
	ON CONFLICT(problem,site) DO UPDATE SET proven=1,fixed=max(fixed,excluded.fixed),
	ver=excluded.ver,vnum=excluded.vnum,wp=excluded.wp,php=excluded.php,theme=excluded.theme,features=excluded.features,plugins=excluded.plugins,last=excluded.last`;
const TODO=`UPDATE problems SET todo=CASE issue WHEN 0 THEN 1 ELSE 2 END WHERE todo=0 AND issue>=0 AND id IN(SELECT value->>'id' FROM json_each(?1)) AND (issue=0 OR sites>=next OR ?2>ver)`;

/** Writes only what is new. Returns the meta values for the GitHub part, or null when this network has sent too much today. */
async function store(db,r,net,now,day){
	const seen=new Map();
	for(const x of r.items){
		const id=await problemId(x),y=seen.get(id);
		if(y)y.fixed=y.fixed||x.fixed;
		else seen.set(id,{id,...x});}
	const quota='q:'+day+':'+net,vnum=number(r.ver);
	const [m,old]=await db.batch([db.prepare("SELECT k,n FROM meta WHERE k IN('wait',?,?)").bind('n:'+day,quota),
		db.prepare('SELECT problem,vnum,fixed,last FROM sightings WHERE site=? AND problem IN(SELECT value FROM json_each(?))').bind(r.site,JSON.stringify([...seen.keys()]))]);
	const meta=Object.fromEntries(m.results.map(x=>[x.k,x.n]));
	for(const o of old.results){
		const x=seen.get(o.problem);
		if(o.vnum===vnum&&o.fixed>=x.fixed&&now-o.last<DAY)seen.delete(o.problem);}
	if(seen.size){
		if((meta[quota]||0)+seen.size>PER_NET)return null;
		const j=JSON.stringify([...seen.values()]);
		await db.batch([db.prepare(UPSERT).bind(j,r.site,net,now),
			db.prepare(SIGHT).bind(j,r.site,net,r.ver,vnum,r.wp,r.php,r.theme,r.features,r.plugins,now),
			db.prepare(TODO).bind(j,vnum),
			db.prepare('INSERT INTO meta(k,n) VALUES(?1,?2) ON CONFLICT(k) DO UPDATE SET n=n+?2').bind(quota,seen.size)]);}
	return {wait:meta.wait||0,opened:meta['n:'+day]||0};}

/* ---------- Issue text ---------- */
/** Inside a code block only a backtick could end the block. */
const plain=s=>String(s).replace(/`/g,"'").replace(/@/g,'(at)');
const block=a=>'```text\n'+a.map(plain).join('\n')+'\n```\n';
const time=t=>new Date(t*1000).toISOString().slice(0,16).replace('T',' ')+' UTC';
const uniq=(rows,k)=>[...new Set(rows.map(r=>r[k]))].sort().reverse().slice(0,8).join(', ')||'-';
function common(list,n){
	const c=new Map();
	for(const x of list)if(x)c.set(x,(c.get(x)||0)+1);
	return [...c].sort((a,b)=>b[1]-a[1]).slice(0,n).map(x=>x[0]+' ('+x[1]+')').join(', ')||'-';}

function title(p){
	const t=TYPES.get(p.type)+(p.feature?' ['+label(p.feature)+']':'')+': '+p.msg.replace(/(?:[a-z][a-z0-9+.-]*:)?\/\/\S+|\bwww\.\S+|\b[\w-]+(?:\.[\w-]+)*\.(?:com|net|org)\b\S*/gi,'[link]');
	return [...plain(t).replace(/#(?=\d)/g,'# ').replace(/</g,'‹').replace(/>/g,'›')].slice(0,160).join('');}

function text(p,rows){
	const sets=rows.map(r=>r.features?r.features.split(','):[]),all=(sets[0]||[]).filter(k=>sets.every(s=>s.includes(k)));
	return 'Reported automatically by Velocity.\n\n'+block(['Problem: '+TYPES.get(p.type),'Message: '+p.msg,'File: '+(p.file||'-'),'Page: '+(p.page||'-'),'Browser: '+(p.browser||'-'),
		'Feature: '+(p.feature?label(p.feature):'-'),
		'Fixed on the site automatically: '+(p.fixed?`yes, on ${p.fixed} of ${p.sites} sites`:'no'),`Sites affected: ${p.sites} (${p.nets} networks)`,
		'Velocity versions: '+uniq(rows,'ver'),'WordPress versions: '+uniq(rows,'wp'),'PHP versions: '+uniq(rows,'php'),'First seen: '+time(p.first),'Last seen: '+time(p.last)])
		+`\n**Common to these sites** (the latest ${rows.length})\n\n`+block(['Features on at all of them: '+(all.map(label).join(', ')||'-'),
		'Most common plugins: '+common(rows.flatMap(r=>JSON.parse(r.plugins)),12),'Themes: '+common(rows.map(r=>r.theme),6)])+'\nvelocity-id:'+p.id;}

/* ---------- GitHub ---------- */
/** Answers {s:status, j:data on success, w:seconds GitHub asks to wait}. Status 0 means nobody knows whether it worked. */
async function gh(env,method,path,body){
	try{
		const r=await fetch('https://api.github.com/repos/'+env.REPO+'/issues'+path,{method,redirect:'manual',signal:AbortSignal.timeout(7000),body:body&&JSON.stringify(body),
			headers:{Authorization:'Bearer '+env.GITHUB_TOKEN,Accept:'application/vnd.github+json','X-GitHub-Api-Version':'2022-11-28','User-Agent':'velocity-reports','Content-Type':'application/json'}});
		if(r.ok)return {s:r.status,j:await r.json(),w:0};
		await r.body?.cancel();
		const h=k=>+r.headers.get(k)||0,none=r.headers.get('x-ratelimit-remaining')==='0';
		return {s:r.status,w:Math.min(DAY,Math.max(h('retry-after'),none?h('x-ratelimit-reset')-Date.now()/1000:0)),limit:none||h('retry-after')>0};}
	catch{return {s:0,w:0};}}

/** Labels are nice to have. When they are the reason for a refusal, it works without them. */
async function create(env,body){
	const r=await gh(env,'POST','',body);
	return !r.limit&&(r.s===422||r.s===403)?gh(env,'POST','',{...body,labels:undefined}):r;}

/** 2, 5, 10, 25, 50, 100, 250 ... */
function milestone(n){
	for(let p=1;;p*=10)for(const k of [1,2.5,5])if(Math.floor(p*k)>n)return Math.floor(p*k);}

/** Brings one problem to GitHub. Returns the new values of its row. */
async function sync(env,p,now,day){
	const db=env.DB,free={busy:0,tries:p.tries-1},rows=(await db.prepare('SELECT * FROM sightings WHERE problem=? ORDER BY last DESC LIMIT 50').bind(p.id).all()).results;
	const top=Math.max(0,...rows.map(r=>r.vnum)),done={done:1,issue:p.issue,ver:Math.max(p.ver,top),next:milestone(p.sites)};
	// Rows from before the rules became stricter may still wait.
	if(!real(p))return done;
	// A refused text concerns this problem only and waits a day. Everything else would hit the next one too.
	const fail=(r,tries)=>r.s===400||r.s===422?{busy:now+DAY,tries}:{busy:0,tries,wait:Math.ceil(now+Math.max(PAUSE,r.w)),status:r.s};
	if(!p.issue){
		const take=(k,max)=>db.prepare('INSERT INTO meta(k,n) VALUES(?1,1) ON CONFLICT(k) DO UPDATE SET n=n+1 WHERE n<?2 RETURNING n').bind(k,max).first(),give=(...k)=>db.prepare('UPDATE meta SET n=n-1 WHERE k IN(?,?)').bind(k[0],k[1]||'').run();
		// Anybody can claim a proven fault. Without a second network, one sender must not use up the issues of the day.
		const own=p.nets<2&&rows[0]?'q:'+day+':i:'+rows[0].net:'';
		if(own&&!await take(own,ALONE))return {busy:now+DAY,tries:p.tries-1};
		if(!await take('n:'+day,PER_DAY)){
			if(own)await give(own);
			return free;}
		let r,tries=1;
		// An earlier attempt ended without an answer. The issue may exist, so look before making a second one.
		if(p.tries>1){
			r=await gh(env,'GET','?state=all&sort=created&per_page=50');
			const i=r.j?.find(i=>i.body?.trimEnd().endsWith('velocity-id:'+p.id)&&['OWNER','MEMBER','COLLABORATOR'].includes(i.author_association));
			if(i)return {...done,issue:i.number};}
		if(!r||r.j){
			r=await create(env,{title:title(p),body:text(p,rows),labels:['velocity-report',OTHER.test(p.file)&&!OWN.test(p.file)?'conflict':'bug']});
			if(r.j)return {...done,issue:r.j.number};
			tries=r.s&&r.s<500?0:1;}
		await give('n:'+day,own);
		return fail(r,tries);}
	const at='/'+p.issue,i=await gh(env,'GET',at);
	if([301,404,410].includes(i.s)){
		// A token without access gets the same answer. Only when the list still works is this one issue gone.
		const r=await gh(env,'GET','?per_page=1');
		return r.j?{...done,issue:-1}:fail(r,0);}
	if(!i.j)return fail(i,0);
	const closed=i.j.state==='closed';
	if(closed&&top<=p.ver)return done;
	const body={body:text(p,rows)};
	if(closed)body.state='open';
	let r=await gh(env,'PATCH',at,body);
	if(r.j&&closed)r=await gh(env,'POST',at+'/comments',{body:'Still happening in '+rows.find(x=>x.vnum===top).ver+'.'});
	return r.j?done:fail(r,0);}

/** Runs after the reply. Each waiting problem is taken by one request only. */
async function work(env,now,day,meta){
	if(!env.GITHUB_TOKEN||meta.wait>now)return;
	const db=env.DB,end=Date.now()+8000;
	const rows=(await db.prepare('UPDATE problems SET busy=?1,tries=tries+1 WHERE id IN(SELECT id FROM problems WHERE todo>0 AND todo>?2 AND busy<=?3 ORDER BY todo DESC,nets DESC LIMIT 3) RETURNING *').bind(now+STALE,meta.opened<PER_DAY?0:1,now).all()).results;
	let wait=0;
	for(const p of rows){
		const x=wait||Date.now()>end?{busy:0,tries:p.tries-1}:await sync(env,p,now,day);
		if(x.wait){
			wait=x.wait;
			log('github',{status:x.status,wait:wait-now});
			await db.prepare("INSERT INTO meta(k,n) VALUES('wait',?1) ON CONFLICT(k) DO UPDATE SET n=max(n,?1)").bind(wait).run();}
		// Reports may have come in meanwhile, so the row is checked against its current numbers.
		if(x.done)await db.prepare('UPDATE problems SET busy=0,tries=0,issue=?2,ver=?3,next=?4,todo=CASE WHEN ?2>0 AND sites>=?4 THEN 2 ELSE 0 END WHERE id=?1').bind(p.id,x.issue,x.ver,x.next).run();
		else await db.prepare('UPDATE problems SET busy=?2,tries=?3 WHERE id=?1').bind(p.id,x.busy,x.tries).run();}}

/** Forgets what nobody has seen for 180 days. */
async function clean(db,now,day){
	const old=now-180*DAY;
	await db.batch([db.prepare('DELETE FROM sightings WHERE (problem,site) IN(SELECT problem,site FROM sightings WHERE last<? LIMIT 200)').bind(old),
		db.prepare('DELETE FROM problems WHERE id IN(SELECT id FROM problems WHERE issue=0 AND last<? LIMIT 200)').bind(old),
		db.prepare("DELETE FROM meta WHERE (k>='n:' AND k<?1) OR (k>='q:' AND k<?2)").bind('n:'+day,'q:'+day)]);}

const later=p=>p.catch(e=>log('later',{error:e.message}));

export default {
	async fetch(q,env,ctx){
		const path=new URL(q.url).pathname,get=q.method==='GET'||q.method==='HEAD';
		if(path==='/'&&get)return new Response('This address collects anonymous problem reports from the Velocity plugin for WordPress.\n',{headers:{'Content-Type':'text/plain; charset=utf-8'}});
		if(path!=='/report'&&path!=='/')return reply(404,'not found');
		if(path==='/'||q.method!=='POST')return reply(405,'method not allowed',{Allow:path==='/'?'GET, HEAD':'POST'});
		try{
			// One IPv6 customer owns a whole /64, so single addresses would not limit anything.
			const ip=q.headers.get('cf-connecting-ip')||'',id=ip.includes(':')?prefix(ip,4):ip;
			const allowed=async delta=>!env.LIMIT||(await env.LIMIT.limit({key:id,delta})).success;
			if(!await allowed(1))return reply(429,'too many reports');
			if(!/^application\/json\b/i.test(q.headers.get('content-type')||''))return reply(400,'json expected');
			const raw=await read(q);
			if(!raw)return reply(413,'too large');
			const r=parse(raw);
			if(!r)return reply(400,'invalid report');
			if(!r.items.length)return reply(202);
			// Each item costs database writes, so it counts like a request.
			if(r.items.length>1&&!await allowed(r.items.length-1))return reply(429,'too many reports');
			const now=Math.floor(Date.now()/1000),day=new Date(now*1000).toISOString().slice(0,10),meta=await store(env.DB,r,await network(env.DB,ip),now,day);
			if(!meta)return reply(429,'too many reports');
			ctx.waitUntil(later(work(env,now,day,meta)));
			if(Math.random()<0.005)ctx.waitUntil(later(clean(env.DB,now,day)));
			return reply(202);}
		catch(e){
			log('report',{error:e.message});
			return reply(503,'try again later');}}};
