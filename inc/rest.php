<?php
/** Everything the dashboard asks the server for. Only administrators, except for error messages from visitors. */
defined('ABSPATH')||exit;
require_once VELOCITY_DIR.'inc/problems.php';

function velocity_rest(){
	$can=function(){return current_user_can('manage_options');};
	register_rest_route('velocity/v1','/seen',['methods'=>'POST','callback'=>'velocity_rest_seen','permission_callback'=>'__return_true']);
	foreach(['health','shot','clear','save','scan','report','purge','media','site'] as $r)register_rest_route('velocity/v1','/'.$r,['methods'=>'POST','permission_callback'=>$can,'callback'=>function($q)use($r){
		require_once VELOCITY_DIR.'inc/features.php';
		require_once VELOCITY_DIR.'inc/setup.php';
		return ('velocity_rest_'.$r)($q);}]);}

/** Names of all features by key. */
function velocity_known_features(){
	$k=[];
	foreach(velocity_features() as $g)$k+=$g[1];
	return $k;}

/** Plain text of limited length from the browser. */
function velocity_text($v,$n=300){return mb_substr(sanitize_text_field(is_scalar($v)?(string)$v:''),0,$n);}

/** Code from the browser. Tags stay, because the dashboard only ever shows it as text. */
function velocity_raw($v,$n){return mb_substr((string)preg_replace('/[^\P{C}\n\t]+/u','',wp_check_invalid_utf8(is_string($v)?$v:'')),0,$n);}

function velocity_rest_save($q){
	$s=velocity_settings(true);
	$msg=[];$purge=false;
	if(is_array($q['on'])){
		$blocked=velocity_blocked();
		$was=$s['on'];
		$s['on']=[];
		foreach(velocity_known_features() as $k=>$x)if(!empty($q['on'][$k])){if(isset($blocked[$k]))$msg[$k]=$blocked[$k];else $s['on'][$k]=1;}
		if(is_string($q['mode']))$s['mode']=isset(velocity_modes()[$q['mode']])?$q['mode']:'';
		if($s['mode']==='custom')$s['custom']=array_keys($s['on']);
		$purge=$was!==$s['on'];}
	if(is_array($q['opt']))foreach($q['opt'] as $f=>$v){
		if(!isset(VELOCITY_OPT[$f]))continue;
		// Null puts the defaults back. Where images live is not a preference to reset.
		if($v===null)$s['opt'][$f]=array_intersect_key($s['opt'][$f]??[],['urls'=>1]);
		if(is_array($v))foreach(array_intersect_key($v,VELOCITY_OPT[$f]) as $k=>$x){
			$x=velocity_option_clean($f,$k,$x);
			if($x===VELOCITY_OPT[$f][$k])unset($s['opt'][$f][$k]);else $s['opt'][$f][$k]=$x;}
		if(empty($s['opt'][$f]))unset($s['opt'][$f]);
		// These change nothing in a page that is already cached.
		if(!empty($s['on'][$f])&&!in_array($f,['webp','heartbeat','warm','browser_cache'],true))$purge=true;}
	if(is_string($q['skip_files'])){$s['skip_files']=implode("\n",array_slice(velocity_lines(wp_strip_all_tags(wp_check_invalid_utf8($q['skip_files']))),0,200));$purge=true;}
	if($q['autofix']!==null)$s['autofix']=(int)(bool)$q['autofix'];
	if($q['share']!==null&&!defined('VELOCITY_REPORTS'))$s['share']=(int)(bool)$q['share'];
	update_option('velocity',$s,true);
	velocity_settings(true);
	$err=is_array($q['on'])||is_array($q['opt'])?velocity_apply($s):[];
	if($err){
		foreach($err as $k=>$x)unset($s['on'][$k]);
		update_option('velocity',$s,true);
		velocity_apply(velocity_settings(true));}
	if($q['share'])velocity_report_queue();
	if($purge)velocity_purge();
	return ['on'=>(object)$s['on'],'mode'=>$s['mode'],'custom'=>$s['custom'],'opt'=>velocity_all_options(),'messages'=>(object)($err+$msg)];}

