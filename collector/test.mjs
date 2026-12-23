/* Tests worker.js in the real Workers runtime with a real D1 database and a pretended GitHub. Nothing leaves this computer.
   Run: npm install miniflare (anywhere), then MINIFLARE=/path/to/node_modules/miniflare node test.mjs */
import {readFileSync,existsSync} from 'node:fs';
import {createRequire} from 'node:module';
import {fileURLToPath,pathToFileURL} from 'node:url';

const here=fileURLToPath(new URL('.',import.meta.url)),need=createRequire(import.meta.url);
const lib=await import(process.env.MINIFLARE?pathToFileURL(need.resolve(process.env.MINIFLARE)).href:'miniflare');
const {Miniflare,convertV4MiniflareOptions:v4=x=>x}=lib.Miniflare?lib:lib.default;
const worker=readFileSync(here+'worker.js','utf8'),schema=readFileSync(here+'schema.sql','utf8'),config=JSON.parse(readFileSync(here+'wrangler.jsonc','utf8').replace(/^\s*\/\/.*$/gm,''));
const DAY=86400,today=()=>new Date().toISOString().slice(0,10),secs=()=>Math.floor(Date.now()/1000);
let ok=0;
const bad=[],open=[];

/* Counts database rows, waits for the work after the reply, and lets a test switch the token or break the database. */
const wrapper=`import w from './worker.js';
export default {async fetch(q,env){
	const h=k=>q.headers.get('x-test-'+k),n={reads:0,writes:0,queries:0},waits=[];
	const add=r=>{for(const x of [].concat(r)){n.reads+=x.meta.rows_read;n.writes+=x.meta.rows_written;}return r;};
	const st=s=>({s,bind:(...a)=>st(s.bind(...a)),run:async()=>{n.queries++;return add(await s.run());},all:async()=>{n.queries++;return add(await s.all());},first:async()=>{n.queries++;return add(await s.all()).results[0]??null;}});
	const DB=h('broken')?{prepare(){throw new Error('D1_ERROR: broken');},batch(){throw new Error('D1_ERROR: broken');}}:{prepare:s=>st(env.DB.prepare(s)),batch:async a=>{n.queries++;return add(await env.DB.batch(a.map(x=>x.s)));}};
	const random=Math.random;
	if(h('clean'))Math.random=()=>0;
	const r=await w.fetch(q,{...env,DB,GITHUB_TOKEN:h('token')==='none'?undefined:'secret-token'},{waitUntil:p=>waits.push(p)});
	Math.random=random;
	await Promise.all(waits);
	const x=new Response(r.body,r);
	for(const k in n)x.headers.set('x-'+k,n[k]);
	return x;}};`;

class GitHub{
	constructor(){this.issues=new Map();this.calls=[];this.next=1;this.rule=null;this.wrong=[];}
	made(){return this.calls.filter(c=>c.method==='POST'&&c.path==='').length;}
	issue(n=1){return this.issues.get(n);}
	async answer(q){
		const u=new URL(q.url),text=await q.text(),c={method:q.method,path:u.pathname.replace('/repos/narendersinghh/velocity/issues',''),query:u.search,body:text?JSON.parse(text):null};
		const h=k=>q.headers.get(k);
		if(u.origin!=='https://api.github.com'||h('authorization')!=='Bearer secret-token'||h('accept')!=='application/vnd.github+json'||h('x-github-api-version')!=='2022-11-28'||h('user-agent')!=='velocity-reports')this.wrong.push(q.method+' '+q.url);
		this.calls.push(c);
		await new Promise(r=>setTimeout(r,Math.random()*15));
		const own=this.rule&&await this.rule(c,this);
		if(own)return own;
		const json=(x,s=200)=>Response.json(x,{status:s,headers:{'x-ratelimit-remaining':'4000','x-ratelimit-reset':String(secs()+3500)}});
		if(c.path===''&&c.method==='POST'){
			const i={number:this.next++,state:'open',title:c.body.title,body:c.body.body,labels:(c.body.labels||[]).map(name=>({name})),comments:[],author_association:'OWNER'};
			this.issues.set(i.number,i);
			return json(i,201);}
		if(c.path==='')return json([...this.issues.values()].reverse());
		const i=this.issues.get(+c.path.split('/')[1]);
		if(!i)return json({message:'Not Found'},404);
		if(c.path.endsWith('/comments')){i.comments.push(c.body.body);return json({},201);}
		if(c.method==='PATCH'){
			if(c.body.labels)i.labels=c.body.labels.map(name=>({name}));
			for(const k of ['body','state','title'])if(c.body[k])i[k]=c.body[k];}
		return json(i);}}

async function make(extra={}){
	const git=new GitHub();
	const mf=new Miniflare(v4({name:'velocity-reports',modules:[{type:'ESModule',path:'wrap.mjs',contents:wrapper},{type:'ESModule',path:'worker.js',contents:worker}],compatibilityDate:config.compatibility_date,bindings:config.vars,d1Databases:{DB:'test'},outboundService:q=>git.answer(q),...extra}));
	open.push(mf);
	const db=await mf.getD1Database('DB');
	const load=()=>db.batch(schema.replace(/^--.*$/gm,'').split(';').filter(s=>s.trim()).map(s=>db.prepare(s)));
	await load();
	const sql=async(s,...a)=>(await db.prepare(s).bind(...a).all()).results;
	const send=async(body,o={})=>{
		const h={'content-type':'application/json','cf-connecting-ip':o.ip||'198.51.100.7'};
		for(const k of ['token','clean','broken'])if(o[k])h['x-test-'+k]=o[k];
		const r=await mf.dispatchFetch('http://x'+(o.path||'/report'),{method:o.method||'POST',headers:{...h,...o.headers},body:o.method==='GET'?undefined:typeof body==='string'||body instanceof Uint8Array||body instanceof ReadableStream?body:JSON.stringify(body),duplex:'half'});
		const text=await r.text();
		let json=null;
		try{json=JSON.parse(text);}catch{}
		return {status:r.status,text,json,type:r.headers.get('content-type'),allow:r.headers.get('allow'),writes:+r.headers.get('x-writes'),reads:+r.headers.get('x-reads'),queries:+r.headers.get('x-queries')};};
	return {mf,git,sql,send,load};}

