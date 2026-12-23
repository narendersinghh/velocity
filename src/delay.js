/* Starts delayed scripts and loads the full stylesheets on the first interaction. */
(function(){
var spot,d=document,o=d.currentScript?d.currentScript.dataset:{},wait=+(o.wait||8),ran=false,styled=false,events=['pointerdown','touchstart','keydown','mousemove','wheel','scroll'];
function css(){
	if(styled)return;
	styled=true;
	[].forEach.call(d.querySelectorAll('style[data-velocity-css]'),function(s){
		var l=d.createElement('link');
		l.rel='stylesheet';
		l.href=s.getAttribute('data-velocity-css');
		if(s.media)l.media=s.media;
		s.parentNode.insertBefore(l,s.nextSibling);});}
function js(){
	if(ran)return;
	ran=true;
	var list=[].slice.call(d.querySelectorAll('script[type="text/velocity"]'));
	(function next(){
		var o=list.shift();
		if(!o)return;
		var s=d.createElement('script'),src=o.getAttribute('data-src');
		[].forEach.call(o.attributes,function(a){if(a.name!=='type'&&a.name!=='data-src')s.setAttribute(a.name,a.value);});
		if(o.nonce)s.nonce=o.nonce;
		if(src){
			s.async=o.hasAttribute('async');
			if(!s.async)s.onload=s.onerror=next;
			s.src=src;}
		else s.text=o.text;
		o.parentNode.replaceChild(s,o);
		if(!src||s.async)next();})();}
function go(e){
	// Browsers report one mouse move when a page opens under a resting pointer. Only a second position counts.
	if(e&&e.type==='mousemove'){
		var at=e.clientX+','+e.clientY,first=spot===undefined;
		if(first)spot=at;
		if(first||spot===at)return;}
	events.forEach(function(e){removeEventListener(e,go,{passive:true});});
	css();
	js();}
events.forEach(function(e){addEventListener(e,go,{passive:true});});
addEventListener('load',function(){
	if(wait)setTimeout(js,wait*1000);
	if('full' in o)setTimeout(css,50);});
window.velocityRun=js;})();
