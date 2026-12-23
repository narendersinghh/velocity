<?php
/** Problem list: collects errors, keeps each one once, and can report them anonymously to the developers. Loaded only when there is something to record. */
defined('ABSPATH')||exit;

/** Removes numbers, addresses of this site and personal data, so the same problem always gets the same id. */
function velocity_clean($v,$n=300){
	$v=is_scalar($v)?wp_strip_all_tags((string)$v):'';
	$v=preg_replace(['/[\w.+-]+@[\w-]+\.[\w.-]+/','/([?&][\w-]+=)[^&\s"\']+/','/\b[a-f0-9]{24,}\b/i','/[\x00-\x1F\x7F]+/'],['[email]','$1…','[key]',' '],$v)??'';
	return mb_substr(trim(str_replace([untrailingslashit(ABSPATH),home_url()],'',$v)),0,$n);}

function velocity_log_all(){
	$l=get_option('velocity_log');
	return is_array($l)?$l:[];}

function velocity_log_id($type,$msg){return substr(md5($type.'|'.preg_replace('/\d+/','#',velocity_clean($msg))),0,12);}

/** Adds or updates problems. "by" is velocity, site or an empty string when nobody has checked yet. */
function velocity_log($items){
	$l=velocity_log_all();$old=$l;$now=time();
	foreach($items as $e){
		$msg=velocity_clean($e['msg']??'');
		if($msg==='')continue;
		$id=$e['id']??velocity_log_id($e['type'],$msg);
		$was=$l[$id]??null;
		if(!$was)$was=['type'=>$e['type'],'msg'=>$msg,'file'=>'','page'=>'','browser'=>'','by'=>'','feature'=>'','fixed'=>0,'checked'=>0,'first'=>$now,'last'=>0];
		foreach(['file','page','browser'] as $k)if(!empty($e[$k])&&$was[$k]==='')$was[$k]=velocity_clean($e[$k],200);
		foreach(['by','feature','fixed','checked'] as $k)if(!empty($e[$k]))$was[$k]=is_string($e[$k])?sanitize_key($e[$k]):(int)$e[$k];
		// An hourly time stamp is enough. It keeps a repeated error from writing to the database each time.
		if($now-$was['last']>=HOUR_IN_SECONDS)$was['last']=$now;
		$was['seen']=VELOCITY_VER;
		$l[$id]=$was;}
	if($l===$old)return $l;
	if(count($l)>40){uasort($l,function($a,$b){return $b['last']<=>$a['last'];});$l=array_slice($l,0,40,true);}
	update_option('velocity_log',$l,false);
	velocity_report_queue();
	return $l;}

/** PHP crashes. Called at the end of a request that died. */
function velocity_log_fatal($e){
	$f=wp_normalize_path($e['file']);
	$mine=strpos($f,wp_normalize_path(VELOCITY_DIR))===0;
	if(!$mine&&!velocity_on('watch'))return;
	$x=['type'=>'php','msg'=>strtok($e['message'],"\n"),'file'=>$f.':'.$e['line'],'page'=>strtok($_SERVER['REQUEST_URI']??'','?'),'by'=>$mine?'velocity':'site','checked'=>1];
	$s=velocity_settings(true);
	if($mine&&$s['autofix']){
		// These three do the heavy work while a page is built. Without them the site keeps running.
		$off=array_intersect(['unused_css','minify_js','minify_css'],array_keys(array_filter((array)$s['on'])));
		if($off){
			foreach($off as $k)unset($s['on'][$k]);
						update_option('velocity',$s,true);
			$x['fixed']=1;
			$x['feature']=reset($off);}}
	velocity_log([$x]);}

/** Receives script errors from visitors' browsers. Public, so it accepts very little. */
function velocity_rest_seen($q){
	$o=wp_parse_url((string)$q->get_header('origin'),PHP_URL_HOST);
	$b=$q->get_body();
	$j=strlen($b)<3000?json_decode($b,true):null;
	if(!velocity_on('watch')||!is_array($j)||strcasecmp((string)$o,(string)wp_parse_url(home_url(),PHP_URL_HOST))!==0)return new WP_Error('velocity','',['status'=>403]);
	$minute=(int)(time()/60);
	$r=(array)get_option('velocity_rate',[]);
	$n=($r['m']??0)===$minute?$r['n']:0;
	if($n>=6)return ['ok'=>false];
	$items=[];
	$ignore=velocity_lines(velocity_opt('watch')['ignore']);
	foreach(array_slice((array)($j['e']??[]),0,3) as $e){
		$m=velocity_clean($e[0]??'');$f=velocity_clean($e[1]??'',200);
		if(strlen($m)<8||preg_match('/^Script error|ResizeObserver loop/i',$m)||preg_match('/extension:\/\//i',$m.$f))continue;
		foreach($ignore as $x)if(stripos($m.' '.$f,$x)!==false)continue 2;
		$items[]=['type'=>'js','msg'=>$m,'file'=>$f,'page'=>strtok(velocity_clean($j['p']??'/',200),'?'),'browser'=>velocity_browser($q->get_header('user_agent'))];}
	// Known problems do not count, new ones are limited to six a minute.
	$l=velocity_log_all();
	foreach($items as $e)if(!isset($l[velocity_log_id('js',$e['msg'])])){update_option('velocity_rate',['m'=>$minute,'n'=>$n+1],false);break;}
	if($items)velocity_log($items);
	return ['ok'=>true];}

