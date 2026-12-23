<?php
/**
 * Plugin Name: Velocity
 * Description: Lightweight, free performance plugin. Page caching, CSS and JavaScript optimization, smart image loading and a site analyzer that tells you what each option is worth before you turn it on.
 * Version: 0.2.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Velocity Team
 * Author URI: https://www.digitalnil.com
 * License: GPL-2.0-or-later
 * Update URI: https://github.com/narendersinghh/velocity
 * Text Domain: velocity
 */
defined('ABSPATH')||exit;
define('VELOCITY_VER','0.2.0');
define('VELOCITY_REPO','narendersinghh/velocity');
// Not "velocity", which can belong to another plugin on WordPress.org.
define('VELOCITY_SLUG','velocity-digitalnil');
define('VELOCITY_FILE',__FILE__);
define('VELOCITY_DIR',__DIR__.'/');
define('VELOCITY_CACHE',WP_CONTENT_DIR.'/cache/velocity');
// The drop-in may already have loaded this file.
if(!function_exists('velocity_key'))require VELOCITY_DIR.'inc/serve.php';
require VELOCITY_DIR.'inc/cache.php';

/** Default value of every option. Only values that differ from these are saved. */
const VELOCITY_OPT=[
	'page_cache'=>['life'=>10,'stale'=>1,'skip'=>'','params'=>'','cookies'=>''],
	'warm'=>['pages'=>''],
	'browser_cache'=>['days'=>365,'zip'=>1],
	'mobile_cache'=>['tablets'=>1],
	'minify_css'=>['inline'=>1,'skip'=>''],
	'unused_css'=>['full'=>'touch','keep'=>'','skip'=>''],
	'google_fonts'=>['display'=>'auto'],
	'minify_js'=>['skip'=>''],
	'defer_js'=>['jquery'=>0,'skip'=>''],
	'delay_js'=>['wait'=>8,'add'=>'','skip'=>''],
	'jquery_migrate'=>['pages'=>''],
	'lazy'=>['first'=>3,'iframes'=>1,'skip'=>''],
	'lcp'=>['min'=>300,'pick'=>'','skip'=>''],
	'dimensions'=>['skip'=>''],
	'youtube'=>['sharp'=>1,'nocookie'=>0,'skip'=>''],
	'webp'=>['quality'=>82,'max_w'=>2560,'max_h'=>2560,'png'=>1,'urls'=>'keep'],
	'watch'=>['visits'=>100,'ignore'=>''],
	'instant'=>['how'=>'prefetch','when'=>'moderate','skip'=>''],
	'heartbeat'=>['edit'=>60,'admin'=>'slow','front'=>'slow']];

/** All settings live in one autoloaded option, so the plugin adds no database query to a page view. */
function velocity_settings($reload=false){
	static $s=null;
	if($s!==null&&!$reload)return $s;
	$s=array_merge(['on'=>[],'mode'=>'','custom'=>[],'opt'=>[],'skip_files'=>'','secret'=>'','autofix'=>1,'share'=>'','rewrite'=>0,'media'=>0,'ver'=>''],(array)get_option('velocity',[]));
	// Saved by version 0.1.
	if(isset($s['ttl'])){
		if((int)$s['ttl']!==10)$s['opt']['page_cache']['life']=(int)$s['ttl'];
		if(!empty($s['skip_urls']))$s['opt']['page_cache']['skip']=$s['skip_urls'];
		$s['mode']=$s['preset']??'';
		unset($s['ttl'],$s['skip_urls'],$s['preset']);}
	return $s;}

/** Options of one feature. */
function velocity_opt($f){return array_merge(VELOCITY_OPT[$f]??[],(array)(velocity_settings()['opt'][$f]??[]));}

