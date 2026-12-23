<?php
/** Writes and removes the three things outside the plugin folder: the drop-in, WP_CACHE and the .htaccess rules. */
defined('ABSPATH')||exit;

const VELOCITY_MARK='// Added by Velocity';

function velocity_wp_config(){
	if(is_file(ABSPATH.'wp-config.php'))return ABSPATH.'wp-config.php';
	$p=dirname(ABSPATH).'/wp-config.php';
	return is_file($p)&&!is_file(dirname(ABSPATH).'/wp-settings.php')?$p:null;}

/** Another plugin's page cache, if there is one. */
function velocity_foreign_dropin(){
	$f=WP_CONTENT_DIR.'/advanced-cache.php';
	if(!is_file($f))return '';
	$c=(string)file_get_contents($f);
	if(strpos($c,'velocity_serve')!==false||trim($c)==='')return '';
	foreach(['WP_ROCKET'=>'WP Rocket','W3TC'=>'W3 Total Cache','WPCACHEHOME'=>'WP Super Cache','LSCWP'=>'LiteSpeed Cache','wpFastestCache'=>'WP Fastest Cache','Breeze'=>'Breeze','WPO_'=>'WP-Optimize','WPHB'=>'Hummingbird','FLYING_PRESS'=>'FlyingPress','NitroPack'=>'NitroPack','Cache_Enabler'=>'Cache Enabler'] as $k=>$n)if(stripos($c,$k)!==false)return $n;
	return __('another caching plugin','velocity');}

function velocity_set_wp_cache($on){
	$f=velocity_wp_config();
	if(!$f)return false;
	$c=(string)file_get_contents($f);
	$re='/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*([^)]+?)\s*\)\s*;[^\n]*\n?/mi';
	$has=preg_match($re,$c,$m);
	if($on){
		if($has&&preg_match('/^(?:true|1)$/i',$m[1]))return true;
		$line="define('WP_CACHE',true); ".VELOCITY_MARK."\n";
		$n=$has?preg_replace($re,$line,$c,1):preg_replace('/^(\s*<\?php[^\n]*\n)/',"$1".$line,$c,1);}
	else{
		if(!$has||strpos($m[0],VELOCITY_MARK)===false)return true;
		$n=preg_replace($re,'',$c,1);}
	// Never save a config file that lost anything except this line.
	if(!$n||$n===$c||!is_writable($f)||abs(strlen($n)-strlen($c))>200||strpos($n,'wp-settings.php')===false)return false;
	if(file_put_contents($f,$n,LOCK_EX)===strlen($n)){if(function_exists('opcache_invalidate'))opcache_invalidate($f,true);return true;}
	file_put_contents($f,$c,LOCK_EX);
	return false;}

/** Rules for Apache and LiteSpeed. */
function velocity_rules($days,$zip){
	$r=['<IfModule mod_expires.c>','ExpiresActive On'];
	foreach(['text/css','text/javascript','application/javascript','image/jpeg','image/png','image/gif','image/webp','image/avif','image/svg+xml','image/x-icon','font/woff2','font/woff','video/mp4'] as $t)$r[]='ExpiresByType '.$t.' "access plus '.$days.' days"';
	$r[]='</IfModule>';
	if($zip)array_push($r,'<IfModule mod_deflate.c>','AddOutputFilterByType DEFLATE text/html text/css text/plain text/xml text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml','SetEnvIfNoCase Request_URI \.(?:gz|woff2?|jpe?g|png|gif|webp|avif|mp4)$ no-gzip','</IfModule>');
	return array_merge($r,['<IfModule mod_mime.c>','AddType font/woff2 .woff2','AddType image/webp .webp','AddType image/avif .avif','</IfModule>']);}

function velocity_nginx(){
	$o=velocity_opt('browser_cache');
	return "location ~* \\.(?:css|js|jpe?g|png|gif|webp|avif|svg|ico|woff2?|mp4)$ {\n  expires {$o['days']}d;\n  add_header Cache-Control \"public\";\n}".($o['zip']?"\ngzip on;\ngzip_vary on;\ngzip_types text/css text/plain application/javascript application/json image/svg+xml;":'');}

/** Reasons why a feature cannot be used here. */
function velocity_blocked(){
	$b=[];
	if(is_multisite())$b['page_cache']=__('Page caching is not available on multisite networks yet.','velocity');
	elseif($n=velocity_foreign_dropin())$b['page_cache']=sprintf(/* translators: %s: plugin name */__('%s is already caching pages. Deactivate it first, then turn this on.','velocity'),$n);
	elseif(!get_option('permalink_structure'))$b['page_cache']=__('Choose any option except "Plain" under Settings > Permalinks first.','velocity');
	if(empty($GLOBALS['is_apache'])&&stripos($_SERVER['SERVER_SOFTWARE']??'','litespeed')===false)$b['browser_cache']=__('Your server does not read .htaccess files, so this is set in the server configuration instead.','velocity');
	if(!wp_image_editor_supports(['mime_type'=>'image/webp']))$b['webp']=__('Your server cannot create WebP images.','velocity');
	return $b;}

/** Makes the server match the saved settings. Returns errors by feature. */
function velocity_apply($s){
	$err=[];$on=$s['on'];
	$f=WP_CONTENT_DIR.'/advanced-cache.php';
	$mine=is_file($f)&&strpos((string)file_get_contents($f),'velocity_serve')!==false;
	if(!empty($on['page_cache'])){
		$c=velocity_config(true);
		$code="<?php\n/** Velocity page cache. Rewritten when settings change. */\ndefined('ABSPATH')||exit;\nif(is_file(".var_export(VELOCITY_DIR.'inc/serve.php',true).")){require ".var_export(VELOCITY_DIR.'inc/serve.php',true).";velocity_serve(".var_export($c,true).");}\n";
		if(!$mine||file_get_contents($f)!==$code){
			if(!velocity_write($f,$code))$err['page_cache']=__('Velocity could not write to the wp-content folder.','velocity');
			elseif(function_exists('opcache_invalidate'))opcache_invalidate($f,true);}
		if(!$err&&!velocity_set_wp_cache(true))$err['page_cache']=__("Add this line to wp-config.php, below the first line: define('WP_CACHE',true);",'velocity');}
	elseif($mine){@unlink($f);velocity_set_wp_cache(false);}
	require_once ABSPATH.'wp-admin/includes/misc.php';
	require_once ABSPATH.'wp-admin/includes/file.php';
	$h=get_home_path().'.htaccess';
	$o=velocity_opt('browser_cache');
	$want=empty($on['browser_cache'])?[]:velocity_rules((int)$o['days'],$o['zip']);
	if(!empty($s['rewrite'])){require_once VELOCITY_DIR.'inc/media.php';$want=array_merge(velocity_webp_rules(),$want);}
	$has=is_file($h)&&strpos((string)file_get_contents($h),'# BEGIN Velocity')!==false;
	if($want&&!insert_with_markers($h,'Velocity',$want))$err[empty($on['browser_cache'])?'webp':'browser_cache']=__('Velocity could not write to the .htaccess file.','velocity');
	if(!$want&&$has){
		$x=(string)file_get_contents($h);
		$n=preg_replace('/\s*# BEGIN Velocity\b.*?# END Velocity\s*/s',"\n",$x,1);
		if($n!==null)file_put_contents($h,ltrim($n),LOCK_EX);}
	return $err;}
