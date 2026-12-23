<?php
/** Stores pages and decides what to clear when content changes. No cron and no database tables. */
defined('ABSPATH')||exit;

function velocity_config($reload=false){
	static $c=null;
	if($c!==null&&!$reload)return $c;
	$s=velocity_settings();
	$o=velocity_opt('page_cache');
	$home=wp_parse_url(home_url('/'));
	$skip=[];
	foreach(velocity_lines($o['skip']) as $l)$skip[]=str_replace('\*','.*',preg_quote(velocity_path('/'.ltrim((string)preg_replace('#^https?://[^/]+#i','',$l),'/'))??$l,'#'));
	$names=function($l){return array_map(function($x){return str_replace('\*','.*',preg_quote($x,'/'));},velocity_lines($l));};
	return $c=[
		'dir'=>VELOCITY_CACHE,
		'host'=>strtolower($home['host'].(isset($home['port'])?':'.$home['port']:'')),
		'https'=>($home['scheme']??'')==='https',
		'base'=>$home['path']??'/',
		'slash'=>substr((string)get_option('permalink_structure'),-1)==='/',
		'charset'=>get_option('blog_charset')?:'UTF-8',
		'ttl'=>max(1,(int)$o['life'])*3600,
		'stale'=>(bool)$o['stale'],
		'mobile'=>!empty($s['on']['mobile_cache']),
		'tablets'=>(bool)velocity_opt('mobile_cache')['tablets'],
		'key'=>hash('sha256','refresh'.$s['secret']),
		'skip'=>$skip?'#^(?:'.implode('|',$skip).')/?$#i':'',
		'ignore'=>'/^(?:'.implode('|',array_merge($names($o['params']),apply_filters('velocity_ignored_params',['utm_\w+','fbclid','gclid','gclsrc','gbraid','wbraid','dclid','msclkid','ttclid','twclid','li_fat_id','igshid','igsh','mc_[ce]id','_ga','_gl','_ke','_kx','_hsenc','_hsmi','hsa_\w+','srsltid','yclid','ref_src','mtm_\w+','pk_\w+','epik']))).')$/i',
		'cookies'=>'/^(?:'.implode('|',array_merge($names($o['cookies']),apply_filters('velocity_bypass_cookies',['wordpress_logged_in_.*','wp-postpass_.*','comment_author_.*','woocommerce_items_in_cart','edd_items_in_cart','wp_travel_engine_cart.*','surecart_.*']))).')$/i',
		'vary'=>array_values(apply_filters('velocity_vary_cookies',['wcml_client_currency','aelia_cs_selected_currency','wmc_current_currency','yay_currency_widget','woocs_current_currency']))];}

/** Why the page that was just built must not be saved. Fills $keep with headers worth repeating. */
function velocity_page_reason(&$keep=[]){
	if(defined('DONOTCACHEPAGE')&&DONOTCACHEPAGE)return 'donotcache';
	if(is_search()||is_404()||(is_singular()&&post_password_required()))return 'type';
	foreach(headers_list() as $h){
		if(preg_match('/^cache-control:.*(?:no-store|no-cache|private)/i',$h))return 'no-cache header';
		// These cookies do not change what is on the page, so they do not block caching.
		if(preg_match('/^set-cookie:\s*([^=;]+)/i',$h,$m)&&!preg_match('/^(?:PHPSESSID|pll_language|wp-wpml_current_language|tk_\w+|__cf_bm|_ga.*)$/i',$m[1]))return 'sets cookie '.preg_replace('/[^\w-]/','',$m[1]);
		if(preg_match('/^(?:content-security-policy|x-frame-options|x-content-type-options|referrer-policy|permissions-policy|strict-transport-security|link|x-robots-tag|content-language):/i',$h))$keep[]=$h;}
	return (string)apply_filters('velocity_skip_cache','');}

