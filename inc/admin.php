<?php
/** Dashboard page and its REST endpoints. Only loaded in the admin area. */
defined('ABSPATH')||exit;
require_once VELOCITY_DIR.'inc/features.php';
require_once VELOCITY_DIR.'inc/setup.php';
require_once VELOCITY_DIR.'inc/problems.php';

add_action('admin_menu',function(){
	$h=add_menu_page('Velocity','Velocity','manage_options','velocity','velocity_page','dashicons-performance',80);
	add_action('load-'.$h,function(){
		$b=velocity_blocked();
		$s=velocity_settings();
		// Repairs the drop-in if something removed it.
		if(!empty($s['on']['page_cache'])&&empty($b['page_cache'])&&!is_file(WP_CONTENT_DIR.'/advanced-cache.php'))velocity_apply($s);});
	add_action('admin_enqueue_scripts',function($x)use($h){
		if($x!==$h)return;
		wp_enqueue_style('velocity',plugins_url('assets/admin.min.css',VELOCITY_FILE),[],VELOCITY_VER);
		wp_enqueue_script('velocity',plugins_url('assets/admin.min.js',VELOCITY_FILE),[],VELOCITY_VER,true);
		$plans=[];
		foreach(velocity_plans() as $k=>$p)$plans[$k]=$p[2];
		wp_add_inline_script('velocity','window.VELOCITY='.wp_json_encode(['api'=>rest_url('velocity/v1/'),'nonce'=>wp_create_nonce('wp_rest'),'on'=>(object)array_filter((array)velocity_settings()['on']),'plan'=>velocity_settings()['preset'],'plans'=>$plans,'blocked'=>(object)velocity_blocked(),'nginx'=>velocity_nginx(),'probe'=>plugins_url('assets/delay.min.js',VELOCITY_FILE),'result'=>get_option('velocity_report')?:null,'health'=>get_option('velocity_health')?:null,'problems'=>velocity_problems(),'autofix'=>(bool)velocity_settings()['autofix'],'github'=>velocity_github_public(),'share'=>velocity_share_on(),'shareFixed'=>defined('VELOCITY_REPORTS')],JSON_HEX_TAG|JSON_HEX_AMP).';','before');});});

add_filter('plugin_action_links_'.plugin_basename(VELOCITY_FILE),function($l){array_unshift($l,'<a href="'.esc_url(admin_url('admin.php?page=velocity')).'">'.esc_html__('Dashboard','velocity').'</a>');return $l;});

add_action('admin_post_velocity_purge',function(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('You are not allowed to do this.','velocity'),403);
	check_admin_referer('velocity_purge');
	if(!empty($_GET['url']))velocity_purge(esc_url_raw(wp_unslash($_GET['url'])));else velocity_purge();
	wp_safe_redirect(wp_get_referer()?:admin_url());
	exit;});

/** Asked once. Nothing is sent before the answer. */
function velocity_ask($class){
	if(velocity_settings()['share']!==''||defined('VELOCITY_REPORTS')||!current_user_can('manage_options'))return;
	$u=function($v){return esc_url(wp_nonce_url(admin_url('admin-post.php?action=velocity_share&yes='.$v),'velocity_share'));};
	echo '<div class="',esc_attr($class),'"><p><b>',esc_html__('Help fix bugs in Velocity?','velocity'),'</b> ',esc_html__('Velocity can send anonymous problem reports to its developers: the error text, the feature behind it and the versions of WordPress, PHP, theme and plugins. The site address and visitor data are never included. Reports can appear in a public list of issues.','velocity'),'</p><p><a class="button button-primary" href="',$u(1),'">',esc_html__('Yes, send reports','velocity'),'</a> <a class="button" href="',$u(0),'">',esc_html__('No','velocity'),'</a></p></div>';}

add_action('load-plugins.php',function(){add_action('admin_notices',function(){velocity_ask('notice notice-info');});});