function velocity_all_options(){
	$r=[];
	foreach(VELOCITY_OPT as $f=>$x)$r[$f]=velocity_opt($f);
	return $r;}

/** Problem list for the dashboard, newest first. */
function velocity_problems(){
	$l=velocity_log_all();
	uasort($l,function($a,$b){return $b['last']<=>$a['last'];});
	$r=[];
	foreach($l as $id=>$e)$r[]=['id'=>$id]+$e;
	return $r;}

/** Stores the result of a health check and what it proved about each problem. */
function velocity_rest_health($q){
	$known=velocity_known_features();
	$rows=function($a,$n,$w,$len){$r=[];foreach(array_slice((array)$a,0,$n) as $x)if(is_array($x))$r[]=array_map(function($v)use($len){return velocity_text($v,$len);},array_slice(array_values($x),0,$w));return $r;};
	$h=['v'=>2,'time'=>time(),'on'=>[],'issues'=>[],'rows'=>$rows($q['rows'],16,9,120),'setup'=>[],'own'=>[],'note'=>velocity_text($q['note'])];
	foreach((array)$q['on'] as $k)if(isset($known[$k]))$h['on'][]=$k;
	foreach(array_slice((array)$q['setup'],0,20) as $x)if(is_array($x))$h['setup'][]=[in_array($x[0]??'',['ok','care','problem'],true)?$x[0]:'care',velocity_text($x[1]??'',120),velocity_text($x[2]??'',500)];
	$parts=function($x)use($rows){
		$i=['facts'=>$rows($x['facts']??[],12,2,400),'code'=>velocity_raw($x['code']??'',1600),'stack'=>velocity_raw($x['stack']??'',1200),'items'=>[]];
		foreach(array_slice((array)($x['items']??[]),0,6) as $e)if(is_array($e))$i['items'][]=['name'=>velocity_text($e['name']??'',80),'sel'=>velocity_text($e['sel']??'',200),'note'=>velocity_text($e['note']??'',300),'html'=>velocity_raw($e['html']??'',400)];
		return $i;};
	foreach(array_slice((array)$q['own'],0,10) as $x)if(is_array($x))$h['own'][]=['kind'=>in_array($x['kind']??'',['js','file','images','wide'],true)?$x['kind']:'js','text'=>velocity_text($x['text']??''),'msg'=>velocity_text($x['msg']??''),'where'=>velocity_text($x['where']??''),'path'=>velocity_text($x['path']??'')]+$parts($x);
	$log=[];$keep=[];
	foreach(array_slice((array)$q['issues'],0,12) as $x){
		if(!is_array($x))continue;
		$f=isset($known[$x['feature']??''])?$x['feature']:'';
		$t=in_array($x['kind']??'',['js','layout','shift','links','controls','freeze','load','gone','wide','images','fonts'],true)?$x['kind']:'layout';
		$i=['kind'=>$t,'feature'=>$f,'fixed'=>min(2,max(0,(int)($x['fixed']??0))),'level'=>($x['level']??'')==='problem'?'problem':'care','where'=>velocity_text($x['where']??''),'path'=>velocity_text($x['path']??''),'text'=>velocity_text($x['text']??''),'msg'=>velocity_text($x['msg']??''),'before'=>velocity_text($x['before']??'',80),'after'=>velocity_text($x['after']??'',80),'fix'=>null,'shots'=>[]]+$parts($x);
		if(is_array($x['fix']??null)&&isset(VELOCITY_OPT[$f][$x['fix'][0]??'']))$i['fix']=[$x['fix'][0],velocity_raw($x['fix'][1]??'',500)];
		foreach(array_slice((array)($x['shots']??[]),0,2) as $p)if(is_string($p)&&preg_match('/^[a-f0-9]{32}\.(?:webp|jpg)$/D',$p)){$i['shots'][]=$p;$keep[$p]=1;}
		$h['issues'][]=$i;
		// The list of problems and the reports know fewer kinds.
		$k=['gone'=>'layout','wide'=>'layout','images'=>'load','fonts'=>'load'][$t]??$t;
		if($i['level']==='problem'||$t==='js')$log[]=['type'=>$k,'msg'=>$t==='js'?$i['msg']:$i['text'],'file'=>velocity_text($x['file']??'',200),'page'=>$i['path'],'by'=>'velocity','feature'=>$f,'fixed'=>(int)!empty($i['fixed']),'checked'=>1];}
	foreach(glob(VELOCITY_CACHE.'/shots/*')?:[] as $f)if(!isset($keep[basename($f)]))@unlink($f);
	$l=velocity_log_all();
	foreach(array_slice((array)$q['seen'],0,20) as $x)if(is_array($x)&&isset($l[$x['id']??''])&&$l[$x['id']]['by']==='')$log[]=['id'=>$x['id'],'type'=>$l[$x['id']]['type'],'msg'=>$l[$x['id']]['msg'],'by'=>($x['by']??'')==='site'?'site':'','checked'=>1];
	foreach(array_slice((array)$q['conflicts'],0,5) as $x)$log[]=['type'=>'conflict','msg'=>velocity_text($x),'by'=>'site','checked'=>1];
	if($log)velocity_log($log);
	update_option('velocity_health',$h,false);
	return ['health'=>$h,'problems'=>velocity_problems()];}

