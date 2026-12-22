/* Reports script errors on this page: at most three, once per browser and day for each error. */
(function(){
var list=[],timer;
function add(m,f){
	m=String(m||'');
	if(!m||list.length>2)return;
	var k='velocity:'+m.slice(0,80),day=new Date().toDateString();
	try{if(localStorage.getItem(k)===day)return;localStorage.setItem(k,day);}catch(e){return;}
	list.push([m.slice(0,300),String(f||'').slice(0,200)]);
	clearTimeout(timer);
	timer=setTimeout(send,3000);}
function send(){
	if(!list.length||!navigator.sendBeacon)return;
	navigator.sendBeacon(window.velocitySeen,JSON.stringify({p:location.pathname,e:list}));
	list=[];}
addEventListener('error',function(e){
	var t=e.target,u=t&&t!==window&&t.tagName==='SCRIPT'&&t.src;
	if(e.message)add(e.message,/^http/.test(e.filename)?e.filename+':'+e.lineno:'Inline script');
	else if(u&&u.indexOf(location.origin+'/')===0)add('Could not load '+u.split('?')[0],u);},true);
addEventListener('unhandledrejection',function(e){if(e.reason&&e.reason.message)add('Uncaught (in promise) '+e.reason.name+': '+e.reason.message,'');});
addEventListener('pagehide',send);})();