/** Signed, short-lived token that lets the analyzer load pages as a logged-out visitor. */
function velocity_token($check=null){
	$secret=velocity_settings()['secret'];
	if($secret==='')return $check===null?'':false;
	if($check===null){$x=time()+1200;return $x.'-'.hash_hmac('sha256','scan'.$x,$secret);}
	$p=explode('-',(string)$check,2);
	return count($p)===2&&ctype_digit($p[0])&&(int)$p[0]>time()&&hash_equals(hash_hmac('sha256','scan'.$p[0],$secret),$p[1]);}

function velocity_scanning(){
	static $r=null;
	if($r===null)$r=!empty($_GET['velocity_scan'])&&is_string($_GET['velocity_scan'])&&velocity_token($_GET['velocity_scan']);
	return $r;}

/** Features that are active for this request. The analyzer can try a single feature without saving it. */
function velocity_active(){
	static $on=null;
	if($on!==null)return $on;
	if(velocity_scanning())return $on=empty($_GET['velocity_try'])||!is_string($_GET['velocity_try'])?[]:array_fill_keys(explode(',',preg_replace('/[^a-z_,]/','',$_GET['velocity_try'])),1);
	return $on=isset($_GET['velocity_off'])?[]:array_filter((array)velocity_settings()['on']);}

function velocity_on($f){return !empty(velocity_active()[$f]);}

/** Lines of a text option. */
function velocity_lines($v){return $v===''?[]:array_values(array_filter(array_map('trim',explode("\n",(string)$v)),'strlen'));}

/** Does this address match one of the lines? A star stands for anything. */
function velocity_match($path,$lines){
	foreach($lines as $l)if(preg_match('#^'.str_replace('\*','.*',preg_quote(rtrim('/'.ltrim((string)preg_replace('#^https?://[^/]+#i','',$l),'/'),'/'),'#')).'/?$#i',$path))return true;
	return false;}

/** One output buffer for the whole request. Everything else happens in a single pass when the page is complete. */
function velocity_buffer($html,$phase){
	static $partial=false;
	if($phase&PHP_OUTPUT_HANDLER_CLEAN)return '';
	if(!($phase&PHP_OUTPUT_HANDLER_FINAL)){$partial=true;return $html;}
	if($partial||strlen($html)<255||!did_action('wp')||stripos($html,'</html>')===false)return $html;
	foreach(headers_list() as $h)if(stripos($h,'content-type:')===0&&stripos($h,'text/html')===false)return $html;
	if(is_user_logged_in()||is_feed()||is_preview()||is_customize_preview()||(defined('REST_REQUEST')&&REST_REQUEST))return $html;
	$code=http_response_code();
	if($code!==200&&$code!==404)return $html;
	$out=$html;
	$scan=velocity_scanning();
	if(($scan||velocity_active())&&!preg_match('/<html[^>]*\s(?:amp|⚡)[\s>=]/iu',$html)){
		try{
			require_once VELOCITY_DIR.'inc/optimizer.php';
			$o=new Velocity_Optimizer(velocity_active());
			if($scan&&!empty($_GET['velocity_stats'])){if(!headers_sent())header('Content-Type: application/json');return wp_json_encode($o->stats($html));}
			$out=$o->run($html);
			if($scan)$js=file_get_contents(VELOCITY_DIR.'assets/probe.min.js');
			elseif(velocity_on('watch')&&($n=velocity_opt('watch')['visits'])>0)$js=($n<100?'if(Math.random()<'.$n/100 .'){':'').'window.velocitySeen='.wp_json_encode(rest_url('velocity/v1/seen')).';'.file_get_contents(VELOCITY_DIR.'assets/watch.min.js').($n<100?'}':'');
			// First in the page, so it also sees errors from the very first script.
			if(!empty($js))$out=preg_replace_callback('/<head\b[^>]*>/i',function($m)use($js){return $m[0].'<script>'.$js.'</script>';},$out,1)??$out;}
		catch(\Throwable $e){
			// The visitor still gets the original page.
			$out=$html;
			require_once VELOCITY_DIR.'inc/problems.php';
			velocity_log([['type'=>'php','msg'=>$e->getMessage(),'file'=>$e->getFile().':'.$e->getLine(),'page'=>strtok($_SERVER['REQUEST_URI']??'','?'),'by'=>strpos(wp_normalize_path($e->getFile()),wp_normalize_path(VELOCITY_DIR))===0?'velocity':'site','checked'=>1]]);
			if(defined('WP_DEBUG')&&WP_DEBUG)error_log('Velocity: '.$e->getMessage());}}
	if(!$scan&&velocity_on('page_cache')&&$code===200){
		$why=velocity_store($out);
		if(!headers_sent())header('X-Velocity: '.($why===''?'MISS':'BYPASS '.$why));}
	return $out;}