/** Saves one picture of a problem. They show public pages, get a name nobody can guess and are removed by the next check. */
function velocity_rest_shot($q){
	$d=is_string($q['data'])&&strlen($q['data'])<900000&&preg_match('#^data:image/(webp|jpeg);base64,([A-Za-z0-9+/=]+)$#D',$q['data'],$m)?base64_decode($m[2],true):false;
	$s=$d?@getimagesizefromstring($d):false;
	if(!$s||$s['mime']!=='image/'.$m[1]||$s[0]>2000||$s[1]>2000||count(glob(VELOCITY_CACHE.'/shots/*')?:[])>80)return new WP_Error('velocity',__('The picture was not accepted.','velocity'),['status'=>400]);
	$n=bin2hex(random_bytes(16)).($m[1]==='webp'?'.webp':'.jpg');
	if(!wp_mkdir_p(VELOCITY_CACHE.'/shots')||!velocity_write(VELOCITY_CACHE.'/shots/'.$n,$d))return new WP_Error('velocity',__('The picture could not be saved.','velocity'),['status'=>500]);
	return ['name'=>$n];}

function velocity_rest_clear(){delete_option('velocity_log');delete_option('velocity_health');velocity_rmdir(VELOCITY_CACHE.'/shots');return ['problems'=>[]];}

/** What a developer needs to know about this site. Read only when the issue list is downloaded. */
function velocity_rest_site(){
	require_once ABSPATH.'wp-admin/includes/plugin.php';
	$new=function($t,$k){$u=get_site_transient('update_'.$t);$x=(array)($u->response[$k]??[]);return isset($x['new_version'])?', update to '.$x['new_version'].' available':'';};
	$one=function($t){return $t->get('Name').' '.$t->get('Version').' (themes/'.$t->get_stylesheet().')';};
	$th=wp_get_theme();$up=$th->parent();$p=[];
	foreach(get_plugins() as $f=>$x)if(is_plugin_active($f))$p[]=$x['Name'].' '.$x['Version'].' ('.(dirname($f)==='.'?$f:dirname($f)).')'.$new('plugins',$f);
	foreach(get_mu_plugins() as $f=>$x)$p[]=($x['Name']?:$f).' (mu-plugins/'.$f.', always active)';
	return ['url'=>home_url('/'),'info'=>[['WordPress',get_bloginfo('version')],['PHP',PHP_VERSION],['Server',strtok(sanitize_text_field($_SERVER['SERVER_SOFTWARE']??''),' ')],['Theme',$one($th).$new('themes',$th->get_stylesheet())],['Parent theme',$up?$one($up).$new('themes',$up->get_stylesheet()):'none, '.$th->get('Name').' is not a child theme']],'plugins'=>$p];}

function velocity_rest_purge(){velocity_purge();return ['ok'=>true];}

function velocity_can_rewrite(){return !empty($GLOBALS['is_apache'])||stripos($_SERVER['SERVER_SOFTWARE']??'','litespeed')!==false;}