function velocity_browser($ua){
	foreach(['Edg'=>'Edge','OPR'=>'Opera','SamsungBrowser'=>'Samsung Internet','Firefox'=>'Firefox','CriOS'=>'Chrome on iOS','Chrome'=>'Chrome','Version'=>'Safari'] as $k=>$n)if(preg_match('/\b'.$k.'\/(\d+)/',(string)$ua,$m))return $n.' '.$m[1].(strpos($ua,'Mobile')?', phone':'');
	return '';}

/** Sends after the page is finished, so nobody waits. */
function velocity_report_queue(){
	static $queued=false;
	if($queued||!velocity_share_on())return;
	$queued=true;
	register_shutdown_function(function(){
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
		velocity_share();});}

/* ---------- What may leave this site ---------- */
/** Folders of plugins and themes that are on WordPress.org. Others are often made for one client and carry the client's name. */
function velocity_known(){
	$k=[];
	foreach(['plugins','themes'] as $t){$u=get_site_transient('update_'.$t);$k[$t]=array_keys(array_merge((array)($u->response??[]),(array)($u->no_update??[])));}
	$k['plugins']=array_map('dirname',$k['plugins']);
	$k['plugins'][]=dirname(plugin_basename(VELOCITY_FILE));
	// Well-known products that are sold elsewhere. Their names say nothing about the owner of a site either.
	array_push($k['plugins'],'elementor-pro','js_composer','revslider','LayerSlider','gravityforms','advanced-custom-fields-pro','divi-builder','bb-plugin','oxygen','sitepress-multilingual-cms','jet-elements','jet-menu','jet-engine','wp-rocket','perfmatters','flying-press','wpforms','essential-grid','fusion-builder','fusion-core','woocommerce-subscriptions','slider-revolution');
	array_push($k['themes'],'Divi','Extra','Avada','bricks','betheme','flatsome','enfold','dt-the7','woodmart','porto','salient','bridge','Newspaper','bb-theme','jupiter','jupiterx','uncode','kallyas');
	return $k;}

/** Removes everything from a problem that points to this website. */
function velocity_mask($e,$known){
	$host=(string)wp_parse_url(home_url(),PHP_URL_HOST);
	$bare=(string)preg_replace('/^www\./i','',$host);
	// Only paths of WordPress, plugins and themes help. Page addresses and upload names can give the site away.
	$keep='(?:wp-(?:includes|admin)|wp-content/(?:plugins|themes|mu-plugins))/';
	foreach(['msg','file'] as $k){
		$x=preg_replace(['#(?:https?:)?//(?:www\.)?'.preg_quote($bare,'#').'(?::\d+)?(?:/(?!'.$keep.')[^\s"\'()<>]*)?#i','#(?<![\w./\]])/(?!'.$keep.')[\w%.~-][^\s"\'()<>]*#u'],['[site]','[path]'],$e[$k])??'';
		$x=str_ireplace([$host,$bare],'[site]',$x);
		$e[$k]=preg_replace_callback('#wp-content/(plugins|themes|mu-plugins)/([^/\s"\']+)#',function($m)use($known){return in_array($m[2],$known[$m[1]]??[],true)?$m[0]:'wp-content/'.$m[1].'/[custom]';},$x)??'';}
	// Faults that are not script errors name a style or an element here.
	if(in_array($e['type'],['js','php'],true)&&!preg_match('#^(?:\[site\])?/?'.$keep.'#',$e['file']))$e['file']=$e['file']===''?'':'Inline script';
	$e['page']=$e['page']===''?'':($e['page']==='/'?'Home page':'Inner page');
	// Quoted words of these come from the page itself.
	if(!in_array($e['type'],['js','php'],true))$e['msg']=preg_replace('/"[^"]*"/','"…"',$e['msg']);
	return $e;}

