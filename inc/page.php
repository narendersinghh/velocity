<?php
/** The dashboard. Loaded only when somebody opens it. */
defined('ABSPATH')||exit;
require_once VELOCITY_DIR.'inc/features.php';
require_once VELOCITY_DIR.'inc/setup.php';
require_once VELOCITY_DIR.'inc/rest.php';

function velocity_page_load($hook){
	$b=velocity_blocked();
	$s=velocity_settings();
	// Repairs the drop-in if something removed it.
	if(!empty($s['on']['page_cache'])&&empty($b['page_cache'])&&!is_file(WP_CONTENT_DIR.'/advanced-cache.php'))velocity_apply($s);
	add_action('admin_enqueue_scripts',function()use($s,$b){
		wp_enqueue_style('velocity',plugins_url('assets/admin.min.css',VELOCITY_FILE),[],VELOCITY_VER);
		wp_enqueue_script('velocity',plugins_url('assets/admin.min.js',VELOCITY_FILE),[],VELOCITY_VER,true);
		$modes=[];
		foreach(velocity_modes() as $k=>$m)$modes[$k]=$m[2];
		wp_add_inline_script('velocity','window.VELOCITY='.wp_json_encode(['ver'=>VELOCITY_VER,'api'=>rest_url('velocity/v1/'),'nonce'=>wp_create_nonce('wp_rest'),'check'=>plugins_url('assets/check.min.js?ver='.VELOCITY_VER,VELOCITY_FILE),'on'=>(object)array_filter((array)$s['on']),'mode'=>$s['mode'],'custom'=>$s['custom'],'modes'=>$modes,'opt'=>velocity_all_options(),'defaults'=>VELOCITY_OPT,'blocked'=>(object)$b,'nginx'=>velocity_nginx(),'probe'=>plugins_url('assets/delay.min.js',VELOCITY_FILE),'shots'=>content_url('cache/velocity/shots/'),'result'=>get_option('velocity_report')?:null,'health'=>get_option('velocity_health')?:null,'problems'=>velocity_problems(),'autofix'=>(bool)$s['autofix'],'share'=>velocity_share_on(),'media'=>isset($b['webp'])?null:velocity_page_media()],JSON_HEX_TAG|JSON_HEX_AMP).';','before');});}

function velocity_page_media(){
	require_once VELOCITY_DIR.'inc/media.php';
	return ['status'=>velocity_media_status(),'rules'=>velocity_can_rewrite(),'nginx'=>velocity_webp_nginx()];}

/** One option as a form field. */
function velocity_field($f,$k,$o,$v){
	$id='vl-o-'.$f.'-'.$k;
	$name=' id="'.esc_attr($id).'" data-o="'.esc_attr($f.'.'.$k).'"'.($o[2]!==''?' aria-describedby="'.esc_attr($id).'-h"':'');
	$help=$o[2]!==''?'<small id="'.esc_attr($id).'-h">'.esc_html($o[2]).'</small>':'';
	$x=$o[3]??null;
	if($o[0]==='bool')return '<div class="vl-field vl-tick"><input type="checkbox"'.$name.checked($v,1,false).'><div><label for="'.esc_attr($id).'">'.esc_html($o[1]).'</label>'.$help.'</div></div>';
	$r='<div class="vl-field"><label for="'.esc_attr($id).'">'.esc_html($o[1]).'</label>'.$help;
	if($o[0]==='list')return $r.'<textarea'.$name.' rows="'.min(8,max(2,substr_count($v,"\n")+2)).'" spellcheck="false" placeholder="'.esc_attr($x).'">'.esc_textarea($v).'</textarea></div>';
	if($o[0]==='pick'){
		$r.='<select'.$name.'>';
		foreach($x as $a=>$b)$r.='<option value="'.esc_attr($a).'"'.selected($v,$a,false).'>'.esc_html($b).'</option>';
		return $r.'</select></div>';}
	if($o[0]==='range')return $r.'<div class="vl-unit"><input type="range"'.$name.' min="'.$x[0].'" max="'.$x[1].'" value="'.(int)$v.'"><output>'.(int)$v.esc_html($x[2]).'</output></div></div>';
	$days=$o[0]==='time'&&$v>=24&&$v%24===0;
	$r.='<div class="vl-unit"><input type="number"'.$name.' min="'.$x[0].'" max="'.$x[1].'" value="'.(int)($days?$v/24:$v).'">';
	if($o[0]==='time')return $r.'<select aria-label="'.esc_attr__('Unit','velocity').'" data-unit><option value="1">'.esc_html__('hours','velocity').'</option><option value="24"'.selected($days,true,false).'>'.esc_html__('days','velocity').'</option></select></div></div>';
	return $r.'<span>'.esc_html($x[2]).'</span></div></div>';}