/** Converts the images of the media library, one short step per call. */
function velocity_rest_media($q){
	require_once VELOCITY_DIR.'inc/media.php';
	$do=(string)$q['do'];
	if(!in_array($do,['convert','links','undo_links','undo'],true))return velocity_media_status();
	$b=velocity_blocked();
	if($do==='convert'&&isset($b['webp']))return new WP_Error('velocity',$b['webp'],['status'=>400]);
	$s=velocity_settings(true);
	$r=velocity_media_step($do,is_string($q['cursor'])?$q['cursor']:'');
	// The server only needs rules while the addresses stay the same.
	$rules=$do==='undo'?($r['finished']?0:$s['rewrite']):(int)(velocity_opt('webp')['urls']==='keep'&&velocity_can_rewrite());
	$media=$do==='undo'&&$r['finished']?0:1;
	if($rules!==(int)$s['rewrite']||$media!==(int)$s['media']){
		$s=velocity_settings(true);
		$s['rewrite']=$rules;$s['media']=$media;
		update_option('velocity',$s,true);
		$e=velocity_apply(velocity_settings(true));
		if(isset($e['webp']))$r['warning']=$e['webp'];}
	return $r;}

/** Facts about the server that a browser cannot see. */
function velocity_facts(){
	global $wpdb;
	$n=$b=0;
	$d=VELOCITY_CACHE.'/pages';
	if(is_dir($d))foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d,FilesystemIterator::SKIP_DOTS)) as $f){if(substr($f->getFilename(),-5)==='.html')$n++;$b+=$f->getSize();if($n>=5000)break;}
	$o=function_exists('opcache_get_status')?@opcache_get_status(false):null;
	return ['pages'=>$n,'bytes'=>$b,'php'=>PHP_VERSION,'opcache'=>$o===null||$o===false?(ini_get('opcache.enable')?2:0):(int)!empty($o['opcache_enabled']),'object'=>(bool)wp_using_ext_object_cache(),
		'autoload'=>(int)$wpdb->get_var("SELECT SUM(LENGTH(option_value)) FROM $wpdb->options WHERE autoload IN ('yes','on','auto','auto-on')"),
		'writable'=>wp_mkdir_p(VELOCITY_CACHE)&&wp_is_writable(VELOCITY_CACHE),'dropin'=>is_file(WP_CONTENT_DIR.'/advanced-cache.php')&&strpos((string)file_get_contents(WP_CONTENT_DIR.'/advanced-cache.php'),'velocity_serve')!==false&&defined('WP_CACHE')&&WP_CACHE,
		'debug'=>defined('WP_DEBUG')&&WP_DEBUG&&(!defined('WP_DEBUG_DISPLAY')||WP_DEBUG_DISPLAY),'plugins'=>count((array)get_option('active_plugins'))];}