/** Versions that help to repeat a problem. */
function velocity_env($known){
	require_once ABSPATH.'wp-admin/includes/plugin.php';
	$th=wp_get_theme();$up=$th->parent();
	$theme=$th->get('Name').' '.$th->get('Version').($up?' (child of '.$up->get('Name').')':'');
	if(!in_array($th->get_stylesheet(),$known['themes'],true))$theme=$up&&in_array($th->get_template(),$known['themes'],true)?'child of '.$up->get('Name').' '.$up->get('Version'):'not on WordPress.org';
	$p=[];$other=0;
	foreach(get_plugins() as $f=>$x)if(is_plugin_active($f)){if(in_array(dirname($f),$known['plugins'],true))$p[]=$x['Name'].' '.$x['Version'];else $other++;}
	if($other)$p[]=$other.' not on WordPress.org';
	return ['theme'=>$theme,'plugins'=>$p,'features'=>array_keys(array_filter((array)velocity_settings()['on']))];}

/** Names of the features by key. */
function velocity_names(){
	require_once VELOCITY_DIR.'inc/features.php';
	$n=[];
	foreach(velocity_features() as $g)foreach($g[1] as $k=>$f)$n[$k]=$f[0];
	return $n;}

/* ---------- Anonymous reports to the developers of Velocity ---------- */
const VELOCITY_REPORTS_TO='https://velocity-reports.assetsweb.workers.dev/report';

/** Off until the owner says yes, here or in wp-config.php. */
function velocity_share_on(){return defined('VELOCITY_REPORTS')?(bool)VELOCITY_REPORTS:velocity_settings()['share']===1;}

/**
 * Only what a developer can act on: a crash inside Velocity, or a fault that a health check has proven, with the file, style or element behind it.
 * Warnings, measurements, other active plugins and errors nobody has proven stay on this site. Each problem is sent once per version.
 */
function velocity_shareable($e){
	if($e['by']!=='velocity'||!$e['checked']||in_array($e['type'],['conflict','freeze'],true)||$e['file']==='')return false;
	if($e['type']!=='php'&&$e['feature']==='')return false;
	return ($e['seen']??'')===VELOCITY_VER&&($e['shared']??'')!==VELOCITY_VER.$e['by'];}

function velocity_share(){
	$todo=array_slice(array_filter(velocity_log_all(),'velocity_shareable'),0,10,true);
	if(!$todo||(int)get_option('velocity_share_wait')>time()||get_transient('velocity_sharing'))return;
	set_transient('velocity_sharing',1,60);
	$known=velocity_known();
	$names=velocity_names();
	$env=velocity_env($known);
	$cut=function($v,$n=80){return mb_substr((string)$v,0,$n);};
	$items=[];
	foreach($todo as $e){
		$e=velocity_mask($e,$known);
		$items[]=['type'=>$e['type'],'msg'=>$e['msg'],'file'=>$cut($e['file'],200),'page'=>$e['page'],'browser'=>$cut($e['browser']),'by'=>$e['by']==='velocity'?'velocity':'','feature'=>$e['feature'],'label'=>$cut($names[$e['feature']]??''),'fixed'=>(int)$e['fixed']];}
	$body=wp_json_encode(['v'=>1,'site'=>substr(hash_hmac('sha256','report'.home_url(),velocity_settings()['secret']),0,32),'velocity'=>VELOCITY_VER,'wp'=>$cut(get_bloginfo('version'),30),'php'=>PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,'theme'=>$cut($env['theme']),'features'=>$env['features'],'plugins'=>array_map($cut,array_slice($env['plugins'],0,40)),'items'=>$items]);
	// The usual user agent of WordPress contains the site address.
	$r=wp_remote_post(VELOCITY_REPORTS_TO,['timeout'=>5,'redirection'=>0,'user-agent'=>'Velocity/'.VELOCITY_VER,'headers'=>['Content-Type'=>'application/json'],'body'=>$body]);
	$c=(int)wp_remote_retrieve_response_code($r);
	// 400 and 413 would fail again, so they count as done.
	if(in_array($c,[202,400,413],true)){
		$l=velocity_log_all();
		foreach($todo as $id=>$e)if(isset($l[$id]))$l[$id]['shared']=VELOCITY_VER.$e['by'];
		update_option('velocity_log',$l,false);
		if(get_option('velocity_share_wait'))delete_option('velocity_share_wait');}
	else update_option('velocity_share_wait',time()+($c===429?HOUR_IN_SECONDS:6*HOUR_IN_SECONDS),false);
	delete_transient('velocity_sharing');}