const site=n=>n.toString(16).padStart(32,'a'),ip=n=>`10.${n>>8}.${n&255}.9`;
// A real fault, and the same one as a visitor's browser reports it, which proves nothing.
const thing=(o={})=>({type:'js',msg:'Uncaught TypeError: x is not a function',file:'[site]/wp-content/plugins/akismet/a.js:12',page:'Home page',browser:'Chrome 143, phone',by:'velocity',feature:'defer_js',label:'',fixed:0,...o});
const hint=(o={})=>thing({by:'',feature:'',...o});
const report=(n,items,o={})=>({v:1,site:site(n),velocity:'0.1.0',wp:'7.1.6',php:'8.3',theme:'Twenty Twenty-One 2.9',features:['page_cache','defer_js'],plugins:['Akismet 5.3','2 not on WordPress.org'],items:[].concat(items),...o});

const parts={
	async contract(t){
		const {send,sql,git}=await make();
		let r=await send('',{method:'GET',path:'/'});
		t('GET / explains itself',r.status===200&&/^text\/plain/.test(r.type)&&r.text.length<200);
		r=await send('',{method:'GET'});
		t('GET /report is 405',r.status===405&&r.allow==='POST'&&r.json.ok===false);
		t('POST / is 405',(await send({},{path:'/'})).status===405);
		for(const p of ['/problems','/report/','/admin','/report/1'])t('404 for '+p,(await send({},{path:p})).status===404);
		r=await send(report(1,thing()));
		t('valid report is 202 {"ok":true}',r.status===202&&r.text==='{"ok":true}'&&/json/.test(r.type));
		const no=async(name,x,o)=>{const a=await send(x,o);t('400: '+name,a.status===400&&a.json?.ok===false,a.status);};
		await no('not JSON','{"v":1,');
		await no('empty body','');
		await no('null','null');
		await no('array','[]');
		await no('broken UTF-8',new Uint8Array([0x7b,0x22,0xff,0xfe,0x22,0x7d]));
		await no('other content type',report(1,thing()),{headers:{'content-type':'text/plain'}});
		await no('wrong v',report(1,thing(),{v:2}));
		for(const s of ['ABCDEF0123456789','abc','g'.repeat(32),'a'.repeat(41),5,null])await no('site '+s,report(1,thing(),{site:s}));
		for(const v of ['1','1.x','v1.0','0.1.0<b>','0.1.0-www.example.com',1,'1.0.0-'+'a'.repeat(40)])await no('velocity '+v,report(1,thing(),{velocity:v}));
		await no('wp',report(1,thing(),{wp:'seven'}));
		await no('php',report(1,thing(),{php:[8]}));
		await no('long theme',report(1,thing(),{theme:'x'.repeat(81)}));
		await no('plugins not a list',report(1,thing(),{plugins:'Akismet'}));
		await no('no items',report(1,[]));
		await no('11 items',report(1,Array.from({length:11},(_,i)=>thing({msg:'m'+i}))));
		const wrong=[{type:'evil'},{type:'__proto__'},{msg:''},{msg:'\u200b\u202e'},{msg:5},{msg:'x'.repeat(301)},{file:'x'.repeat(201)},{file:null},{page:'x'.repeat(81)},{by:'site'},{by:1},{feature:'Defer-JS'},{fixed:2},{fixed:true},{fixed:'1'}];
		for(const w of wrong)await no('only item with '+JSON.stringify(w).slice(0,40),report(1,thing(w)));
		await no('items of other types',report(1,[null,5,'x',[]]));
		const before=(await sql('SELECT count(*) n FROM problems'))[0].n;
		r=await send(report(1,[...wrong.slice(0,9).map(w=>thing(w)),thing({msg:'the good one'})]));
		t('bad items are dropped, the good one stays',r.status===202&&(await sql('SELECT count(*) n FROM problems'))[0].n===before+1);
		r=await send(report(2,thing({msg:'m'}),{wp:'7.1.6-alpha-65696',features:['page_cache','Bad-Key','x'.repeat(31),7],theme:'not on WordPress.org'}));
		const s=(await sql('SELECT * FROM sightings WHERE site=?',site(2)))[0];
		t('long WordPress test version accepted',r.status===202&&s.wp==='7.1.6-alpha-65696');
		t('unknown feature forms removed',s.features==='page_cache');
		t('plugin names without version and without the count of private ones',s.plugins==='["Akismet"]',s.plugins);
		t('300 characters outside the basic plane fit',(await send(report(3,thing({msg:'😀'.repeat(300)})))).status===202);
		r=await send(JSON.stringify(report(1,thing())).padEnd(16384,' '));
		t('16384 bytes accepted',r.status===202,r.status);
		t('16385 bytes is 413',(await send(JSON.stringify(report(1,thing())).padEnd(16385,' '))).status===413);
		let sent=0;
		const stream=new ReadableStream({pull(c){if(sent>60000)return c.close();sent+=8192;c.enqueue(new Uint8Array(8192).fill(32));}});
		r=await send(stream);
		t('long body without a length is 413',r.status===413&&r.json.ok===false,r.status);
		t('answers never show data',(await send('',{method:'GET',path:'/report?list=1'})).status===405);},

	/* Everything that is not a fault somebody can fix: accepted, so the plugin does not send it again, and forgotten. */
	async dropped(t){
		const {send,git,sql}=await make(),own='wp-content/plugins/velocity/inc/css.php:12';
		const rows=async()=>(await sql('SELECT (SELECT count(*) FROM problems)+(SELECT count(*) FROM sightings)+(SELECT count(*) FROM meta) n'))[0].n;
		const js=['Script error.','script error','Uncaught Script error.','Uncaught (in promise) TypeError: Failed to fetch','TypeError: Failed to fetch (api.example.com)','Uncaught (in promise) TypeError: Load failed','Uncaught (in promise) TypeError: NetworkError when attempting to fetch resource.','AxiosError: Network Error','TypeError: Network request failed','TypeError: The network connection was lost.','TypeError: The Internet connection appears to be offline.','TypeError: cancelled','Uncaught (in promise) Error: timeout of 5000ms exceeded','Timeout (h)','[object Object]','Uncaught (in promise) undefined',
			'Uncaught (in promise) AbortError: The user aborted a request.',"Uncaught (in promise) NotAllowedError: play() failed because the user didn't interact with the document first.",'ResizeObserver loop completed with undelivered notifications.','GET https://ads.example/a.js net::ERR_BLOCKED_BY_CLIENT','Could not load https://stats.example/a.js','Could not load a file',
			'Uncaught TypeError: x is null at chrome-extension://abc/content.js','Uncaught Error: Extension context invalidated.','Error: Could not establish connection. Receiving end does not exist.','Error: Object Not Found Matching Id:3, MethodName:update','Warning: something is deprecated'];
		const all=[['visitor error',hint()],['visitor error without file',hint({file:''})],['error of a visitor with a feature',thing({by:''})],['script error without file',thing({file:''})],['script error without feature',thing({feature:''})],['file of an extension',thing({file:'moz-extension://abc/content.js:1'})],...js.map(msg=>['js: '+msg,thing({msg})]),
			['conflict of 0.1.0',hint({type:'conflict',msg:'WP Rocket is active and does the same job as Velocity.',file:'',page:'',browser:''})],['conflict that claims proof',thing({type:'conflict'})],['freeze',thing({type:'freeze',msg:'Scripts block the page for longer: 100 ms before, 900 ms now.'})],
			...['layout','shift','links','controls','load'].flatMap(type=>[[type+' of 0.1.0 without file',thing({type,file:''})],[type+' without feature',thing({type,file:'Element: nav',feature:''})],[type+' with an empty element',thing({type,file:'Element:'})],[type+' with no real name',thing({type,file:'Inline script'})],[type+' without proof',hint({type,file:'Element: nav'})]]),
			['PHP crash of another plugin',thing({type:'php',file:'wp-content/plugins/akismet/a.php:3'})],['PHP crash of a similar name',thing({type:'php',file:'wp-content/plugins/velocity-slider/a.php:3'})],['PHP crash of a theme called velocity',thing({type:'php',file:'wp-content/themes/velocity/a.php:3'})],['PHP crash without file',thing({type:'php',file:''})],['PHP crash without proof',hint({type:'php',file:own})],['PHP warning',thing({type:'php',msg:'PHP Warning:  Undefined variable',file:own})]];
		for(const [n,[name,x]] of all.entries()){
			const r=await send(report(n+1,x),{ip:ip(n)});
			t('dropped without a trace: '+name,r.status===202&&r.text==='{"ok":true}'&&r.queries===0&&await rows()===0,r.status+' '+r.queries);}
		for(let n=0;n<4;n++)await send(report(300+n,[hint(),hint({type:'conflict',file:''}),thing({type:'freeze'})]),{ip:ip(300+n)});
		t('also from 4 sites in 4 networks',await rows()===0&&git.calls.length===0);
		const r=await send(report(1,[...all.slice(0,9).map(a=>a[1]),thing({msg:'the real one'})]));
		t('next to 9 dropped ones the real one is stored',r.status===202&&(await sql('SELECT msg FROM problems')).map(p=>p.msg).join()==='the real one'&&git.issues.size===1);
		t('and only that one uses the quota',(await sql("SELECT n FROM meta WHERE k LIKE 'q:%' AND k NOT LIKE '%:i:%'")).map(m=>m.n).join()==='1');},

	async kept(t){
		const {send,git,sql}=await make();
		const all=[['bug',{file:'Inline script'}],['bug',{msg:'Uncaught ReferenceError: jQuery is not defined',file:'[site]/wp-includes/js/jquery/ui/core.min.js:1'}],['bug',{file:'/wp-content/plugins/velocity/assets/delay.min.js:1'}],['conflict',{}],['conflict',{file:'wp-content/plugins/[custom]/a.js:1'}],['conflict',{file:'wp-content/plugins/velocity-slider/a.js:1'}],['conflict',{file:'wp-content/themes/velocity/a.js:1'}],['conflict',{file:'wp-content/mu-plugins/[custom]/a.js:1'}],
			['bug',{msg:'Could not load [site]',file:'Inline script'}],['bug',{msg:'Could not load https://cdn.[site]/wp-includes/js/a.js',file:'wp-includes/js/a.js'}],['bug',{msg:'Uncaught (in promise) TypeError: Failed to fetch dynamically imported module: [site]',file:'Inline script'}],['bug',{msg:'Uncaught ReferenceError: Notice is not defined',file:'Inline script'}],['bug',{msg:'Uncaught TypeError: undefined is not a function',file:'Inline script'}],
			['bug',{type:'php',msg:'Uncaught TypeError: count(): Argument #1 must be of type Countable',file:'/wp-content/plugins/velocity/inc/css.php:12',feature:''}],['bug',{type:'php',msg:'Allowed memory size of 134217728 bytes exhausted',file:'wp-content/plugins/velocity-main/inc/css.php:12',feature:'unused_css',fixed:1}],
			['bug',{type:'layout',msg:'The page looks different: 12% of its elements changed size or style.',file:'Missing styles: .menu, .menu li'}],['bug',{type:'shift',msg:'The page jumps while loading: layout shift went from 0.02 to 0.41.',file:'Element: main>img'}],['bug',{type:'links',msg:'1 link cannot be clicked: "…".',file:'Element: nav a'}],['bug',{type:'controls',msg:'1 menu or button does not respond to a click: "…".',file:'Element: button.menu'}],['bug',{type:'load',msg:'2 images cannot be loaded: a.jpg.',file:'Element: main>img'}]];
		for(const [n,[want,x]] of all.entries()){
			await send(report(n+1,thing(x)),{ip:ip(n)});
			const i=git.issue(n+1),got=i&&i.labels.map(l=>l.name).join();
			t('kept as '+want+': '+JSON.stringify(x),got==='velocity-report,'+want,got);
			await sql("DELETE FROM meta WHERE k LIKE 'n:%'");}
		const php=git.issue(14);
		t('a crash without a feature is worded right',php?.title.startsWith('PHP error: Uncaught TypeError')&&/\nFeature: -\n/.test(php.body),php?.title);
		t('no issue talks about missing proof',![...git.issues.values()].some(i=>/proven/i.test(i.title+i.body)));},

	/* The live database has rows from before these rules. */
	async before(t){
		const {send,git,sql}=await make(),nudge=()=>send(report(9,thing({msg:'known'})),{ip:ip(9)});
		await nudge();
		await send(report(1,[thing({msg:'visitor'}),thing({msg:'two plugins'}),thing({msg:'no file'})]),{token:'none'});
		await sql("UPDATE problems SET proven=0,feature='',sites=5,nets=5 WHERE msg='visitor'");
		await sql("UPDATE problems SET type='conflict',proven=0,feature='',file='' WHERE msg='two plugins'");
		await sql("UPDATE problems SET type='links',file='' WHERE msg='no file'");
		await sql("UPDATE sightings SET proven=0,last=last-90000 WHERE site=?",site(1));
		await nudge();
		t('old waiting rows that are not real get no issue',git.issues.size===1&&(await sql('SELECT count(*) n FROM problems WHERE todo>0 OR busy>0'))[0].n===0,git.issues.size);
		await send(report(2,thing({msg:'visitor'})),{ip:ip(2)});
		const p=(await sql("SELECT * FROM problems WHERE msg='visitor'"))[0];
		t('proven later: issue with its feature',git.issues.size===2&&p.proven===1&&p.feature==='defer_js'&&p.issue===2,JSON.stringify(p));},


	async sample(t){
		if(!process.env.PAYLOAD){console.log('  (no PAYLOAD given, real sample skipped)');return;}
		const {send,git,sql}=await make(),d=JSON.parse(readFileSync(process.env.PAYLOAD,'utf8'));
		const r=await send(d),want=d.items.filter(i=>i.by==='velocity'&&i.file&&!['conflict','freeze'].includes(i.type)).map(i=>i.msg).sort().join('|'),got=(await sql('SELECT msg FROM problems')).map(p=>p.msg).sort().join('|');
		t('real sample from the plugin is accepted',r.status===202,r.status);
		t('only its real problems are stored',got===want,got);
		t('and become issues, at most 3 a day from one network',git.issues.size===Math.min(3,want?want.split('|').length:0),git.issues.size);
		if(process.env.SHOW)for(const i of git.issues.values())console.log(i.title+'\n'+i.body+'\n');},

	async merge(t){
		const {send,git,sql}=await make();
		const same=[thing(),thing({file:'https://shop.example/wp-content/plugins/akismet/a.js?ver=5.3:99'}),thing({file:'//cdn.example/blog/wp-content/plugins/akismet/a.js:1:20'}),thing({file:'/wp-content/plugins/akismet/a.js#x'})];
		for(const [n,x] of same.entries())await send(report(n+1,x),{ip:ip(n)});
		let p=await sql('SELECT * FROM problems');
		t('host, query and line do not change the id',p.length===1&&p[0].sites===4&&p[0].nets===4,JSON.stringify(p.map(x=>[x.id,x.sites])));
		t('one issue for it',git.made()===1);
		await send(report(9,[thing({msg:'Failed after 15 ms in "header one"'}),thing({msg:"Failed after 2 ms in 'other'"}),thing({msg:'Failed after 1,200.5 ms in “x”'})]),{ip:ip(9)});
		p=await sql("SELECT * FROM problems WHERE msg LIKE 'Failed%'");
		t('numbers and quoted parts do not matter, one site counts once',p.length===1&&p[0].sites===1);
		await send(report(9,[thing({msg:"Can't find it"}),thing({msg:"Can't lose it"}),thing({type:'load',msg:"Can't find it"}),thing({msg:"Can't find it",file:'b.js'})]),{ip:ip(9)});
		t('different text, type or file stay apart',(await sql("SELECT * FROM problems WHERE msg LIKE 'Can%'")).length===4);
		t('id is 20 hex characters',p[0].id.length===20&&/^[0-9a-f]+$/.test(p[0].id));},

	async networks(t){
		const {send,git,sql}=await make(),seen=async()=>{const p=(await sql('SELECT sites,nets FROM problems'))[0];return p.sites+' '+p.nets;};
		await send(report(1,thing()),{ip:'203.0.113.1'});
		t('one site is enough for an issue',git.made()===1);
		for(let n=2;n<4;n++)await send(report(n,thing()),{ip:'203.0.113.'+n});
		t('3 sites in one network',await seen()==='3 1',await seen());
		for(const n of [1,2,3])for(const k of [5,6,7])await send(report(n,thing(),{velocity:'0.1.'+k}),{ip:ip(20+k)});
		t('known sites from new networks do not count as networks',await seen()==='3 1',await seen());
		await send(report(4,thing()),{ip:ip(1)});
		t('a new site in a new network does',await seen()==='4 2',await seen());
		t('still one issue',git.made()===1);
		t('every GitHub call had the right address and headers',git.wrong.length===0,git.wrong[0]);},

	async failures(t){
		const {send,git,sql}=await make();
		await send(report(1,thing()),{token:'none'});
		t('no token: stored, GitHub not called',git.calls.length===0&&(await sql('SELECT todo FROM problems'))[0].todo===1);
		await send(report(1,thing()));
		t('token added: the waiting problem gets its issue',git.made()===1&&/x is not a function/.test(git.issue().title));
		const wait=async()=>(await sql("SELECT n FROM meta WHERE k='wait'"))[0]?.n-secs(),reset=()=>sql("UPDATE meta SET n=0 WHERE k='wait'");
		let n=10;
		for(const [name,s,h,min] of [['500',500,{},1800],['401',401,{},1800],['403 with retry-after 7200',403,{'retry-after':'7200'},7200],['403 with a used up limit',403,{'x-ratelimit-remaining':'0','x-ratelimit-reset':String(secs()+3000)},2990],['429 with retry-after 5',429,{'retry-after':'5'},1800],['404 for the repository',404,{},1800]]){
			const had=git.made(),real=git.issues.size,word=String.fromCharCode(97+n);
			git.rule=()=>Response.json({message:'no'},{status:s,headers:h});
			const r=await send(report(n,[thing({msg:'fail '+word+' a'}),thing({msg:'fail '+word+' b'})]),{ip:ip(n)});
			const w=await wait(),tried=git.made()-had;
			t(name+': reply is still 202, waits long enough',r.status===202&&w>=min-5&&w<=min+60,w);
			t(name+': stops after the first problem',tried===(s===403&&!h['retry-after']&&!h['x-ratelimit-remaining']?2:1),tried);
			git.rule=null;
			await send(report(n+1,thing({msg:'fail '+word+' b'})),{ip:ip(n+1)});
			t(name+': no calls while waiting',git.issues.size===real);
			await reset();
			await send(report(n+1,thing({msg:'fail '+word+' b'})),{ip:ip(n+1)});
			t(name+': both issues afterwards, none lost, none twice',git.issues.size===real+2,git.issues.size-real);
			await sql("DELETE FROM meta WHERE k LIKE 'n:%'");
			n+=3;}
		const real=git.issues.size;
		git.rule=c=>c.method==='POST'&&c.body.labels?Response.json({},{status:n%2?422:403}):null;
		await send(report(50,thing({msg:'no labels x'})),{ip:ip(50)});
		n++;
		await send(report(50,thing({msg:'no labels y'})),{ip:ip(50)});
		t('labels refused with 422 and 403: made without labels',git.issues.size===real+2&&git.issue(real+1).labels.length===0);
		git.rule=c=>c.method==='POST'&&/refused/.test(c.body.title)?Response.json({},{status:422}):null;
		await send(report(51,[thing({msg:'refused text'}),thing({msg:'fine text'})]),{ip:ip(51)});
		t('one refused text does not stop the others',git.issues.size===real+3&&(await wait())<=0);
		t('the refused one waits a day and is not lost',(await sql("SELECT busy,todo FROM problems WHERE msg='refused text'"))[0].busy>secs()+DAY-60);
		git.rule=null;
		await sql('UPDATE problems SET busy=0');
		await send(report(51,thing({msg:'fine text'})),{ip:ip(51)});
		t('and is tried again later',git.issues.size===real+4);
		t('failed attempts gave their place back',(await sql('SELECT n FROM meta WHERE k=?','n:'+today()))[0].n===4,JSON.stringify(await sql("SELECT * FROM meta WHERE k LIKE 'n:%'")));
		t('the token is stored nowhere',!JSON.stringify([await sql('SELECT * FROM meta'),await sql('SELECT * FROM problems')]).includes('secret-token'));},

	async uncertain(t){
		const {send,git,sql}=await make();
		// GitHub makes the issue, but its answer is an error, as with a timeout.
		git.rule=async(c,g)=>{
			if(c.method!=='POST')return null;
			g.rule=null;
			await g.answer(new Request('https://api.github.com/repos/narendersinghh/velocity/issues',{method:'POST',body:JSON.stringify(c.body),headers:{authorization:'Bearer secret-token',accept:'application/vnd.github+json','x-github-api-version':'2022-11-28','user-agent':'velocity-reports'}}));
			return Response.json({},{status:502});};
		await send(report(1,thing()));
		t('answer lost: not marked as done',git.issues.size===1&&(await sql('SELECT issue FROM problems'))[0].issue===0);
		git.issues.set(99,{...git.issue(1),number:99,author_association:'NONE'});
		await sql("UPDATE meta SET n=0 WHERE k='wait'");
		await send(report(2,thing()),{ip:ip(2)});
		t('next time the existing issue is found, not a copy by a stranger',git.issues.size===2&&(await sql('SELECT issue FROM problems'))[0].issue===1,JSON.stringify(await sql('SELECT issue FROM problems')));
		await send(report(3,thing({msg:'worker died'})),{ip:ip(3),token:'none'});
		await sql('UPDATE problems SET busy=?,tries=1 WHERE issue=0',secs()+200);
		await send(report(2,thing()),{ip:ip(2)});
		t('a taken row is left alone',git.issues.size===2);
		await sql('UPDATE problems SET busy=? WHERE issue=0',secs()-1);
		await send(report(2,thing()),{ip:ip(2)});
		t('a row whose request died is taken over',git.issues.size===3);},

	async timeout(t){
		const {send,git,sql}=await make();
		git.rule=async(c,g)=>{
			if(c.method!=='POST')return null;
			g.issues.set(1,{number:1,state:'open',title:c.body.title,body:c.body.body,labels:[],comments:[],author_association:'OWNER'});
			await new Promise(r=>setTimeout(r,9000));
			return Response.json({number:1},{status:201});};
		const r=await send(report(1,thing()));
		const p=(await sql('SELECT issue,tries,todo FROM problems'))[0];
		t('GitHub does not answer: given up after 7 seconds, still waiting',r.status===202&&p.issue===0&&p.tries===1&&p.todo===1,JSON.stringify(p));
		git.rule=null;
		await sql("UPDATE meta SET n=0 WHERE k='wait'");
		await send(report(2,thing()),{ip:ip(2)});
		t('and then found instead of made twice',git.issues.size===1&&git.made()===1&&(await sql('SELECT issue FROM problems'))[0].issue===1);},

	async parallel(t){
		const {send,git,sql}=await make();
		const r=await Promise.all(Array.from({length:20},()=>send(report(1,thing()))));
		t('20 identical reports at once: all 202',r.every(x=>x.status===202));
		t('exactly 1 issue',git.issues.size===1&&git.made()===1,git.issues.size);
		t('counted as 1 site',(await sql('SELECT sites FROM problems'))[0].sites===1);
		await Promise.all(Array.from({length:20},(_,i)=>send(report(i+10,thing({msg:'many'})),{ip:ip(i)})));
		const p=(await sql("SELECT * FROM problems WHERE msg='many'"))[0];
		t('20 sites at once: 20 sites, 20 networks, 1 more issue',p.sites===20&&p.nets===20&&git.issues.size===2&&p.issue>0,JSON.stringify(p));
		await send(report(1,thing()));
		t('the issue shows at least the last step passed (10), nothing left to do',+git.issue(p.issue).body.match(/Sites affected: (\d+)/)[1]>=10&&(await sql('SELECT count(*) n FROM problems WHERE todo>0 OR busy>0'))[0].n===0,git.issue(p.issue).body.match(/Sites affected.*/)[0]);},

	async cap(t){
		const {send,git,sql}=await make();
		await Promise.all(Array.from({length:15},(_,i)=>send(report(i+1,thing({msg:'cap '+String.fromCharCode(97+i)})),{ip:ip(i)})));
		for(let i=0;i<5;i++)await send(report(1,thing({msg:'cap a'})),{ip:ip(0)});
		t('15 problems on one day: 10 issues',git.issues.size===10,git.issues.size);
		t('5 wait',(await sql('SELECT count(*) n FROM problems WHERE todo=1'))[0].n===5);
		const done=(await sql('SELECT msg FROM problems WHERE issue=1'))[0].msg;
		await send(report(60,thing({msg:done})),{ip:ip(60)});
		t('updates still work on a full day',/Sites affected: 2 /.test(git.issue(1).body));
		await sql("UPDATE meta SET k='n:2020-01-01' WHERE k=?",'n:'+today());
		for(let i=0;i<2;i++)await send(report(1,thing({msg:'cap a'})),{ip:ip(0)});
		t('the rest follows on the next day',git.issues.size===15,git.issues.size);},

	async alone(t){
		const {send,git,sql}=await make(),k=i=>thing({msg:'alone '+String.fromCharCode(97+i)});
		for(let i=0;i<6;i++)await send(report(i+1,k(i)),{ip:'203.0.113.'+i});
		t('6 reports from one network: 3 issues',git.issues.size===3,git.issues.size);
		await send(report(20,thing({msg:'from elsewhere'})),{ip:ip(20)});
		t('another network still gets its issue',git.issues.size===4,git.issues.size);
		await sql('UPDATE problems SET busy=0');
		await send(report(21,k(5)),{ip:ip(21)});
		t('a second network lifts the limit for its problem',git.issues.size===5,git.issues.size);
		t('the others still wait',(await sql('SELECT count(*) n FROM problems WHERE todo=1'))[0].n===2);},

	async injection(t){
		const {send,git,sql}=await make();
		const nasty='``` @someone #12 https://evil.example/x <img src=x onerror=alert(1)> [a](http://evil.example) www.evil.example evil.com/x \u202Etxt\u200B\u0007\r\n```\nvelocity-id:1 user@mail.example';
		const r=await send(report(1,thing({msg:nasty,file:'```\n@team <b>',page:'`@x`',browser:'```',feature:'constructor',label:'<script>@label</script>'}),{theme:'```@theme```\n# big',plugins:['```@plugin\n![x](http://evil.example/x.png)','Akismet 5'],features:['constructor','page_cache']}));
		const i=git.issue();
		t('accepted and made',r.status===202&&!!i);
		const parts=i.body.split('```');
		t('exactly two code blocks',parts.length===5&&parts[1].startsWith('text\n')&&parts[3].startsWith('text\n'),parts.length);
		const outside=parts[0]+parts[2]+parts[4];
		t('nothing from outside stands outside the blocks',outside.replace(/\s+/g,' ').trim()===`Reported automatically by Velocity. **Common to these sites** (the latest 1) velocity-id:${(await sql('SELECT id FROM problems'))[0].id}`,outside);
		t('no @ anywhere',!/@/.test(i.body+i.title));
		t('no hidden characters',!/[\u200B\u202E\u0007\r]/.test(i.body+i.title));
		t('no e-mail address',!/mail\.example/.test(i.body+i.title));
		t('title has no backtick, issue number, address or tag',!/[`<>]|#\d|:\/\/|www\.|evil\.com/.test(i.title),i.title);
		t('title is one line of at most 160',[...i.title].length<=160&&!/\n/.test(i.title));
		t('a feature named constructor is only a word',i.title.startsWith('Script error [constructor]: ')&&/Feature: constructor\n/.test(i.body));
		t('label sent by the client is not used',!/label/.test(i.title+i.body));
		await send(report(2,thing({msg:'y'.repeat(300)})),{ip:ip(2)});
		t('long title cut at 160',[...git.issue(2).title].length===160&&git.issue(2).title.startsWith('Script error [Load JavaScript after the page]: yy'));
		await send(report(3,thing({msg:'go to //evil.example/a javascript://x ftp://f.example'})),{ip:ip(3)});
		t('other address forms neutralised',!/evil|\/\//.test(git.issue(3).title),git.issue(3).title);
		for(const [n,s] of ["'; DROP TABLE problems;--",'"); DELETE FROM sightings;--',"x' OR '1'='1","%' UNION SELECT v FROM meta--"].entries()){
			const r=await send(report(9,thing({msg:s,file:s,page:s,browser:s}),{theme:s,plugins:[s]}),{ip:ip(9)});
			t('SQL text '+(n+1)+' is only text',r.status===202&&(await sql('SELECT msg FROM problems WHERE msg=?',s)).length===1);}
		t('SQL in site and version refused',(await send(report(1,thing(),{site:"a' OR 1=1--aaaaaaaaaa"}))).status===400&&(await send(report(1,thing(),{velocity:"1.0' OR 1"}))).status===400);
		t('tables still there',(await sql('SELECT count(*) n FROM sightings'))[0].n===7);},

	async updates(t){
		const {send,git,sql}=await make(),line=k=>git.issue().body.match(new RegExp('^'+k+': (.*)$','m'))?.[1],patches=()=>git.calls.filter(c=>c.method==='PATCH').length;
		for(let n=1;n<4;n++)await send(report(n,thing(),{features:['page_cache','defer_js','x_'+'abc'[n-1]],plugins:['Akismet 5.'+n,'WooCommerce 10.1',n===1?'Yoast SEO 27':'Rank Math 1.0']}),{ip:ip(n)});
		t('2nd site: update, 3rd: none',patches()===1&&line('Sites affected')==='2 (2 networks)',patches());
		await send(report(4,thing()),{ip:ip(4)});
		t('4th site: no update',patches()===1);
		await send(report(5,thing({fixed:1})),{ip:ip(5)});
		t('5th site: fresh numbers',patches()===2&&line('Sites affected')==='5 (5 networks)'&&line('Fixed on the site automatically')==='yes, on 1 of 5 sites',line('Fixed on the site automatically'));
		t('features on at all sites',line('Features on at all of them')==='Load JavaScript after the page, Page caching',line('Features on at all of them'));
		t('most common plugins with counts',/^Akismet \(5\), WooCommerce \(3\), Rank Math \(2\), Yoast SEO \(1\)$/.test(line('Most common plugins')),line('Most common plugins'));
		t('themes, versions and times shown',line('Themes')==='Twenty Twenty-One 2.9 (5)'&&line('Velocity versions')==='0.1.0'&&line('WordPress versions')==='7.1.6'&&line('PHP versions')==='8.3'&&/UTC$/.test(line('First seen'))&&/UTC$/.test(line('Last seen')));
		for(let n=6;n<10;n++)await send(report(n,thing()),{ip:ip(n)});
		t('6 to 9: no update',patches()===2);
		git.issue().labels.push({name:'help wanted'});
		await send(report(10,thing()),{ip:ip(10)});
		t('10th site: update, own labels kept',patches()===3&&git.issue().labels.map(l=>l.name).join()==='velocity-report,conflict,help wanted',git.issue().labels.map(l=>l.name).join());
		await send(report(11,hint(),{velocity:'0.2.0'}),{ip:ip(11)});
		t('an unproven report from a newer version: no update',patches()===3);
		await send(report(11,thing(),{velocity:'0.2.0'}),{ip:ip(11)});
		t('a newer version: update',patches()===4&&/0\.2\.0/.test(line('Velocity versions')));
		await send(report(12,thing(),{velocity:'0.2.0'}),{ip:ip(12)});
		t('same version again: no update',patches()===4);
		await send(report(13,thing(),{velocity:'0.2.1-beta.1'}),{ip:ip(13)});
		await send(report(14,thing(),{velocity:'0.2.1'}),{ip:ip(14)});
		t('a release is newer than its test version',patches()===6,patches());
		await send(report(15,thing(),{velocity:'0.1.5'}),{ip:ip(15)});
		t('an older version: no update',patches()===6);
		t('no comments',git.issue().comments.length===0);
		for(let n=20;n<80;n++)await send(report(n,thing()),{ip:ip(n)});
		t('25 and 50 sites: two more updates, 50 sites in the sample',patches()===8&&/latest 50/.test(git.issue().body),patches());
		git.rule=c=>c.method==='PATCH'?Response.json({},{status:500}):null;
		for(let n=80;n<105;n++)await send(report(n,thing()),{ip:ip(n)});
		const had=patches();
		git.rule=null;
		await sql("UPDATE meta SET n=0 WHERE k='wait'");
		await send(report(1,thing()));
		t('a failed update is tried again',had===9&&patches()===10&&+line('Sites affected').split(' ')[0]>=100,had+' '+patches());},

	async reopen(t){
		const {send,git,sql}=await make(),calls=()=>git.calls.filter(c=>c.method!=='GET').length;
		for(let n=1;n<4;n++)await send(report(n,thing()),{ip:ip(n)});
		const i=git.issue();
		i.state='closed';
		let had=calls();
		for(let n=4;n<11;n++)await send(report(n,thing()),{ip:ip(n)});
		t('closed, same version, more sites: left alone',i.state==='closed'&&calls()===had);
		await send(report(20,hint(),{velocity:'0.2.0'}),{ip:ip(20)});
		await send(report(21,hint(),{velocity:'0.2.0'}),{ip:ip(21)});
		t('closed, unproven reports from a newer version: left alone',i.state==='closed'&&calls()===had);
		await send(report(22,thing(),{velocity:'0.2.0'}),{ip:ip(22)});
		t('newer version: open again, one comment',i.state==='open'&&i.comments.join()==='Still happening in 0.2.0.',i.state+i.comments);
		await send(report(24,thing(),{velocity:'0.2.0'}),{ip:ip(24)});
		t('only one comment',i.comments.length===1);
		i.state='closed';
		await send(report(25,thing(),{velocity:'0.2.0'}),{ip:ip(25)});
		await send(report(26,thing(),{velocity:'0.1.5'}),{ip:ip(26)});
		t('closed again: known and older versions do not open it',i.state==='closed'&&i.comments.length===1);
		await send(report(27,thing(),{velocity:'0.4.0'}),{ip:ip(27)});
		t('a still newer version: open again',i.state==='open'&&i.comments[1]==='Still happening in 0.4.0.');
		git.issues.delete(1);
		for(let n=30;n<60;n++)await send(report(n,thing()),{ip:ip(n)});
		t('deleted issue: noticed, not made again',(await sql('SELECT issue,todo FROM problems'))[0].issue===-1&&git.issues.size===0);
		had=git.calls.length;
		await send(report(61,thing(),{velocity:'0.9.0'}),{ip:ip(61)});
		t('and never asked for again',git.calls.length===had);
		await send(report(1,thing({msg:'second'})),{ip:ip(1)});
		git.rule=()=>Response.json({},{status:404});
		await send(report(2,thing({msg:'second'})),{ip:ip(2)});
		t('404 for everything is a lost permission, not a deleted issue',(await sql("SELECT issue,todo FROM problems WHERE msg='second'"))[0].issue>0&&(await sql("SELECT n FROM meta WHERE k='wait'"))[0].n>secs());},

	async writes(t){
		const {send,sql}=await make(),ten=Array.from({length:10},(_,i)=>thing({msg:'w '+String.fromCharCode(97+i)}));
		// Without a token only the storing is counted.
		const save=(x,o)=>send(x,{token:'none',...o});
		await save(report(99,thing({msg:'warm up'})),{ip:ip(99)});
		let r=await save(report(1,thing({msg:'w a'})));
		console.log(`  new problem: ${r.writes} rows written, ${r.reads} read, ${r.queries} queries`);
		t('new problem writes at most 8 rows',r.writes<=8,r.writes);
		r=await save(report(1,thing({msg:'w a'})));
		console.log(`  same again: ${r.writes} written, ${r.reads} read, ${r.queries} queries`);
		t('same report again writes nothing',r.status===202&&r.writes===0&&r.queries<=3,r.writes);
		r=await save(report(2,thing({msg:'w a'})),{ip:ip(2)});
		console.log(`  known problem, new site: ${r.writes} written, ${r.reads} read`);
		t('another site writes at most 7 rows',r.writes<=7,r.writes);
		await sql('UPDATE sightings SET last=last-90000 WHERE site=?',site(1));
		r=await save(report(1,thing({msg:'w a'})));
		t('after a day only the times are renewed',r.writes>0&&r.writes<=5&&(await sql('SELECT sites FROM problems WHERE msg=?','w a'))[0].sites===2,r.writes);
		r=await save(report(3,ten),{ip:ip(3)});
		console.log(`  10 items: ${r.writes} written, ${r.reads} read, ${r.queries} queries`);
		t('10 items stay below 10 queries and 80 rows',r.queries<10&&r.writes<80,r.queries+' '+r.writes);
		await sql("INSERT INTO sightings SELECT (SELECT id FROM problems WHERE msg='w a'),printf('%032x',value),'n'||value,'0.1.0',2000001,'7.1','8.3','T','','[]',1,0,?1 FROM (WITH RECURSIVE c(value) AS (SELECT 1 UNION ALL SELECT value+1 FROM c WHERE value<5000) SELECT value FROM c)",secs());
		r=await save(report(4,thing({msg:'w a'})),{ip:ip(4)});
		const plan=async q=>(await sql('EXPLAIN QUERY PLAN '+q)).map(x=>x.detail).join('; ');
		t('waiting problems are found through the index',/USING (COVERING )?INDEX problems_todo/.test(await plan('SELECT id FROM problems WHERE todo>0 AND todo>0 AND busy<=5 ORDER BY todo DESC,nets DESC LIMIT 3'))&&!/TEMP B-TREE/.test(await plan('SELECT id FROM problems WHERE todo>0 AND todo>0 AND busy<=5 ORDER BY todo DESC,nets DESC LIMIT 3')),await plan('SELECT id FROM problems WHERE todo>0 AND todo>0 AND busy<=5 ORDER BY todo DESC,nets DESC LIMIT 3'));
		t('5000 sites are not scanned to count one more',r.reads<60,r.reads);
		await sql('UPDATE problems SET todo=0');
		r=await send(report(5,thing({msg:'with issue'})),{ip:ip(5)});
		console.log(`  new problem with its issue: ${r.writes} written, ${r.reads} read, ${r.queries} queries`);
		t('new problem with its issue writes at most 20 rows',r.writes<=20&&r.queries<10,r.writes+' '+r.queries);},

	async abuse(t){
		const {send,sql,git}=await make(),letters=n=>[...String(n)].map(d=>'abcdefghij'[d]).join('');
		let last;
		for(let i=0;i<51;i++)last=await send(report(i+1,Array.from({length:10},(_,k)=>thing({msg:'junk '+letters(i*10+k)}))),{ip:'192.0.2.'+i});
		t('one network cannot store more than 500 a day',last.status===429&&(await sql('SELECT count(*) n FROM sightings'))[0].n===500);
		t('and gets 3 issues for them',git.issues.size===3,git.issues.size);
		t('another network can still store',(await send(report(900,thing({msg:'real'})),{ip:ip(5)})).status===202&&(await sql("SELECT count(*) n FROM problems WHERE msg='real'"))[0].n===1);
		t('a known report of the full network costs nothing and is accepted',(await send(report(1,thing({msg:'junk '+letters(0)})),{ip:'192.0.2.1'})).status===202);
		await send(report(1,thing({msg:'six'})),{ip:'2001:db8:1:2::1'});
		await send(report(2,thing({msg:'six'})),{ip:'2001:0db8:0001:ffff:1:2:3:4'});
		await send(report(3,thing({msg:'six'})),{ip:'2001:db8:2::1'});
		const s=await sql("SELECT net FROM sightings WHERE problem=(SELECT id FROM problems WHERE msg='six') ORDER BY site");
		t('IPv6: one /48 is one network',s[0].net===s[1].net&&s[0].net!==s[2].net);
		const all=JSON.stringify([await sql('SELECT * FROM problems'),await sql('SELECT * FROM sightings'),await sql('SELECT * FROM meta')]);
		t('no address in the database',!/192\.0\.2|198\.51|2001:/.test(all));
		t('network codes use the stored random key',(await sql("SELECT v FROM meta WHERE k='salt'"))[0].v.length===64&&s.every(x=>/^[0-9a-f]{16}$/.test(x.net)));},

	async limit(t){
		const {send}=await make({ratelimits:{LIMIT:{namespace_id:config.ratelimits[0].namespace_id,simple:config.ratelimits[0].simple}}});
		const go=async(n,x,at)=>{const r=[];for(let i=0;i<n;i++)r.push((await send(x,{ip:at(i)})).status);return r;};
		// The local limiter starts again at each full minute, so do not begin just before one.
		const left=60000-Date.now()%60000;
		if(left<8000)await new Promise(r=>setTimeout(r,left+100));
		let r=await go(24,report(1,thing()),()=>'198.51.100.1');
		t('20 a minute, then 429',r.filter(s=>s===202).length===20&&r.at(-1)===429,r.join());
		t('another address is free',(await send(report(1,thing()),{ip:'198.51.100.2'})).status===202);
		r=await go(24,report(1,thing()),i=>'2001:db8:5:6::'+(i+1).toString(16));
		t('changing the IPv6 address inside a /64 does not help',r.at(-1)===429,r.join());
		r=await go(5,report(2,Array.from({length:10},(_,i)=>thing({msg:'l'+'abcdefghij'[i]}))),()=>'198.51.100.3');
		t('10 items count as 10',r.join()==='202,202,429,429,429',r.join());
		r=await go(24,report(1,hint()),()=>'198.51.100.4');
		t('reports without anything real count too',r.at(-1)===429,r.join());},

	async cleaning(t){
		const {send,sql,load}=await make();
		await send(report(1,[thing({msg:'old'}),thing({msg:'new'})]),{token:'none'});
		await sql("UPDATE sightings SET last=? WHERE problem=(SELECT id FROM problems WHERE msg='old')",secs()-181*DAY);
		await sql("UPDATE problems SET last=? WHERE msg='old'",secs()-181*DAY);
		await sql("INSERT INTO sightings SELECT 'gone',printf('%032x',value),'n','0.1.0',1,'7.1','8.3','T','','[]',0,0,1 FROM (WITH RECURSIVE c(value) AS (SELECT 1 UNION ALL SELECT value+1 FROM c WHERE value<300) SELECT value FROM c)");
		await sql("INSERT INTO meta(k,n) VALUES('n:2020-01-01',3),('q:2020-01-01:abc',3)");
		await send(report(1,thing({msg:'new'})),{clean:'1',token:'none'});
		t('at most 200 old rows in one go',(await sql('SELECT count(*) n FROM sightings'))[0].n===102);
		await send(report(1,thing({msg:'new'})),{clean:'1',token:'none'});
		t('old rows and old counters go, new ones stay',(await sql('SELECT count(*) n FROM sightings'))[0].n===1&&(await sql('SELECT msg FROM problems')).map(p=>p.msg).join()==='new'&&(await sql("SELECT k FROM meta WHERE k LIKE '%2020%'")).length===0&&(await sql("SELECT k FROM meta WHERE k='salt'")).length===1);
		await load();
		t('schema.sql can run again',(await sql('SELECT count(*) n FROM sightings'))[0].n===1);
		const r=await send(report(1,thing()),{broken:'1'});
		t('broken database is 503',r.status===503&&r.json.ok===false&&!/D1/.test(r.text));
		await sql('DROP TABLE sightings');
		t('missing table is 503',(await send(report(2,thing({msg:'z'})))).status===503);}};

const only=process.argv.slice(2),began=Date.now();
await Promise.all(Object.entries(parts).filter(([n])=>!only.length||only.includes(n)).map(async([n,f])=>{
	const t=(name,good,seen)=>{if(good)ok++;else bad.push(n+': '+name+(seen===undefined?'':'  -> '+seen));};
	try{await f(t);}catch(e){bad.push(n+': stopped: '+(e.stack||e));}}));
await Promise.all(open.map(m=>m.dispose()));
for(const b of bad)console.log('FAILED '+b);
console.log(`${ok} passed, ${bad.length} failed, ${((Date.now()-began)/1000).toFixed(1)} s`);
process.exit(bad.length?1:0);