add_action('admin_post_velocity_share',function(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('You are not allowed to do this.','velocity'),403);
	check_admin_referer('velocity_share');
	velocity_share_set(!empty($_GET['yes']));
	wp_safe_redirect(wp_get_referer()?:admin_url('admin.php?page=velocity'));
	exit;});

function velocity_share_set($yes){
	$s=velocity_settings(true);
	$s['share']=(int)$yes;
	update_option('velocity',$s,true);
	velocity_settings(true);
	if($yes)velocity_report_queue();}

function velocity_rest(){
	$can=function(){return current_user_can('manage_options');};
	register_rest_route('velocity/v1','/seen',['methods'=>'POST','callback'=>'velocity_rest_seen','permission_callback'=>'__return_true']);
	foreach(['health'=>'velocity_rest_health','github'=>'velocity_rest_github','clear'=>'velocity_rest_clear','save'=>'velocity_rest_save','scan'=>'velocity_rest_scan','report'=>'velocity_rest_report','purge'=>'velocity_rest_purge'] as $r=>$f)register_rest_route('velocity/v1','/'.$r,['methods'=>'POST','callback'=>$f,'permission_callback'=>$can]);}

function velocity_rest_save($q){
	$s=velocity_settings(true);
	$blocked=velocity_blocked();
	$msg=[];
	if(is_array($q['on'])){
		$known=[];
		foreach(velocity_features() as $g)$known+=$g[1];
		$s['on']=[];
		foreach($known as $k=>$x)if(!empty($q['on'][$k])){if(isset($blocked[$k]))$msg[$k]=$blocked[$k];else $s['on'][$k]=1;}}
	if(is_string($q['plan']))$s['preset']=isset(velocity_plans()[$q['plan']])?$q['plan']:'';
	foreach(['skip_urls','skip_files'] as $k)if(is_string($q[$k]))$s[$k]=sanitize_textarea_field($q[$k]);
	if($q['autofix']!==null)$s['autofix']=(int)(bool)$q['autofix'];
	if($q['share']!==null&&!defined('VELOCITY_REPORTS'))$s['share']=(int)(bool)$q['share'];
	if($q['ttl']!==null)$s['ttl']=min(720,max(1,(int)$q['ttl']));
	update_option('velocity',$s,true);
	velocity_settings(true);
	$err=velocity_apply($s);
	if($err){
		foreach($err as $k=>$x)unset($s['on'][$k]);
		update_option('velocity',$s,true);
		velocity_apply(velocity_settings(true));}
	if($q['share'])velocity_report_queue();
	// These two change nothing on the pages.
	if($q['share']===null&&$q['autofix']===null)velocity_purge();
	return ['on'=>(object)$s['on'],'plan'=>$s['preset'],'messages'=>(object)($err+$msg)];}

/** Problem list for the dashboard, newest first, without anything secret. */
function velocity_problems(){
	$l=velocity_log_all();
	uasort($l,function($a,$b){return $b['last']<=>$a['last'];});
	$r=[];
	foreach($l as $id=>$e)$r[]=['id'=>$id]+$e;
	return $r;}

