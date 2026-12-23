<?php
/** Every feature shown on the dashboard, its options, and the ready-made modes. */
defined('ABSPATH')||exit;

function velocity_features(){
	return [
		'cache'=>[__('Caching','velocity'),[
			'page_cache'=>[__('Page caching','velocity'),__('Saves a ready-made copy of each page, so WordPress does not have to build it for every visitor.','velocity')],
			'warm'=>[__('Rebuild after edits','velocity'),__('When you publish or edit something, its page and your home page are cached again straight away.','velocity')],
			'browser_cache'=>[__('Browser caching and compression','velocity'),__('Lets returning visitors reuse files they already have, and sends text files compressed.','velocity')],
			'mobile_cache'=>[__('Separate mobile cache','velocity'),__('Only needed when your theme or a plugin builds a different page for phones.','velocity')]]],
		'css'=>[__('CSS and fonts','velocity'),[
			'minify_css'=>[__('Minify CSS','velocity'),__('Removes comments and empty space from stylesheets.','velocity')],
			'unused_css'=>[__('Remove unused CSS','velocity'),__('Sends each page only the styles it uses. The full files follow on the first scroll, tap or key press as a safety net.','velocity')],
			'google_fonts'=>[__('Host Google Fonts here','velocity'),__('Copies Google Fonts to your own site. Faster, and visitors no longer connect to Google for them.','velocity')]]],
		'js'=>[__('JavaScript','velocity'),[
			'minify_js'=>[__('Minify JavaScript','velocity'),__('Removes comments and empty space from scripts. The code itself is not changed.','velocity')],
			'defer_js'=>[__('Load JavaScript after the page','velocity'),__('Shows the page first and runs scripts afterwards, in their original order.','velocity')],
			'delay_js'=>[__('Delay third-party scripts','velocity'),__('Analytics, chat, ads and pixels wait for the first interaction, or a few seconds.','velocity')],
			'jquery_migrate'=>[__('Remove jQuery Migrate','velocity'),__('Drops a compatibility file that only old plugins and themes need.','velocity')]]],
		'media'=>[__('Images and video','velocity'),[
			'lazy'=>[__('Lazy load images and embeds','velocity'),__('Downloads images, maps and videos only when a visitor scrolls near them.','velocity')],
			'lcp'=>[__('Load the main image first','velocity'),__('Tells the browser which image matters most, so it appears sooner.','velocity')],
			'dimensions'=>[__('Add missing image sizes','velocity'),__('Reserves space for images, so the page does not jump while loading.','velocity')],
			'youtube'=>[__('Click-to-play YouTube','velocity'),__('Shows the thumbnail with a play button. The YouTube player loads only when someone clicks it. Also covers videos added with Elementor.','velocity')],
			'webp'=>[__('Create WebP for new uploads','velocity'),__('Images you upload from now on get smaller WebP versions. Quality, size limits and your existing images are set below.','velocity')]]],
		'extra'=>[__('Navigation and cleanup','velocity'),[
			'watch'=>[__('Watch for problems','velocity'),__('Lists script errors and crashes that real visitors run into. It sends something only when an error happens.','velocity')],
			'instant'=>[__('Faster next page','velocity'),__('Starts loading a page when a visitor points at its link.','velocity')],
			'emoji'=>[__('Remove emoji script','velocity'),__('Emojis still work. Browsers have shown them without this script for years.','velocity')],
			'heartbeat'=>[__('Slow down Heartbeat','velocity'),__('An open WordPress editor contacts your server every 10 seconds. This makes it once a minute.','velocity')]]]];}

/**
 * Options of each feature: key => [type, label, help, details].
 * Types: num and range (min, max, unit), time (hours), list (one entry per line, example), pick (choices), bool.
 */