function velocity_page(){
	$s=velocity_settings();
	$b=velocity_blocked();
	$opts=velocity_options();
	$groups=velocity_features();
	$icon=['cache'=>'database','css'=>'art','js'=>'editor-code','media'=>'format-image','extra'=>'admin-tools'];
	$about=['cache'=>__('Serve pages without building them again for every visitor.','velocity'),'css'=>__('Send less styling, and show text sooner.','velocity'),'js'=>__('Let the page appear before the scripts run.','velocity'),'media'=>__('Smaller pictures, loaded only when they are needed.','velocity'),'extra'=>__('Faster clicks, and less work for your server.','velocity')];
	$nav=function($v,$i,$t){return '<li><a href="#'.esc_attr($v).'" data-go="'.esc_attr($v).'"><span class="dashicons dashicons-'.esc_attr($i).'" aria-hidden="true"></span><span>'.esc_html($t).'</span><b></b></a></li>';};
	require_once VELOCITY_DIR.'inc/update.php';
	// Tries again what could not be sent earlier.
	velocity_report_queue();
	?>
<div class="wrap vl" id="velocity"><h1 class="screen-reader-text">Velocity</h1><hr class="wp-header-end">
<header class="vl-head"><div><strong class="vl-logo">Velocity</strong><p id="vl-state"></p></div>
<div class="vl-act"><button type="button" class="vl-btn vl-ghost" id="vl-purge"><?php esc_html_e('Clear cache','velocity');?></button></div></header>
<div class="vl-card vl-prog" id="vl-prog" hidden><div class="vl-bar"><i></i></div><p role="status" aria-live="polite"></p></div>
<?php if($u=velocity_waiting()):?><div class="vl-card vl-line vl-blue"><p><b><?php echo esc_html(sprintf(/* translators: 1: new version, 2: installed version */__('Velocity %1$s is available. You have %2$s.','velocity'),$u[0],VELOCITY_VER));?></b></p><a class="vl-btn vl-main" href="<?php echo esc_url($u[1]);?>"><?php esc_html_e('Update now','velocity');?></a></div><?php endif;?>
<div class="vl-body"><nav class="vl-nav" aria-label="<?php esc_attr_e('Velocity','velocity');?>"><input type="search" id="vl-find" placeholder="<?php esc_attr_e('Find a feature','velocity');?>" aria-label="<?php esc_attr_e('Find a feature','velocity');?>"><ul><?php
	echo $nav('overview','dashboard',__('Overview','velocity')),$nav('health','heart',__('Health and problems','velocity')),'<li class="vl-cap">',esc_html__('Features','velocity'),'</li>';
	foreach($groups as $g=>$x)echo $nav($g,$icon[$g],$x[0]);
	echo '<li class="vl-cap">',esc_html__('Plugin','velocity'),'</li>',$nav('settings','admin-generic',__('Settings','velocity'));?></ul></nav>
<div class="vl-main-col">
<section data-view="overview"><div id="vl-warn"></div>
<div class="vl-duo"><div class="vl-card"><h2><?php esc_html_e('Speed','velocity');?></h2><dl class="vl-top" id="vl-top" hidden></dl><p class="vl-sub" id="vl-speed"></p><p class="vl-actions"><button type="button" class="vl-btn vl-main" data-run="analyze"><?php esc_html_e('Analyze my site','velocity');?></button></p></div>
<div class="vl-card"><h2><?php esc_html_e('Health','velocity');?></h2><div id="vl-brief"></div><p class="vl-actions"><button type="button" class="vl-btn vl-line2" data-run="check"><?php esc_html_e('Run health check','velocity');?></button><button type="button" class="vl-link" id="vl-see" hidden><?php esc_html_e('See the details','velocity');?></button></p></div></div>
<h2><?php esc_html_e('Optimization mode','velocity');?></h2><p class="vl-sub"><?php esc_html_e('A starting point that switches features on for you. You can change any of them later. Times are estimates for a phone on a slow 4G connection.','velocity');?></p>
<div class="vl-modes" role="group" aria-label="<?php esc_attr_e('Optimization mode','velocity');?>"><?php foreach(velocity_modes() as $k=>$p):?><button type="button" class="vl-mode" data-mode="<?php echo esc_attr($k);?>" aria-pressed="false"<?php echo $k==='custom'?' aria-haspopup="dialog"':'';?>><span class="vl-tag" hidden><?php esc_html_e('Suggested for your site','velocity');?></span><b><?php echo esc_html($p[0]);?></b><span><?php echo esc_html($p[1]);?></span><em></em></button><?php endforeach;?></div>
<div id="vl-next" hidden></div>
<?php velocity_ask('vl-card vl-ask');?></section>
<?php foreach($groups as $g=>$x):?><section data-view="<?php echo esc_attr($g);?>" hidden><h2><?php echo esc_html($x[0]);?></h2><p class="vl-sub"><?php echo esc_html($about[$g]);?></p><ul class="vl-list"><?php foreach($x[1] as $k=>$f):$id=esc_attr($k);$own=$k!=='webp'&&isset($opts[$k]);?><li class="vl-row" data-f="<?php echo $id;?>"><div class="vl-line"><div><label for="vl-<?php echo $id;?>"><?php echo esc_html($f[0]);?></label><p id="vl-d-<?php echo $id;?>"><?php echo esc_html($f[1]);?></p><span class="vl-chips"></span></div><button type="button" class="vl-opt" data-open aria-expanded="false" aria-controls="vl-p-<?php echo $id;?>"<?php echo isset($opts[$k])?'':' hidden';?>><?php esc_html_e('Options','velocity');?></button><input type="checkbox" role="switch" id="vl-<?php echo $id;?>" aria-describedby="vl-d-<?php echo $id;?>"<?php checked(!empty($s['on'][$k]));disabled(isset($b[$k])&&empty($s['on'][$k]));?>></div><div class="vl-note" hidden></div><div class="vl-panel" id="vl-p-<?php echo $id;?>" hidden><div class="vl-facts"></div><?php if($own){echo '<div class="vl-fields">';foreach($opts[$k] as $o=>$d)echo velocity_field($k,$o,$d,velocity_opt($k)[$o]);echo '</div><button type="button" class="vl-link" data-reset>',esc_html__('Back to the recommended values','velocity'),'</button>';}?></div></li><?php endforeach;?></ul><?php if($g==='media')velocity_page_webp($opts['webp'],$b);?></section><?php endforeach;?>
<section data-view="health" hidden><div class="vl-title"><div><h2><?php esc_html_e('Health check','velocity');?></h2><p class="vl-sub"><?php esc_html_e('Opens your pages with and without Velocity on a computer and a phone screen, and compares what a visitor would see and be able to do.','velocity');?></p></div><button type="button" class="vl-btn vl-main" data-run="check"><?php esc_html_e('Run health check','velocity');?></button></div>
<div id="vl-health"></div>
<div class="vl-title vl-card" id="vl-file" hidden><div><h3></h3><p class="vl-sub"><?php esc_html_e('A text file with every issue, where it is, how to fix it and how to test it. Give it to a developer or to an AI agent. It contains your site address, your list of plugins and parts of your page code, so share it only with people you trust.','velocity');?></p></div><button type="button" class="vl-btn vl-line2"><?php esc_html_e('Download issue list','velocity');?></button></div>
<div class="vl-title"><div><h2><?php esc_html_e('Problems recorded over time','velocity');?></h2><p class="vl-sub"><?php esc_html_e('Errors from real visits, crashes and health checks, once each. The oldest are dropped after 40.','velocity');?></p></div><button type="button" class="vl-btn vl-line2" id="vl-clear" hidden><?php esc_html_e('Clear the list','velocity');?></button></div><ul class="vl-list" id="vl-problems"></ul></section>
<section data-view="settings" hidden><h2><?php esc_html_e('Settings','velocity');?></h2><p class="vl-sub"><?php esc_html_e('Changes are saved at once.','velocity');?></p>
<div class="vl-card vl-fields"><div class="vl-field"><label for="vl-s-skip"><?php esc_html_e('Never touch these files or scripts','velocity');?></label><small id="vl-s-skip-h"><?php esc_html_e('Applies to every feature. One per line. Part of the file name or code is enough. To exclude something from one feature only, use the options of that feature.','velocity');?></small><textarea id="vl-s-skip" data-s="skip_files" rows="4" spellcheck="false" aria-describedby="vl-s-skip-h" placeholder="slider.js"><?php echo esc_textarea($s['skip_files']);?></textarea></div>
<div class="vl-field vl-tick"><input type="checkbox" id="vl-s-fix" data-s="autofix"<?php checked(!empty($s['autofix']));?>><div><label for="vl-s-fix"><?php esc_html_e('Fix problems automatically','velocity');?></label><small><?php esc_html_e('When a check proves that a feature breaks something, Velocity first tries to exclude only the file involved. If that does not help, the feature is turned off.','velocity');?></small></div></div>
<div class="vl-field vl-tick"><input type="checkbox" id="vl-s-share" data-s="share"<?php checked(velocity_share_on());disabled(defined('VELOCITY_REPORTS'));?>><div><label for="vl-s-share"><?php esc_html_e('Send anonymous problem reports','velocity');?></label><small><?php esc_html_e('Only faults that a health check has proven to come from Velocity, never warnings. Contains the error text, the file or page element, the feature and the versions of WordPress, PHP, theme and plugins. Never the site address or anything about visitors.','velocity');?></small></div></div></div>
<div class="vl-card"><p><b><?php echo esc_html('Velocity '.VELOCITY_VER);?></b></p><p class="vl-sub"><?php echo wp_kses(sprintf(/* translators: %s: ?velocity_off=1 */__('To see any page without Velocity, add %s to its address.','velocity'),'<code>?velocity_off=1</code>'),['code'=>[]]);?></p></div></section>
<p class="vl-card" id="vl-none" hidden><?php esc_html_e('No feature matches your search.','velocity');?></p></div></div>
<dialog class="vl-pick" id="vl-pick" aria-labelledby="vl-pick-t"><form method="dialog"><header><h2 id="vl-pick-t"><?php esc_html_e('Choose your features','velocity');?></h2><p class="vl-sub"><?php esc_html_e('Tick what you want. Everything else is switched off.','velocity');?></p><p class="vl-quick"><button type="button" class="vl-link" data-fill="best"><?php esc_html_e('Select what helps my site','velocity');?></button><button type="button" class="vl-link" data-fill="all"><?php esc_html_e('Select all','velocity');?></button><button type="button" class="vl-link" data-fill="none"><?php esc_html_e('Select none','velocity');?></button></p></header>
<div class="vl-choices"><?php foreach($groups as $x):?><fieldset><legend><?php echo esc_html($x[0]);?></legend><?php foreach($x[1] as $k=>$f):?><label><input type="checkbox" value="<?php echo esc_attr($k);?>"<?php disabled(isset($b[$k]));?>><span><b><?php echo esc_html($f[0]);?></b><small><?php echo esc_html($b[$k]??$f[1]);?></small><i class="vl-chips"></i></span></label><?php endforeach;?></fieldset><?php endforeach;?></div>
<footer><span id="vl-count" aria-live="polite"></span><button class="vl-btn vl-line2" value="no"><?php esc_html_e('Cancel','velocity');?></button><button class="vl-btn vl-main" value="yes"><?php esc_html_e('Use this selection','velocity');?></button></footer></form></dialog>
<dialog class="vl-zoom" id="vl-zoom"><form method="dialog"><button class="vl-btn vl-line2"><?php esc_html_e('Close','velocity');?></button></form><img alt=""></dialog>
<div class="vl-toast" id="vl-toast" role="status" aria-live="polite"></div></div>
<?php }