/** Stores the result of a health check and what it proved about each problem. */
function velocity_rest_health($q){
	$text=function($v,$n=300){return mb_substr(sanitize_text_field(is_scalar($v)?(string)$v:''),0,$n);};
	$known=[];
	foreach(velocity_features() as $g)$known+=$g[1];
	$h=['time'=>time(),'on'=>[],'issues'=>[],'rows'=>[],'own'=>[],'note'=>$text($q['note'])];
	foreach((array)$q['on'] as $k)if(isset($known[$k]))$h['on'][]=$k;
	foreach(array_slice((array)$q['own'],0,6) as $x)$h['own'][]=$text($x);
	foreach(array_slice((array)$q['rows'],0,12) as $x)if(is_array($x))$h['rows'][]=array_map($text,array_slice(array_values($x),0,7));
	$log=[];
	foreach(array_slice((array)$q['issues'],0,12) as $x){
		if(!is_array($x))continue;
		$f=isset($known[$x['feature']??''])?$x['feature']:'';
		$t=in_array($x['kind']??'',['js','layout','shift','links','controls','freeze','load'],true)?$x['kind']:'layout';
		$i=['kind'=>$t,'feature'=>$f,'fixed'=>empty($x['fixed'])?0:1,'level'=>($x['level']??'')==='problem'?'problem':'care','where'=>$text($x['where']??''),'text'=>$text($x['text']??'')];
		$h['issues'][]=$i;
		if($i['level']==='problem'||$t==='js')$log[]=['type'=>$t,'msg'=>$t==='js'?$text($x['msg']??''):$i['text'],'page'=>$text($x['path']??''),'by'=>'velocity','feature'=>$f,'fixed'=>$i['fixed'],'checked'=>1];}
	$l=velocity_log_all();
	foreach(array_slice((array)$q['seen'],0,20) as $x)if(is_array($x)&&isset($l[$x['id']??''])&&$l[$x['id']]['by']==='')$log[]=['id'=>$x['id'],'type'=>$l[$x['id']]['type'],'msg'=>$l[$x['id']]['msg'],'by'=>($x['by']??'')==='site'?'site':'','checked'=>1];
	foreach(array_slice((array)$q['conflicts'],0,5) as $x)$log[]=['type'=>'conflict','msg'=>$text($x),'by'=>'site','checked'=>1];
	if($log)velocity_log($log);
	update_option('velocity_health',$h,false);
	return ['health'=>$h,'problems'=>velocity_problems()];}

function velocity_rest_clear(){delete_option('velocity_log');delete_option('velocity_health');return ['problems'=>[]];}

/** Saves the GitHub connection and checks it at once. The token never leaves the server again. */
function velocity_rest_github($q){
	$g=velocity_github();
	$repo=trim(preg_replace('#^https?://github\.com/|(?:\.git)?/*$#i','',trim((string)$q['repo'])));
	if($repo!==''&&!preg_match('#^[A-Za-z0-9-]+/[\w.-]+$#',$repo))return new WP_Error('velocity',__('Write the repository as owner/name.','velocity'),['status'=>400]);
	$g['repo']=$repo;
	if(is_string($q['token'])&&trim($q['token'])!=='')$g['token']=preg_replace('/[^\w-]/','',$q['token']);
	if($repo==='')$g['token']='';
	$g['all']=(int)(bool)$q['all'];
	$g['error']='';$g['wait']=0;
	if($repo!==''&&$g['token']==='')$g['error']=__('Add a token, so Velocity can create issues.','velocity');
	if($repo!==''&&$g['token']!==''){
		$r=velocity_github_call($g,'GET','/issues?per_page=1');
		if(is_wp_error($r))$g['error']=$r->get_error_message();}
	velocity_github_save($g);
	if($repo!==''&&$g['error']===''){delete_transient('velocity_sending');velocity_report();$g=velocity_github();}
	return ['github'=>velocity_github_public(),'problems'=>velocity_problems()];}

function velocity_github_public(){
	$g=velocity_github();
	return ['repo'=>$g['repo'],'hasToken'=>$g['token']!=='','all'=>(bool)$g['all'],'error'=>$g['error'],'fixed'=>defined('VELOCITY_GITHUB_TOKEN')];}

