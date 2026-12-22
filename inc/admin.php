<?php
/** Dashboard page and its REST endpoints. Only loaded in the admin area. */
defined('ABSPATH')||exit;
require_once VELOCITY_DIR.'inc/features.php';
require_once VELOCITY_DIR.'inc/setup.php';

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
		wp_add_inline_script('velocity','window.VELOCITY='.wp_json_encode(['api'=>rest_url('velocity/v1/'),'nonce'=>wp_create_nonce('wp_rest'),'on'=>(object)array_filter((array)velocity_settings()['on']),'plan'=>velocity_settings()['preset'],'plans'=>$plans,'blocked'=>(object)velocity_blocked(),'nginx'=>velocity_nginx(),'probe'=>plugins_url('assets/delay.min.js',VELOCITY_FILE),'result'=>get_option('velocity_report')?:null],JSON_HEX_TAG|JSON_HEX_AMP).';','before');});});

add_filter('plugin_action_links_'.plugin_basename(VELOCITY_FILE),function($l){array_unshift($l,'<a href="'.esc_url(admin_url('admin.php?page=velocity')).'">'.esc_html__('Dashboard','velocity').'</a>');return $l;});

add_action('admin_post_velocity_purge',function(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('You are not allowed to do this.','velocity'),403);
	check_admin_referer('velocity_purge');
	if(!empty($_GET['url']))velocity_purge(esc_url_raw(wp_unslash($_GET['url'])));else velocity_purge();
	wp_safe_redirect(wp_get_referer()?:admin_url());
	exit;});

function velocity_rest(){
	$can=function(){return current_user_can('manage_options');};
	foreach(['save'=>'velocity_rest_save','scan'=>'velocity_rest_scan','report'=>'velocity_rest_report','purge'=>'velocity_rest_purge'] as $r=>$f)register_rest_route('velocity/v1','/'.$r,['methods'=>'POST','callback'=>$f,'permission_callback'=>$can]);}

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
	if($q['ttl']!==null)$s['ttl']=min(720,max(1,(int)$q['ttl']));
	update_option('velocity',$s,true);
	velocity_settings(true);
	$err=velocity_apply($s);
	if($err){
		foreach($err as $k=>$x)unset($s['on'][$k]);
		update_option('velocity',$s,true);
		velocity_apply(velocity_settings(true));}
	velocity_purge();
	return ['on'=>(object)$s['on'],'plan'=>$s['preset'],'messages'=>(object)($err+$msg)];}

function velocity_rest_purge(){velocity_purge();return ['ok'=>true];}

/** Gives the browser what it needs to test the site: sample pages, a token and facts it cannot see itself. */
function velocity_rest_scan(){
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
	return ['token'=>velocity_token(),'pages'=>$pages,'images'=>array_sum(array_map('intval',$n)),'webp'=>velocity_webp_sample(),'emoji'=>(int)@filesize(ABSPATH.WPINC.'/js/wp-emoji-release.min.js'),'others'=>$other,'blocked'=>(object)velocity_blocked()];}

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
	?>
<div class="wrap vl" id="velocity"><h1 class="screen-reader-text">Velocity</h1><hr class="wp-header-end">
<header class="vl-head"><div><strong class="vl-logo">Velocity</strong><p id="vl-state"></p></div>
<div class="vl-act"><button type="button" class="vl-btn vl-ghost" id="vl-purge"><?php esc_html_e('Clear cache','velocity');?></button><button type="button" class="vl-btn vl-main" id="vl-scan"><?php esc_html_e('Analyze my site','velocity');?></button></div></header>
<div class="vl-prog" id="vl-prog" hidden><div class="vl-bar"><i></i></div><p role="status" aria-live="polite"></p></div>
<div id="vl-warn"></div>
<dl class="vl-top" id="vl-top" hidden></dl>
<h2><?php esc_html_e('Choose a plan','velocity');?></h2>
<p class="vl-sub"><?php esc_html_e('A plan switches the features below for you. You can still change any of them. Times are estimates for a phone on a slow 4G connection.','velocity');?></p>
<div class="vl-plans" role="group" aria-label="<?php esc_attr_e('Plans','velocity');?>"><?php foreach(velocity_plans() as $k=>$p):?><button type="button" class="vl-plan" data-plan="<?php echo esc_attr($k);?>" aria-pressed="false"><span class="vl-tag" hidden><?php esc_html_e('Suggested for your site','velocity');?></span><b><?php echo esc_html($p[0]);?></b><span><?php echo esc_html($p[1]);?></span><em><?php echo esc_html(sprintf(/* translators: %d: number of features */__('%d features','velocity'),count($p[2])));?></em></button><?php endforeach;?></div>
<?php foreach(velocity_features() as $g):?><section class="vl-group"><h2><?php echo esc_html($g[0]);?></h2><ul><?php foreach($g[1] as $k=>$f):?><li class="vl-row" data-f="<?php echo esc_attr($k);?>"><div class="vl-line"><div><label for="vl-<?php echo esc_attr($k);?>"><?php echo esc_html($f[0]);?></label><p id="vl-d-<?php echo esc_attr($k);?>"><?php echo esc_html($f[1]);?></p></div><input type="checkbox" role="switch" id="vl-<?php echo esc_attr($k);?>" aria-describedby="vl-d-<?php echo esc_attr($k);?>"<?php checked(!empty($s['on'][$k]));disabled(isset($b[$k])&&empty($s['on'][$k]));?>></div><div class="vl-note"<?php echo isset($b[$k])?'':' hidden';?>><?php if(isset($b[$k]))echo '<p>'.esc_html($b[$k]).'</p>';?></div></li><?php endforeach;?></ul></section><?php endforeach;?>
<details class="vl-more"><summary><?php esc_html_e('Exclusions and cache lifetime','velocity');?></summary><form id="vl-form"><label><?php esc_html_e('Never cache these pages','velocity');?><small><?php esc_html_e('One per line. Use * for anything, for example /members/*','velocity');?></small><textarea name="skip_urls" rows="4"><?php echo esc_textarea($s['skip_urls']);?></textarea></label><label><?php esc_html_e('Never touch these files or scripts','velocity');?><small><?php esc_html_e('One per line. Part of the file name or code is enough, for example slider.js','velocity');?></small><textarea name="skip_files" rows="4"><?php echo esc_textarea($s['skip_files']);?></textarea></label><label><?php esc_html_e('Rebuild cached pages after (hours)','velocity');?><small><?php esc_html_e('10 is a good default. Longer than 12 can break forms on some sites.','velocity');?></small><input type="number" name="ttl" min="1" max="720" value="<?php echo (int)$s['ttl'];?>"></label><button class="vl-btn vl-main"><?php esc_html_e('Save','velocity');?></button></form></details>
<div class="vl-toast" id="vl-toast" role="status" aria-live="polite"></div></div>
<?php }