/** Only the real address of a page is stored. Variants would fill the disk and would be missed when the page changes. */
function velocity_real_address(){
	$path=function($u){return velocity_path((string)(strtok((string)$u,'?')?:'/'));};
	$p=$path($_SERVER['REQUEST_URI']??'/');
	$o=get_queried_object();
	$u=is_front_page()?home_url('/'):($o instanceof WP_Post?get_permalink($o):($o instanceof WP_Term?get_term_link($o):($o instanceof WP_User?get_author_posts_url($o->ID):($o instanceof WP_Post_Type?get_post_type_archive_link($o->name):null))));
	if(!is_string($u))return !preg_match('/[A-Z]|%[2-7]/',(string)$p);
	$n=is_singular()?'{1,2}':'+';
	return (bool)preg_match('#^'.preg_quote(rtrim((string)$path(wp_parse_url($u,PHP_URL_PATH)?:'/'),'/'),'#').'(?:/(?:'.preg_quote($GLOBALS['wp_rewrite']->pagination_base??'page','#').'/)?\d'.$n.')?/?$#',(string)$p);}

/** For the analyzer: an empty string means this page can be cached. */
function velocity_cache_check(){return velocity_page_reason();}

/** Saves the page. Returns an empty string on success, or the reason it was not saved. */
function velocity_store($html){
	list($f,$why)=velocity_key(velocity_config());
	$keep=[];
	if($f===null||($why=velocity_page_reason($keep))!=='')return $why;
	// Another plugin changed the address or the cookies after the start, so the page would be found under the wrong name.
	if(isset($GLOBALS['velocity_file'])&&$GLOBALS['velocity_file']!==$f)return 'address changed';
	if((bool)preg_match('/^index-s[-.]/',basename($f))!==is_ssl())return 'scheme';
	if(!velocity_real_address())return 'address';
	// Something was cleared while this page was being built, so it may already be out of date.
	if((float)@file_get_contents(VELOCITY_CACHE.'/cleared')>(float)($_SERVER['REQUEST_TIME_FLOAT']??0))return 'just cleared';
	// Cookie values come from the visitor, so the number of versions of one page is limited.
	if(!is_file($f)&&count(glob(dirname($f).'/index*.html')?:[])>40)return 'too many versions';
	if(!wp_mkdir_p(dirname($f)))return 'not writable';
	if($keep)velocity_write($f.'.hdr',wp_json_encode($keep));elseif(is_file($f.'.hdr'))@unlink($f.'.hdr');
	if(function_exists('gzencode'))velocity_write($f.'.gz',gzencode($html,6));
	$ok=velocity_write($f,$html);
	if(is_file($f.'.lock'))@unlink($f.'.lock');
	return $ok?'':'not writable';}

/** Atomic write, so a visitor can never receive half a file. */
function velocity_write($f,$data){
	$t=$f.'.'.uniqid('',true).'.tmp';
	if(@file_put_contents($t,$data)===false)return false;
	if(@rename($t,$f))return true;
	@unlink($t);
	return false;}

function velocity_rmdir($d){
	if(!is_dir($d)||is_link($d))return;
	foreach(scandir($d)?:[] as $f){
		if($f==='.'||$f==='..')continue;
		$p=$d.'/'.$f;
		if(is_dir($p)&&!is_link($p))velocity_rmdir($p);else @unlink($p);}
	@rmdir($d);}

/** Clears one address. With $deep it also clears the numbered pages of an archive, with 2 everything below the address. */
function velocity_purge_url($url,$deep=false){
	$u=wp_parse_url($url);
	$p=velocity_path($u['path']??'/');
	if(empty($u['host'])||$p===null)return;
	$d=VELOCITY_CACHE.'/pages/'.strtolower($u['host']).(isset($u['port'])?'_'.$u['port']:'').rtrim($p,'/');
	if(!is_dir($d))return;
	if($deep===2&&rtrim($p,'/')!==rtrim(velocity_config()['base'],'/')){velocity_rmdir($d);return;}
	foreach(glob($d.'/index*')?:[] as $f)if(is_file($f))@unlink($f);
	if($deep===2)foreach(glob($d.'/[0-9]*',GLOB_ONLYDIR)?:[] as $f)if(preg_match('/^\d{1,2}$/',basename($f)))velocity_rmdir($f);
	if($deep)velocity_rmdir($d.'/'.($GLOBALS['wp_rewrite']->pagination_base??'page'));}