function velocity_rest_purge(){velocity_purge();return ['ok'=>true];}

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
	return ['token'=>velocity_token(),'pages'=>$pages,'images'=>array_sum(array_map('intval',$n)),'webp'=>$q['quick']?null:velocity_webp_sample(),'emoji'=>(int)@filesize(ABSPATH.WPINC.'/js/wp-emoji-release.min.js'),'others'=>$other,'blocked'=>(object)velocity_blocked()];}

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
	$known=[];
	foreach(velocity_features() as $g)$known+=$g[1];
	$text=function($v,$n=400){return mb_substr(sanitize_text_field(is_scalar($v)?(string)$v:''),0,$n);};
	$r=['time'=>time(),'pages'=>[],'top'=>[],'features'=>[],'warn'=>[],'suggest'=>isset(velocity_plans()[$q['suggest']??''])?$q['suggest']:'balanced'];
	foreach(array_slice((array)$q['pages'],0,5) as $p)$r['pages'][]=$text($p);
	foreach(array_slice((array)$q['warn'],0,8) as $p)$r['warn'][]=$text($p);
	foreach(array_slice((array)$q['top'],0,6) as $p)if(is_array($p))$r['top'][]=[$text($p[0]??'',60),$text($p[1]??'',60)];
	foreach((array)$q['features'] as $k=>$f){
		if(!isset($known[$k])||!is_array($f))continue;
		$r['features'][$k]=['level'=>in_array($f['level']??'',['high','medium','low','none'],true)?$f['level']:'none','risk'=>in_array($f['risk']??'',['safe','care','problem'],true)?$f['risk']:'care','ms'=>max(0,min(60000,(int)($f['ms']??0))),'gain'=>$text($f['gain']??'',160),'riskText'=>$text($f['riskText']??''),'facts'=>array_map($text,array_slice(array_values((array)($f['facts']??[])),0,5))];}
	update_option('velocity_report',$r,false);
	return $r;}