/** Quality, limits and the conversion of images that are already in the library. */
function velocity_page_webp($o,$b){
	$v=velocity_opt('webp');
	echo '<div class="vl-card" id="vl-webp" data-f2="webp"><h3>',esc_html__('WebP settings','velocity'),'</h3>';
	if(isset($b['webp'])){echo '<p>',esc_html($b['webp']),'</p></div>';return;}
	echo '<p class="vl-sub">',esc_html__('Used for new uploads and for the conversion below.','velocity'),'</p><div class="vl-fields vl-cols">';
	foreach(['quality','max_w','max_h','png'] as $k)echo velocity_field('webp',$k,$o[$k],$v[$k]);
	echo '</div><hr><h3>',esc_html__('Images already in your media library','velocity'),'</h3><p class="vl-sub">',esc_html__('Converts them to WebP in all their sizes. The original files stay on your server, so you can undo it.','velocity'),'</p><div id="vl-lib"></div>
<fieldset class="vl-radios"><legend>',esc_html__('Image addresses','velocity'),'</legend>
<label><input type="radio" name="vl-urls" value="keep"',checked($v['urls'],'keep',false),'><span><b>',esc_html__('Keep the same addresses','velocity'),'</b><small>',esc_html__('photo.jpg stays photo.jpg, and your server sends the WebP file behind it. Nothing in your content changes. Needs Apache or LiteSpeed, or a few lines in the Nginx configuration.','velocity'),'</small></span></label>
<label><input type="radio" name="vl-urls" value="change"',checked($v['urls'],'change',false),'><span><b>',esc_html__('Change to the new WebP addresses','velocity'),'</b><small>',esc_html__('photo.jpg becomes photo.jpg.webp, and every link to it is updated: posts, pages, page builders, widgets, menus and settings. Works on every server. Make a database backup first.','velocity'),'</small></span></label></fieldset>
<p class="vl-actions"><button type="button" class="vl-btn vl-main" id="vl-convert">',esc_html__('Convert images','velocity'),'</button><button type="button" class="vl-btn vl-line2" id="vl-stop" hidden>',esc_html__('Pause','velocity'),'</button><button type="button" class="vl-link" id="vl-undo" hidden>',esc_html__('Undo and delete the WebP files','velocity'),'</button></p><div id="vl-lib-note"></div></div>';}