function velocity_options(){
	$files=__('One per line. Part of the file name or code is enough.','velocity');
	$pages=__('One address per line. Use * for anything.','velocity');
	return [
		'page_cache'=>[
			'life'=>['time',__('Keep cached pages for','velocity'),__('After this time a page is built again. Edits always clear their pages at once, so long times are fine for sites that rarely change. More than 12 hours can break the security code of some contact forms.','velocity'),[1,8760]],
			'stale'=>['bool',__('Show the old copy while a new one is built','velocity'),__('Nobody waits when a page expires. It applies for two hours after the time above.','velocity')],
			'skip'=>['list',__('Never cache these pages','velocity'),$pages,'/members/*'],
			'params'=>['list',__('Ignore these address parameters','velocity'),__('Pages with these after the question mark use the normal cached page. Common ones such as utm_source and fbclid are already included.','velocity'),'ref'],
			'cookies'=>['list',__('Do not cache for visitors with these cookies','velocity'),__('For plugins that show something personal to visitors who are not logged in. Logins and carts are already included.','velocity'),'my_plugin_*']],
		'warm'=>[
			'pages'=>['list',__('Always rebuild these pages too','velocity'),__('Up to 10 addresses, one per line. Useful for landing pages that must be fast straight after an edit.','velocity'),'/pricing/']],
		'browser_cache'=>[
			'days'=>['num',__('Browsers keep files for','velocity'),__('Images, styles, scripts and fonts. Velocity and WordPress change the file address when a file changes, so a year is safe.','velocity'),[1,730,__('days','velocity')]],
			'zip'=>['bool',__('Compress text files','velocity'),__('Turn this off only if your server or CDN already compresses.','velocity')]],
		'mobile_cache'=>[
			'tablets'=>['bool',__('Tablets get the phone version','velocity'),__('Turn this off if your theme shows the desktop page on tablets.','velocity')]],
		'minify_css'=>[
			'inline'=>['bool',__('Also minify styles inside the page','velocity'),__('Styles that themes and page builders write directly into the page.','velocity')],
			'skip'=>['list',__('Leave these stylesheets alone','velocity'),$files,'my-theme/style.css']],
		'unused_css'=>[
			'full'=>['pick',__('Load the full stylesheets','velocity'),__('The safety net for menus, popups and anything else that appears later.','velocity'),['touch'=>__('On the first scroll, tap or key press','velocity'),'load'=>__('As soon as the page has loaded (safest)','velocity'),'never'=>__('Never (smallest pages)','velocity')]],
			'keep'=>['list',__('Always keep these styles','velocity'),__('Class names, ids or other parts of a selector, one per line. Use this when something looks wrong until you scroll.','velocity'),'.mega-menu'],
			'skip'=>['list',__('Leave these stylesheets alone','velocity'),$files,'elementor/']],
		'google_fonts'=>[
			'display'=>['pick',__('While a font loads','velocity'),__('Decides what visitors see before the font has arrived.','velocity'),['auto'=>__('As your theme says, otherwise show text at once','velocity'),'swap'=>__('Show text at once, change the font when it is ready','velocity'),'optional'=>__('Show text at once, never change it later (no movement)','velocity'),'fallback'=>__('Wait a moment, then show text','velocity'),'block'=>__('Hide text until the font is ready','velocity')]]],
		'minify_js'=>[
			'skip'=>['list',__('Leave these scripts alone','velocity'),$files,'slider.js']],
		'defer_js'=>[
			'jquery'=>['bool',__('Keep jQuery at the top','velocity'),__('Slower, but helps when an old plugin needs jQuery before the page is ready.','velocity')],
			'skip'=>['list',__('Do not move these scripts','velocity'),$files,'booking-form.js']],
		'delay_js'=>[
			'wait'=>['num',__('Start delayed scripts after','velocity'),__('Counted from when the page has loaded, unless the visitor scrolls, taps or types first. With 0 they start only then, so visits without any action are not counted by analytics.','velocity'),[0,60,__('seconds','velocity')]],
			'add'=>['list',__('Delay these scripts too','velocity'),$files,'reviews-widget.js'],
			'skip'=>['list',__('Never delay these scripts','velocity'),$files,'googletagmanager.com']],
		'jquery_migrate'=>[
			'pages'=>['list',__('Keep it on these pages','velocity'),$pages,'/booking/*']],
		'lazy'=>[
			'first'=>['num',__('Load this many images at once','velocity'),__('Counted from the top of the page. Raise it if images near the top appear late.','velocity'),[0,20,__('images','velocity')]],
			'iframes'=>['bool',__('Also maps, videos and other embeds','velocity'),''],
			'skip'=>['list',__('Never lazy load these','velocity'),__('Part of the file name, class or address, one per line.','velocity'),'hero-banner']],
		'lcp'=>[
			'min'=>['num',__('Smallest width of a main image','velocity'),__('Narrower images, such as logos, are not treated as the main image.','velocity'),[50,2000,__('pixels','velocity')]],
			'pick'=>['list',__('Choose the main image yourself','velocity'),__('Part of the file name or class, one per line. Leave empty to let Velocity find it.','velocity'),'hero.jpg'],
			'skip'=>['list',__('Never treat these as the main image','velocity'),__('Part of the file name or class, one per line.','velocity'),'banner-ad']],
		'dimensions'=>[
			'skip'=>['list',__('Leave these images alone','velocity'),__('Part of the file name or class, one per line.','velocity'),'partner-logo']],
		'youtube'=>[
			'sharp'=>['bool',__('Sharp thumbnails on large players','velocity'),__('Loads a bigger picture when the player is wider than 480 pixels.','velocity')],
			'nocookie'=>['bool',__('Use the privacy-friendly player','velocity'),__('Plays from youtube-nocookie.com, which stores fewer cookies.','velocity')],
			'skip'=>['list',__('Leave these videos alone','velocity'),__('The video id or part of the address, one per line.','velocity'),'dQw4w9WgXcQ']],
		'webp'=>[
			'quality'=>['range',__('Quality','velocity'),__('82 looks the same as the original for most photos. Lower means smaller files.','velocity'),[40,100,'%']],
			'max_w'=>['num',__('Maximum width','velocity'),__('Wider images are made smaller. 0 means no limit.','velocity'),[0,10000,__('pixels','velocity')]],
			'max_h'=>['num',__('Maximum height','velocity'),__('Taller images are made smaller. The shape never changes.','velocity'),[0,10000,__('pixels','velocity')]],
			'png'=>['bool',__('Convert PNG images too','velocity'),__('Transparent areas stay transparent.','velocity')],
			'urls'=>['pick',__('Image addresses','velocity'),'',['keep'=>__('Keep the same addresses','velocity'),'change'=>__('Change to the new WebP addresses','velocity')]]],
		'watch'=>[
			'visits'=>['num',__('Watch this share of visits','velocity'),__('Lower it on very busy sites. Common errors still show up.','velocity'),[1,100,'%']],
			'ignore'=>['list',__('Ignore errors that contain','velocity'),__('Part of the message or file name, one per line.','velocity'),'chat-widget']],
		'instant'=>[
			'how'=>['pick',__('What to prepare','velocity'),__('Preparing the whole page feels instant, but analytics can count a visit that never happens.','velocity'),['prefetch'=>__('Download the page (light)','velocity'),'prerender'=>__('Download and draw the whole page (fastest)','velocity')]],
			'when'=>['pick',__('When to start','velocity'),'',['conservative'=>__('When a visitor starts to click','velocity'),'moderate'=>__('When a visitor points at a link','velocity'),'eager'=>__('Almost immediately, uses more traffic','velocity')]],
			'skip'=>['list',__('Never prepare these pages','velocity'),$pages,'/events/*']],
		'heartbeat'=>[
			'edit'=>['num',__('In the editor, every','velocity'),__('It is used for autosave, and to warn when two people edit the same post.','velocity'),[15,300,__('seconds','velocity')]],
			'admin'=>['pick',__('On other admin pages','velocity'),'',['slow'=>__('Every two minutes','velocity'),'off'=>__('Off','velocity')]],
			'front'=>['pick',__('On your website','velocity'),__('Some plugins use it for live updates.','velocity'),['slow'=>__('Every two minutes','velocity'),'off'=>__('Off','velocity')]]]];}

