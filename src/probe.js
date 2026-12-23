/* Runs only inside the dashboard's test frames: collects errors, layout shift and blocked time, and where each came from. */
window.velocityErrors=[];window.velocityDetail={};window.velocityShift=0;window.velocityBlock=0;window.velocityMoves=[];window.velocitySlow={};
(function(){
function add(m,x){velocityErrors.push(m);if(!velocityDetail[m])velocityDetail[m]=x;}
addEventListener('error',function(e){
	var t=e.target,u=t&&(t.src||t.href);
	add(e.message||'Could not load '+(u||'a file').split('?')[0],{file:e.filename||u||'',line:e.lineno||0,col:e.colno||0,stack:e.error&&e.error.stack||''});},true);
addEventListener('unhandledrejection',function(e){
	var r=e.reason,m=/((?:https?|data):.*?):(\d+):(\d+)\)?$/m.exec(r&&r.stack||'');
	if(r)add(r.message?'Uncaught (in promise) '+r.name+': '+r.message:String(r),{file:m?m[1]:'',line:m?+m[2]:0,col:m?+m[3]:0,stack:r.stack||''});});
[['layout-shift',function(x){
	if(x.hadRecentInput)return;
	velocityShift+=x.value;
	(x.sources||[]).forEach(function(s){if(s.node&&s.node.nodeType===1)velocityMoves.push({node:s.node,from:s.previousRect,to:s.currentRect,value:x.value});});}],
['longtask',function(x){if(x.name==='self')velocityBlock+=x.duration-50;}],
['long-animation-frame',function(x){(x.scripts||[]).forEach(function(s){var u=s.sourceURL||'';if(u)velocitySlow[u]=(velocitySlow[u]||0)+s.duration;});}]].forEach(function(o){
	try{
		if(PerformanceObserver.supportedEntryTypes.indexOf(o[0])<0)throw 0;
		new PerformanceObserver(function(l){l.getEntries().forEach(o[1]);}).observe({type:o[0],buffered:true});}
	catch(e){if(o[0]==='longtask')window.velocityBlock=null;if(o[0]==='layout-shift')window.velocityShift=null;}});})();
