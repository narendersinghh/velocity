/* Runs only inside the dashboard's test frames: collects errors, layout shift and blocked time. */
window.velocityErrors=[];window.velocityShift=0;window.velocityBlock=0;
addEventListener('error',function(e){velocityErrors.push(e.message||'Could not load '+((e.target&&(e.target.src||e.target.href))||'a file').split('?')[0]);},true);
addEventListener('unhandledrejection',function(e){if(e.reason)velocityErrors.push(e.reason.message?'Uncaught (in promise) '+e.reason.name+': '+e.reason.message:String(e.reason));});
[['layout-shift',function(x){if(!x.hadRecentInput)velocityShift+=x.value;}],['longtask',function(x){if(x.name==='self')velocityBlock+=x.duration-50;}]].forEach(function(o){
	try{
		if(PerformanceObserver.supportedEntryTypes.indexOf(o[0])<0)throw 0;
		new PerformanceObserver(function(l){l.getEntries().forEach(o[1]);}).observe({type:o[0],buffered:true});}
	catch(e){window[o[0]==='longtask'?'velocityBlock':'velocityShift']=null;}});
