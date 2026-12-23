<?php
/** Copies Google Fonts to this site. The download happens after the page is sent, so nobody waits for it. */
defined('ABSPATH')||exit;

function velocity_fonts_file($href){
	$d=velocity_opt('google_fonts')['display'];
	return VELOCITY_CACHE.'/fonts/'.md5(html_entity_decode($href).($d==='auto'?'':$d)).'.css';}

/** Address of the local copy, or null when it does not exist yet. */
function velocity_fonts_url($href){return is_file(velocity_fonts_file($href))?content_url('cache/velocity/fonts/'.basename(velocity_fonts_file($href))):null;}

function velocity_fonts_queue($list){
	static $q=[];
	if(!$q)register_shutdown_function(function()use(&$q){
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
		$ok=false;
		foreach(array_unique($q) as $h)$ok=velocity_fonts_fetch($h)||$ok;
		// The page that was just stored still points to Google, so it is rebuilt on the next visit.
		if($ok&&!velocity_scanning())velocity_purge_url(home_url(strtok($_SERVER['REQUEST_URI'],'?')));});
	$q=array_merge($q,$list);}

function velocity_fonts_fetch($href){
	$f=velocity_fonts_file($href);
	$fail=$f.'.fail';
	if(is_file($f))return true;
	if(is_file($fail)&&time()-filemtime($fail)<DAY_IN_SECONDS||!wp_mkdir_p(dirname($f)))return false;
	@touch($fail);
	$u=html_entity_decode($href);
	if(strpos($u,'//')===0)$u='https:'.$u;
	$d=velocity_opt('google_fonts')['display'];
	if($d!=='auto')$u=preg_replace('/([?&])display=\w+&?/','$1',$u);
	if(strpos($u,'display=')===false)$u.=(strpos($u,'?')===false?'?':'&').'display='.($d==='auto'?'swap':$d);
	// Asking as a current browser returns the small woff2 format.
	$r=wp_remote_get($u,['timeout'=>8,'user-agent'=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36']);
	if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return false;
	$css=wp_remote_retrieve_body($r);
	if(strpos($css,'@font-face')===false||!preg_match_all('#url\((https://fonts\.gstatic\.com/[^)\s"\']+\.woff2)\)#',$css,$m)||count(array_unique($m[1]))>120)return false;
	foreach(array_unique($m[1]) as $x){
		$n=md5($x).'.woff2';
		if(!is_file(dirname($f).'/'.$n)){
			$b=wp_remote_get($x,['timeout'=>8]);
			if(is_wp_error($b)||substr($d=wp_remote_retrieve_body($b),0,4)!=='wOF2'||!velocity_write(dirname($f).'/'.$n,$d))return false;}
		$css=str_replace($x,$n,$css);}
	@unlink($fail);
	require_once VELOCITY_DIR.'inc/minify.php';
	return velocity_write($f,velocity_minify_css($css)??$css);}