function velocity_page(){
	$s=velocity_settings();
	$b=velocity_blocked();
	require_once VELOCITY_DIR.'inc/update.php';
	// Tries again what could not be sent earlier.
	velocity_report_queue();
	?>
<div class="wrap vl" id="velocity"><h1 class="screen-reader-text">Velocity</h1><hr class="wp-header-end">
<header class="vl-head"><div><strong class="vl-logo">Velocity</strong><p id="vl-state"></p></div>
<div class="vl-act"><button type="button" class="vl-btn vl-ghost" id="vl-purge"><?php esc_html_e('Clear cache','velocity');?></button><button type="button" class="vl-btn vl-ghost" id="vl-check"><?php esc_html_e('Check my site','velocity');?></button><button type="button" class="vl-btn vl-main" id="vl-scan"><?php esc_html_e('Analyze my site','velocity');?></button></div></header>
<div class="vl-prog" id="vl-prog" hidden><div class="vl-bar"><i></i></div><p role="status" aria-live="polite"></p></div>
<?php if($u=velocity_waiting()):?><div class="vl-update"><p><?php echo esc_html(sprintf(/* translators: 1: new version, 2: installed version */__('Velocity %1$s is available. You have %2$s.','velocity'),$u[0],VELOCITY_VER));?></p><a class="vl-btn vl-main" href="<?php echo esc_url($u[1]);?>"><?php esc_html_e('Update now','velocity');?></a></div><?php endif;?>
<?php velocity_ask('vl-ask');?>
<div id="vl-warn"></div>
<section class="vl-health" id="vl-health" aria-label="<?php esc_attr_e('Health check','velocity');?>" hidden></section>
<dl class="vl-top" id="vl-top" hidden></dl>
<h2><?php esc_html_e('Choose a plan','velocity');?></h2>
<p class="vl-sub"><?php esc_html_e('A plan switches the features below for you. You can still change any of them. Times are estimates for a phone on a slow 4G connection.','velocity');?></p>
<div class="vl-plans" role="group" aria-label="<?php esc_attr_e('Plans','velocity');?>"><?php foreach(velocity_plans() as $k=>$p):?><button type="button" class="vl-plan" data-plan="<?php echo esc_attr($k);?>" aria-pressed="false"><span class="vl-tag" hidden><?php esc_html_e('Suggested for your site','velocity');?></span><b><?php echo esc_html($p[0]);?></b><span><?php echo esc_html($p[1]);?></span><em><?php echo esc_html(sprintf(/* translators: %d: number of features */__('%d features','velocity'),count($p[2])));?></em></button><?php endforeach;?></div>
<?php foreach(velocity_features() as $g):?><section class="vl-group"><h2><?php echo esc_html($g[0]);?></h2><ul><?php foreach($g[1] as $k=>$f):?><li class="vl-row" data-f="<?php echo esc_attr($k);?>"><div class="vl-line"><div><label for="vl-<?php echo esc_attr($k);?>"><?php echo esc_html($f[0]);?></label><p id="vl-d-<?php echo esc_attr($k);?>"><?php echo esc_html($f[1]);?></p></div><input type="checkbox" role="switch" id="vl-<?php echo esc_attr($k);?>" aria-describedby="vl-d-<?php echo esc_attr($k);?>"<?php checked(!empty($s['on'][$k]));disabled(isset($b[$k])&&empty($s['on'][$k]));?>></div><div class="vl-note"<?php echo isset($b[$k])?'':' hidden';?>><?php if(isset($b[$k]))echo '<p>'.esc_html($b[$k]).'</p>';?></div></li><?php endforeach;?></ul></section><?php endforeach;?>
<section class="vl-group"><h2><?php esc_html_e('Problems','velocity');?></h2><p class="vl-sub"><?php esc_html_e('Errors from real visits, crashes and health checks are listed here once each. The oldest are dropped after 40.','velocity');?></p><ul id="vl-problems"></ul><button type="button" class="vl-link" id="vl-clear" hidden><?php esc_html_e('Clear the list','velocity');?></button></section>
<details class="vl-more"><summary><?php esc_html_e('Automatic fixes and problem reports','velocity');?></summary><form id="vl-git"><label class="vl-check"><input type="checkbox" name="autofix"> <span><?php esc_html_e('Turn a feature off when a check proves it causes a problem','velocity');?></span></label><label class="vl-check"><input type="checkbox" name="share"> <span><?php esc_html_e('Send anonymous problem reports to the developers of Velocity','velocity');?></span></label><label><?php esc_html_e('GitHub repository','velocity');?><small><?php esc_html_e('Only if you want issues in a repository of your own. Leave empty otherwise.','velocity');?></small><input type="text" name="repo" placeholder="owner/name" autocomplete="off" spellcheck="false"></label><label><?php esc_html_e('GitHub token','velocity');?><small><?php esc_html_e('A fine-grained token for this one repository with the permission "Issues: read and write" and nothing else.','velocity');?></small><input type="password" name="token" autocomplete="new-password"></label><label class="vl-check"><input type="checkbox" name="all"> <span><?php esc_html_e('Also report problems that Velocity did not cause','velocity');?></span></label><p class="vl-sub"><?php esc_html_e('Each issue contains the error text and the versions of WordPress, PHP, theme and plugins. The site address and page are added only if the repository is private. No visitor data.','velocity');?></p><button class="vl-btn vl-main"><?php esc_html_e('Save and test','velocity');?></button></form></details>
<details class="vl-more"><summary><?php esc_html_e('Exclusions and cache lifetime','velocity');?></summary><form id="vl-form"><label><?php esc_html_e('Never cache these pages','velocity');?><small><?php esc_html_e('One per line. Use * for anything, for example /members/*','velocity');?></small><textarea name="skip_urls" rows="4"><?php echo esc_textarea($s['skip_urls']);?></textarea></label><label><?php esc_html_e('Never touch these files or scripts','velocity');?><small><?php esc_html_e('One per line. Part of the file name or code is enough, for example slider.js','velocity');?></small><textarea name="skip_files" rows="4"><?php echo esc_textarea($s['skip_files']);?></textarea></label><label><?php esc_html_e('Rebuild cached pages after (hours)','velocity');?><small><?php esc_html_e('10 is a good default. Longer than 12 can break forms on some sites.','velocity');?></small><input type="number" name="ttl" min="1" max="720" value="<?php echo (int)$s['ttl'];?>"></label><button class="vl-btn vl-main"><?php esc_html_e('Save','velocity');?></button></form></details>
<div class="vl-toast" id="vl-toast" role="status" aria-live="polite"></div></div>
<?php }