/** Collects purge requests and runs them once at the end of the request. */
function velocity_purge($what=null,$deep=false){
	static $q=[],$all=false,$hooked=false;
	if($what===null)$all=true;else $q[$what]=max((int)$deep,$q[$what]??0);
	if($hooked)return;
	$hooked=true;
	add_action('shutdown',function()use(&$q,&$all){
		if($all){
			$d=VELOCITY_CACHE.'/pages';
			$t=VELOCITY_CACHE.'/old-'.uniqid();
			// Renaming is instant, so no visitor sees a half-cleared cache.
			if(is_dir($d))@rename($d,$t);
			foreach(glob(VELOCITY_CACHE.'/old-*',GLOB_ONLYDIR)?:[] as $x)velocity_rmdir($x);
			foreach(glob(VELOCITY_CACHE.'/min/*')?:[] as $f)if(is_file($f)&&time()-filemtime($f)>30*DAY_IN_SECONDS)@unlink($f);}
		else foreach($q as $u=>$deep)velocity_purge_url($u,$deep);
		if(is_dir(VELOCITY_CACHE))@file_put_contents(VELOCITY_CACHE.'/cleared',sprintf('%.6F',microtime(true)));
		do_action('velocity_purged',$all?null:array_keys($q));
		$s=velocity_settings(true);
		if(empty($s['on']['page_cache'])||empty($s['on']['warm']))return;
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
		foreach(array_unique(array_merge(array_slice(array_unique(array_merge([home_url('/')],array_keys($q))),0,4),array_map(function($p){return home_url('/'.ltrim((string)preg_replace('#^https?://[^/]+#i','',$p),'/'));},array_slice(velocity_lines(velocity_opt('warm')['pages']),0,10)))) as $u)wp_remote_get($u,['blocking'=>false,'timeout'=>1,'sslverify'=>false,'headers'=>['X-Velocity-Refresh'=>velocity_config()['key']]]);},100);}

function velocity_purge_dates($p){
	if($p->post_type==='post'&&preg_match('/^(\d{4})-(\d\d)-(\d\d)/',$p->post_date,$d))foreach([get_year_link($d[1]),get_month_link($d[1],$d[2]),get_day_link($d[1],$d[2],$d[3])] as $l)velocity_purge($l,true);}

/** Clears a post and every list it can appear in. */
function velocity_purge_post($id,$again=false){
	static $done=[];
	$p=get_post($id);
	if(!$p||(isset($done[$p->ID])&&$again!==true)||wp_is_post_revision($p)||!is_post_type_viewable($p->post_type)||$p->post_type==='attachment')return;
	$done[$p->ID]=1;
	$link=$p->post_status==='publish'?get_permalink($p):str_replace('__trashed','',(string)get_permalink((object)array_merge((array)$p,['post_status'=>'publish','filter'=>'sample'])));
	if($link)velocity_purge($link,2);
	velocity_purge(home_url('/'),true);
	if($p->post_type==='post'&&($b=(int)get_option('page_for_posts')))velocity_purge(get_permalink($b),true);
	if($a=get_post_type_archive_link($p->post_type))velocity_purge($a,true);
	if($p->post_author&&$p->post_type==='post')velocity_purge(get_author_posts_url($p->post_author),true);
	velocity_purge_dates($p);
	foreach(get_object_taxonomies($p->post_type,'objects') as $t){
		if(!$t->publicly_queryable)continue;
		foreach(get_the_terms($p,$t->name)?:[] as $term)if($term instanceof WP_Term){
			while($term instanceof WP_Term){
				$l=get_term_link($term);
				if(is_string($l))velocity_purge($l,true);
				$term=$term->parent?get_term($term->parent,$t->name):null;}}}
	foreach(get_post_ancestors($p) as $a)velocity_purge(get_permalink($a));}