/** Gives the browser what it needs to test the site: sample pages, a token and facts it cannot see itself. */
function velocity_rest_scan($q){
	$pages=[[__('Home page','velocity'),home_url('/')]];
	$add=function($l,$u)use(&$pages){
		if(!$u||is_wp_error($u))return;
		foreach($pages as $p)if(untrailingslashit($p[1])===untrailingslashit($u))return;
		$pages[]=[$l,$u];};
	$types=['product'=>__('Product page','velocity'),'post'=>__('Blog post','velocity'),'page'=>__('Page','velocity')];
	foreach($types as $t=>$l){
		if(count($pages)>2||!post_type_exists($t))continue;
		$x=get_posts(['post_type'=>$t,'numberposts'=>1,'has_password'=>false,'post__not_in'=>array_filter([(int)get_option('page_on_front'),(int)get_option('page_for_posts'),(int)get_option('woocommerce_cart_page_id'),(int)get_option('woocommerce_checkout_page_id'),(int)get_option('woocommerce_myaccount_page_id')])]);
		if($x)$add($l,get_permalink($x[0]));}
	$n=(array)wp_count_attachments(['image/jpeg','image/png']);
	unset($n['trash']);
	$other=[];
	foreach(['wp-rocket/wp-rocket.php'=>'WP Rocket','w3-total-cache/w3-total-cache.php'=>'W3 Total Cache','wp-super-cache/wp-cache.php'=>'WP Super Cache','litespeed-cache/litespeed-cache.php'=>'LiteSpeed Cache','wp-fastest-cache/wpFastestCache.php'=>'WP Fastest Cache','autoptimize/autoptimize.php'=>'Autoptimize','sg-cachepress/sg-cachepress.php'=>'SiteGround Speed Optimizer','hummingbird-performance/wp-hummingbird.php'=>'Hummingbird','flying-press/flying-press.php'=>'FlyingPress','perfmatters/perfmatters.php'=>'Perfmatters','breeze/breeze.php'=>'Breeze','nitropack/main.php'=>'NitroPack','wp-optimize/wp-optimize.php'=>'WP-Optimize','jetpack-boost/jetpack-boost.php'=>'Jetpack Boost','cache-enabler/cache-enabler.php'=>'Cache Enabler'] as $f=>$l)if(in_array($f,(array)get_option('active_plugins'),true))$other[]=$l;
	return ['token'=>velocity_token(),'pages'=>$pages,'images'=>array_sum(array_map('intval',$n)),'webp'=>$q['quick']?null:velocity_webp_sample(),'emoji'=>(int)@filesize(ABSPATH.WPINC.'/js/wp-emoji-release.min.js'),'others'=>$other,'facts'=>velocity_facts(),'blocked'=>(object)velocity_blocked()];}

/** Converts one real image in a temporary file to see how much smaller it gets. */
function velocity_webp_sample(){
	if(!wp_image_editor_supports(['mime_type'=>'image/webp']))return null;
	$x=get_posts(['post_type'=>'attachment','post_mime_type'=>'image/jpeg','post_status'=>'inherit','numberposts'=>1]);
	if(!$x)return null;
	$i=image_get_intermediate_size($x[0]->ID,'large');
	$f=$i&&!empty($i['path'])?wp_get_upload_dir()['basedir'].'/'.$i['path']:get_attached_file($x[0]->ID);
	if(!$f||!is_file($f)||filesize($f)>4*MB_IN_BYTES||!preg_match('/\.jpe?g$/i',$f))return null;
	$e=wp_get_image_editor($f);
	if(is_wp_error($e))return null;
	require_once ABSPATH.'wp-admin/includes/file.php';
	$t=wp_tempnam('velocity');
	$r=$e->save($t.'.webp','image/webp');
	$n=is_wp_error($r)?0:(int)@filesize($r['path']);
	if(!is_wp_error($r))@unlink($r['path']);
	@unlink($t);
	return $n?['from'=>filesize($f),'to'=>$n]:null;}

/** Stores the last report. It is not autoloaded, so it costs visitors nothing. */
function velocity_rest_report($q){
	$known=velocity_known_features();
	$text=function($v,$n=400){return velocity_text($v,$n);};
	$r=['time'=>time(),'pages'=>[],'top'=>[],'features'=>[],'warn'=>[],'suggest'=>isset(velocity_modes()[$q['suggest']??''])?$q['suggest']:'balanced'];
	foreach(array_slice((array)$q['pages'],0,5) as $p)$r['pages'][]=$text($p);
	foreach(array_slice((array)$q['warn'],0,8) as $p)$r['warn'][]=$text($p);
	foreach(array_slice((array)$q['top'],0,6) as $p)if(is_array($p))$r['top'][]=[$text($p[0]??'',60),$text($p[1]??'',60)];
	foreach((array)$q['features'] as $k=>$f){
		if(!isset($known[$k])||!is_array($f))continue;
		$r['features'][$k]=['level'=>in_array($f['level']??'',['high','medium','low','none'],true)?$f['level']:'none','risk'=>in_array($f['risk']??'',['safe','care','problem'],true)?$f['risk']:'care','ms'=>max(0,min(60000,(int)($f['ms']??0))),'gain'=>$text($f['gain']??'',160),'riskText'=>$text($f['riskText']??''),'facts'=>array_map($text,array_slice(array_values((array)($f['facts']??[])),0,5))];}
	update_option('velocity_report',$r,false);
	return $r;}