/** Makes a submitted value safe. Returns the default when it makes no sense. */
function velocity_option_clean($f,$k,$v){
	$d=VELOCITY_OPT[$f][$k];
	$o=velocity_options()[$f][$k];
	if($o[0]==='list'){
		if(!is_string($v))return $d;
		$l=velocity_lines(preg_replace('/[^\P{C}\n]+/u','',wp_strip_all_tags(wp_check_invalid_utf8($v))));
		return implode("\n",array_slice(array_unique(array_map(function($x){return mb_substr($x,0,200);},$l)),0,100));}
	if($o[0]==='pick')return is_string($v)&&isset($o[3][$v])?$v:$d;
	if($o[0]==='bool')return $v?1:0;
	return is_numeric($v)?min($o[3][1],max($o[3][0],(int)round((float)$v))):$d;}

/** Ready-made selections. "custom" is what the owner picked. */
function velocity_modes(){
	$safe=['page_cache','warm','browser_cache','minify_css','lazy','lcp','emoji','heartbeat','watch'];
	$balanced=array_merge($safe,['minify_js','defer_js','delay_js','dimensions','youtube','google_fonts','instant','webp']);
	return [
		'safe'=>[__('Safe','velocity'),__('Caching and light cleanup. Works on practically any site.','velocity'),$safe],
		'balanced'=>[__('Balanced','velocity'),__('Adds script, font and video optimization. Right for most sites.','velocity'),$balanced],
		'maximum'=>[__('Maximum','velocity'),__('Everything, including unused CSS removal. Check your key pages afterwards.','velocity'),array_merge($balanced,['unused_css','jquery_migrate'])],
		'custom'=>[__('Custom','velocity'),__('You choose. Pick exactly the features you want from one list.','velocity'),[]]];}
