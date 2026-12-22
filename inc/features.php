<?php
/** Every feature shown on the dashboard, and the three plans. */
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
			'unused_css'=>[__('Remove unused CSS','velocity'),__('Sends each page only the styles it uses. The full files load on the first scroll, tap or key press as a safety net.','velocity')],
			'google_fonts'=>[__('Host Google Fonts here','velocity'),__('Copies Google Fonts to your own site. Faster, and visitors no longer connect to Google for them.','velocity')]]],
		'js'=>[__('JavaScript','velocity'),[
			'minify_js'=>[__('Minify JavaScript','velocity'),__('Removes comments and empty space from scripts. The code itself is not changed.','velocity')],
			'defer_js'=>[__('Load JavaScript after the page','velocity'),__('Shows the page first and runs scripts afterwards, in their original order.','velocity')],
			'delay_js'=>[__('Delay third-party scripts','velocity'),__('Analytics, chat, ads and pixels wait for the first interaction, or 8 seconds.','velocity')],
			'jquery_migrate'=>[__('Remove jQuery Migrate','velocity'),__('Drops a compatibility file that only old plugins and themes need.','velocity')]]],
		'media'=>[__('Images and video','velocity'),[
			'lazy'=>[__('Lazy load images and embeds','velocity'),__('Downloads images, maps and videos only when a visitor scrolls near them.','velocity')],
			'lcp'=>[__('Load the main image first','velocity'),__('Tells the browser which image matters most, so it appears sooner.','velocity')],
			'dimensions'=>[__('Add missing image sizes','velocity'),__('Reserves space for images, so the page does not jump while loading.','velocity')],
			'youtube'=>[__('Click-to-play YouTube','velocity'),__('Shows the thumbnail with a play button. The YouTube player loads only when someone clicks it. Also covers videos added with Elementor.','velocity')],
			'webp'=>[__('Create WebP for new uploads','velocity'),__('Makes smaller WebP versions of the JPEG images you upload from now on.','velocity')]]],
		'extra'=>[__('Navigation and cleanup','velocity'),[
			'watch'=>[__('Watch for problems','velocity'),__('Lists script errors and crashes that real visitors run into. It sends something only when an error happens.','velocity')],
			'instant'=>[__('Faster next page','velocity'),__('Starts loading a page when a visitor points at its link.','velocity')],
			'emoji'=>[__('Remove emoji script','velocity'),__('Emojis still work. Browsers have shown them without this script for years.','velocity')],
			'heartbeat'=>[__('Slow down Heartbeat','velocity'),__('The WordPress editor checks in with your server every 10 seconds. This makes it once a minute.','velocity')]]]];}

function velocity_plans(){
	$safe=['page_cache','warm','browser_cache','minify_css','lazy','lcp','emoji','heartbeat','watch'];
	$balanced=array_merge($safe,['minify_js','defer_js','delay_js','dimensions','youtube','google_fonts','instant','webp']);
	return [
		'safe'=>[__('Safe','velocity'),__('Caching and light cleanup. Works on practically any site.','velocity'),$safe],
		'balanced'=>[__('Balanced','velocity'),__('Adds script, font and video optimization. Right for most sites.','velocity'),$balanced],
		'maximum'=>[__('Maximum','velocity'),__('Everything, including unused CSS removal. Check your key pages afterwards.','velocity'),array_merge($balanced,['unused_css','jquery_migrate'])]];}