function velocity_boot(){
	// Costs nothing unless a request crashes.
	register_shutdown_function(function(){
		$e=error_get_last();
		if(!$e||!($e['type']&(E_ERROR|E_PARSE|E_CORE_ERROR|E_COMPILE_ERROR|E_RECOVERABLE_ERROR))||!did_action('init'))return;
		try{require_once VELOCITY_DIR.'inc/problems.php';velocity_log_fatal($e);}catch(\Throwable $x){return;}});
	$on=velocity_active();
	$scan=velocity_scanning();
	$front=($GLOBALS['pagenow']??'')==='index.php'&&!is_admin()&&PHP_SAPI!=='cli'&&!wp_doing_ajax()&&!wp_doing_cron()&&in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true);
	if($scan&&$front){
		if(($_GET['velocity_ua']??'')==='m')$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
		add_filter('determine_current_user','__return_zero',PHP_INT_MAX);
		add_filter('show_admin_bar','__return_false',PHP_INT_MAX);
		add_action('send_headers',function(){header_remove('X-Frame-Options');header('X-Robots-Tag: noindex');},PHP_INT_MAX);}
	if($front&&($on||$scan))ob_start('velocity_buffer');
	velocity_cache_hooks();
	if(!empty($on['emoji']))add_action('init',function(){
		remove_action('wp_head','print_emoji_detection_script',7);
		remove_action('admin_print_scripts','print_emoji_detection_script');
		remove_action('wp_print_styles','print_emoji_styles');
		remove_action('wp_enqueue_scripts','wp_enqueue_emoji_styles');
		add_filter('emoji_svg_url','__return_false');});
	if(!empty($on['jquery_migrate'])&&!velocity_match((string)strtok($_SERVER['REQUEST_URI']??'/','?'),velocity_lines(velocity_opt('jquery_migrate')['pages'])))add_action('wp_default_scripts',function($s){if(!is_admin()&&isset($s->registered['jquery']))$s->registered['jquery']->deps=array_diff($s->registered['jquery']->deps,['jquery-migrate']);});
	if(!empty($on['heartbeat'])){
		$o=velocity_opt('heartbeat');
		add_filter('heartbeat_settings',function($s)use($o){$s['minimalInterval']=$o['edit'];$s['interval']=max(120,$o['edit']);return $s;});
		if($o['front']==='off')add_action('wp_enqueue_scripts',function(){wp_deregister_script('heartbeat');},99);
		// The editors always keep it, for autosave and edit locks.
		if($o['admin']==='off')add_action('admin_enqueue_scripts',function($p){if(!in_array($p,['post.php','post-new.php','site-editor.php'],true))wp_deregister_script('heartbeat');},99);}
	if(!empty($on['webp'])){
		$o=velocity_opt('webp');
		add_filter('image_editor_output_format',function($f)use($o){return array_merge((array)$f,['image/jpeg'=>'image/webp'],$o['png']?['image/png'=>'image/webp']:[]);});
		add_filter('wp_editor_set_quality',function($q,$type)use($o){return $type==='image/webp'?$o['quality']:$q;},10,2);
		// WordPress shrinks an upload until its longest side has this length.
		add_filter('big_image_size_threshold',function($t,$size)use($o){
			$w=(int)($size[0]??0);$h=(int)($size[1]??0);
			if(!$w||!$h)return $t;
			$r=min($o['max_w']?$o['max_w']/$w:1,$o['max_h']?$o['max_h']/$h:1);
			return $r<1?max(1,(int)round(max($w,$h)*$r)):false;},10,2);}
	if(!empty(velocity_settings()['media'])){
		add_action('delete_attachment',function($id){require_once VELOCITY_DIR.'inc/media.php';velocity_media_deleted($id);});
		add_filter('wp_generate_attachment_metadata',function($m,$id){require_once VELOCITY_DIR.'inc/media.php';velocity_media_stale($id,$m);return $m;},10,2);}
	if(!empty($on['instant'])){
		$o=velocity_opt('instant');
		$skip=array_merge(['/*\?*add-to-cart=*','/*\?*velocity_*','/cart/*','/checkout/*','/my-account/*','/*logout*'],velocity_lines($o['skip']));
		if(function_exists('wp_get_speculation_rules_configuration')){
			add_filter('wp_speculation_rules_configuration',function($c)use($o){return is_array($c)?['mode'=>$o['how'],'eagerness'=>$o['when']]:$c;});
			add_filter('wp_speculation_rules_href_exclude_paths',function($p)use($skip){return array_merge((array)$p,$skip);});}
		else add_action('wp_footer',function()use($skip,$o){if(!is_user_logged_in())echo '<script type="speculationrules">'.wp_json_encode([$o['how']=>[['source'=>'document','where'=>['and'=>[['href_matches'=>'/*'],['not'=>['href_matches'=>array_merge($skip,['/wp-*','/*\?(.+)'])]],['not'=>['selector_matches'=>'a[rel~="nofollow"],a[download]']]]],'eagerness'=>$o['when']]]]).'</script>';});}
	// WordPress calls these only during its own update check, so visitors and cron get no extra work.
	add_filter('update_plugins_github.com',function($u,$data,$file){
		if($file!==plugin_basename(VELOCITY_FILE))return $u;
		require_once VELOCITY_DIR.'inc/update.php';
		return velocity_update();},10,3);
	add_filter('plugins_api',function($r,$do,$a){
		if($do!=='plugin_information'||($a->slug??'')!==VELOCITY_SLUG)return $r;
		require_once VELOCITY_DIR.'inc/update.php';
		return velocity_details();},10,3);
	if(velocity_settings()['ver']!==VELOCITY_VER)add_action('init',function(){require_once VELOCITY_DIR.'inc/update.php';velocity_updated();},99);
	add_action('rest_api_init',function(){require_once VELOCITY_DIR.'inc/rest.php';velocity_rest();});
	if(is_admin())require_once VELOCITY_DIR.'inc/admin.php';
	add_action('admin_bar_menu',function($bar){
		if(!current_user_can('manage_options'))return;
		$bar->add_node(['id'=>'velocity','title'=>__('Clear cache','velocity'),'href'=>wp_nonce_url(admin_url('admin-post.php?action=velocity_purge'),'velocity_purge')]);
		if(!is_admin())$bar->add_node(['parent'=>'velocity','id'=>'velocity-page','title'=>__('Clear this page only','velocity'),'href'=>wp_nonce_url(admin_url('admin-post.php?action=velocity_purge&url='.rawurlencode(home_url(add_query_arg([])))),'velocity_purge')]);},90);}

register_activation_hook(__FILE__,function(){
	$s=velocity_settings(true);
	if($s['secret']==='')$s['secret']=wp_generate_password(40,false);
	$s['ver']=VELOCITY_VER;
	update_option('velocity',$s,true);
	require_once VELOCITY_DIR.'inc/setup.php';
	velocity_apply($s);});
register_deactivation_hook(__FILE__,function(){
	require_once VELOCITY_DIR.'inc/setup.php';
	velocity_apply(['on'=>[],'rewrite'=>0]+velocity_settings(true));
	velocity_rmdir(VELOCITY_CACHE);});
velocity_boot();