function velocity_cache_hooks(){
	if(empty(velocity_settings()['on']['page_cache']))return;
	$all=function(){velocity_purge();};
	foreach(['switch_theme','customize_save_after','wp_update_nav_menu','permalink_structure_changed','update_option_sidebars_widgets','upgrader_process_complete','activated_plugin','deactivated_plugin','load-options.php'] as $h)add_action($h,$all,10,0);
	foreach(['blogname','blogdescription','show_on_front','page_on_front','page_for_posts','posts_per_page','site_icon','home','siteurl','WPLANG'] as $o)add_action('update_option_'.$o,$all,10,0);
	// The drop-in holds a copy of these settings, so it is written again when they change.
	foreach(['permalink_structure_changed','update_option_home','update_option_blog_charset'] as $h)add_action($h,function(){add_action('shutdown',function(){require_once VELOCITY_DIR.'inc/setup.php';velocity_apply(velocity_settings(true));},90);},10,0);
	add_action('updated_option',function($o)use($all){if(strpos($o,'theme_mods_')===0)$all();});
	add_action('transition_post_status',function($new,$old,$p)use($all){
		if($new!=='publish'&&$old!=='publish')return;
		// A page that is no longer public can also be quoted in lists and sidebars anywhere, so nothing is kept.
		if($new!=='publish'&&is_post_type_viewable($p->post_type)){$all();return;}
		// Shared parts such as headers, footers and saved sections appear on many pages.
		if(in_array($p->post_type,apply_filters('velocity_shared_types',['wp_template','wp_template_part','wp_global_styles','wp_block','wp_navigation','elementor_library','et_pb_layout','et_template','et_header_layout','et_body_layout','et_footer_layout','fl-builder-template','fl-theme-layout','bricks_template','ct_template','breakdance_header','breakdance_footer','breakdance_template','breakdance_block','jet-theme-core','astra-advanced-hook','gp_elements','brizy_template','elementskit_template','fusion_tb_section','fusion_tb_layout','wpb_gutenberg_param','kadence_element','oceanwp_library']),true))$all();
		else velocity_purge_post($p);},10,3);
	// Runs after the editor has saved categories and tags, so newly added ones are cleared too.
	add_action('wp_after_insert_post',function($id,$p){if($p->post_status==='publish')velocity_purge_post($id,true);},10,2);
	add_action('before_delete_post',function($id)use($all){if(get_post_status($id)==='publish'&&is_post_type_viewable((string)get_post_type($id))&&!wp_is_post_revision($id))$all();});
	add_action('post_updated',function($id,$now,$was)use($all){
		if($was->post_status!=='publish'||!is_post_type_viewable($was->post_type))return;
		// Addresses of pages below this one change with it.
		if($now->post_password!==$was->post_password||$now->post_name!==$was->post_name||$now->post_parent!==$was->post_parent){$all();return;}
		if($now->post_author!==$was->post_author)velocity_purge(get_author_posts_url($was->post_author),true);
		if($now->post_date!==$was->post_date){velocity_purge_dates($was);if(get_permalink($now)!==get_permalink((object)array_merge((array)$was,['filter'=>'sample'])))$all();}},10,3);
	// Lists that the post was removed from.
	add_action('set_object_terms',function($id,$t,$new,$tax,$add,$old){
		if(!$add&&get_post_status($id)==='publish'&&is_taxonomy_viewable($tax))foreach(array_diff($old,$new) as $x){$l=($x=get_term_by('term_taxonomy_id',$x,$tax))?get_term_link($x):'';if(is_string($l)&&$l!=='')velocity_purge($l,true);}},10,6);
	foreach(['woocommerce_product_set_stock','woocommerce_variation_set_stock'] as $h)add_action($h,function($p){velocity_purge_post($p->get_parent_id()?:$p->get_id());});
	add_action('woocommerce_product_set_stock_status',function($id){velocity_purge_post($id);});
	add_action('wp_update_comment_count',function($id){if($l=get_permalink($id))velocity_purge($l,2);});
	add_action('edited_term',function($t,$tt,$tax){$l=get_term_link((int)$t,$tax);if(is_string($l))velocity_purge($l,true);},10,3);}
